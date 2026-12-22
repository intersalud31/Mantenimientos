<?php

namespace App\Services\Sgi;

use App\Security\Sgi\SgiAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use OverflowException;

final class SemesterDashboardService
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function summary(Guard $guard, int $year, int $semester): array
    {
        if ($year < 1900 || $year > 2199 || !in_array($semester, [0, 1, 2], true)) {
            throw new \InvalidArgumentException('Periodo SGI no valido.');
        }
        return $this->access->authorized($guard, 'sgi.read', function () use ($guard, $year, $semester) {
            $from = sprintf('%04d-%02d-01', $year, $semester === 2 ? 7 : 1);
            $until = "$year-".($semester === 1 ? '06-30' : '12-31');
            $elements = $this->db->table('sgi_elements')->get()->keyBy('id');
            $plans = $this->db->table('sgi_plans')->get()->keyBy('id');
            $activities = $this->db->table('sgi_activities')->get()->keyBy('occurrence_key');
            $contexts = $this->db->table('sgi_activity_context')->get()->keyBy('activity_id');
            $schedules = $this->db->table('sgi_schedules')->get()->keyBy('occurrence_key');
            $executions = $this->db->table('sgi_executions')->whereNull('reversed_at')->get()->keyBy('schedule_id');
            $events = $this->db->table('sgi_quantity_events')->orderBy('sequence')->get()->groupBy('activity_id');
            $occurrences = [];
            $plannedElements = [];
            $reviewPlans = [];
            foreach ($plans as $plan) {
                $element = $elements[$plan->element_id] ?? null;
                if (!$plan->active || !$element?->active) continue;
                $plannedElements[(int) $element->id] = true;
                if (!$plan->anchor || $plan->anchor > $until || ($plan->until && $plan->until < $from)) continue;
                if ($element->mode === 'individual' && (int) $element->quantity === 1 && (int) $plan->quantity === 1) {
                    $cycle = (new CycleReconciliation($this->db, $this->access))->inspect(
                        $guard, (int) $plan->id, $until, now('America/Bogota')->format('Y-m-d')
                    );
                    if ($cycle['cycle']['status'] !== 'ready') {
                        $reviewPlans[(int) $plan->id] = (int) $element->id;
                        continue;
                    }
                    $windows = $cycle['cycle']['proposed'];
                } else {
                    $windows = (new ActivityGenerator())->generate('sgi-plan:'.$plan->id, $plan->anchor, $from, $until,
                        json_decode($plan->rule, true, 512, JSON_THROW_ON_ERROR), $plan->until, afterAnchor: true);
                }
                foreach ($windows as $window) {
                    // Persisted snapshots and adjusted dates must win, including moves out of this period.
                    if (isset($activities[$window['key']]) || isset($schedules[$window['key']])) continue;
                    $occurrences[$window['key']] = ['end' => $window['end'], 'snapshot' => ['element' => (array) $element, 'plan' => (array) $plan],
                        'totals' => (new ActivityQuantities((int) $plan->quantity))->totals(), 'programmed' => 0];
                    if (count($occurrences) > 50000) throw new OverflowException('El periodo supera 50000 ocurrencias. No se muestra un resumen parcial.');
                }
            }
            foreach ($activities as $key => $activity) {
                $context = $contexts[$activity->id] ?? null;
                $schedule = $schedules[$key] ?? null;
                $planId = $context?->plan_id ?? (str_starts_with($activity->plan_reference, 'sgi-plan:') ? (int) substr($activity->plan_reference, 9) : null);
                $plan = $plans[$planId] ?? null;
                $element = $plan ? ($elements[$plan->element_id] ?? null) : null;
                if (!$schedule && !$context && !$element) continue;
                $snapshot = $schedule ? json_decode($schedule->snapshot, true, 512, JSON_THROW_ON_ERROR)
                    : ($context ? json_decode($context->snapshot, true, 512, JSON_THROW_ON_ERROR) : ['element' => (array) $element, 'plan' => (array) $plan]);
                $state = new ActivityQuantities((int) $activity->original_quantity);
                foreach ($events[$activity->id] ?? [] as $event) {
                    if ($event->type === 'reverse') $state->reverse($event->target_id, $event->reason);
                    else $state->record($event->request_id, $event->type, (int) $event->quantity, $event->reason, json_decode($event->dependencies, true, 512, JSON_THROW_ON_ERROR));
                }
                $totals = $state->totals();
                $occurrences[$key] = ['end' => $schedule?->expected_end ?? $context?->scheduled_end ?? $activity->ends_on,
                    'snapshot' => $snapshot, 'totals' => $totals,
                    'programmed' => $schedule && !isset($executions[$schedule->id]) ? min((int) $schedule->quantity, $totals['pending']) : 0];
            }
            foreach ($schedules as $key => $schedule) {
                if (isset($occurrences[$key])) continue;
                $state = new ActivityQuantities((int) $schedule->quantity);
                // Ordinarily execution materializes ActivityStore; preserve recoverable historical schedules too.
                if (isset($executions[$schedule->id])) $state->record('execution', 'execute', (int) $executions[$schedule->id]->quantity, 'Ejecución registrada');
                $totals = $state->totals();
                $occurrences[$key] = ['end' => $schedule->expected_end, 'snapshot' => json_decode($schedule->snapshot, true, 512, JSON_THROW_ON_ERROR),
                    'totals' => $totals, 'programmed' => isset($executions[$schedule->id]) ? 0 : $totals['pending']];
            }

            $totals = ['active_elements' => $elements->where('active', 1)->where('mode','<>','space')->sum('quantity'), 'required' => 0, 'executed' => 0,
                'programmed' => 0, 'pending' => 0, 'cancelled' => 0, 'not_required' => 0, 'without_plan' => 0];
            $rows = [];
            $requiredElements = [];
            foreach ($occurrences as $key => $occurrence) {
                if ($occurrence['end'] < $from || $occurrence['end'] > $until) continue;
                $state = $occurrence['totals'];
                $row = $occurrence + ['key' => $key, 'required' => $state['authorized'] - $state['cancelled'],
                    'executed' => $state['executed'], 'pending' => $state['pending'] - $occurrence['programmed'], 'cancelled' => $state['cancelled']];
                foreach (['required', 'executed', 'programmed', 'pending', 'cancelled'] as $field) $totals[$field] += $row[$field];
                if ($row['required'] > 0) $requiredElements[(int) $row['snapshot']['element']['id']] = true;
                $rows[] = $row;
            }
            usort($rows, static fn ($a, $b) => [$a['end'], $a['key']] <=> [$b['end'], $b['key']]);
            $notRequired = [];
            foreach ($elements as $element) {
                if (!$element->active) continue;
                if (!isset($plannedElements[(int) $element->id])) { $totals['without_plan']++; continue; }
                if (!isset($requiredElements[(int) $element->id]) && !in_array((int) $element->id, $reviewPlans, true)) $notRequired[] = $element;
            }
            $totals['not_required'] = count($notRequired);
            $recent = [];
            $appendMovement = static function ($record, array $snapshot, string $type) use (&$recent, $from, $until): void {
                $date = CarbonImmutable::parse($record->created_at, config('app.timezone'))->timezone('America/Bogota');
                if ($date->format('Y-m-d') < $from || $date->format('Y-m-d') > $until) return;
                $recent[] = ['type' => $type, 'name' => $snapshot['element']['name'], 'area' => $snapshot['element']['area_process'] ?? 'Sin área',
                    'date' => $date->format('Y-m-d H:i:s'), 'id' => (int) $record->id];
            };
            foreach ($schedules as $schedule) {
                $snapshot = json_decode($schedule->snapshot, true, 512, JSON_THROW_ON_ERROR);
                $appendMovement($schedule, $snapshot, 'Programado');
                if (isset($executions[$schedule->id])) $appendMovement($executions[$schedule->id], $snapshot, 'Ejecutado');
            }
            usort($recent, static fn ($a, $b) => [$b['date'], $b['id'], $b['type']] <=> [$a['date'], $a['id'], $a['type']]);
            return ['year' => $year, 'semester' => $semester, 'from' => $from, 'until' => $until, 'totals' => $totals,
                'compliance' => $totals['required'] > 0 ? (int) round(100 * $totals['executed'] / $totals['required']) : 0,
                'rows' => $rows, 'notRequired' => $notRequired, 'reviewPlans' => array_keys($reviewPlans), 'elements' => $elements->where('active', 1)->where('mode','<>','space')->values()->all(),
                'recent' => array_slice($recent, 0, 10)];
        });
    }
}
