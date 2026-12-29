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

    public function summary(Guard $guard, int $year, int $semester, ?int $month = null): array
    {
        if ($year < 1900 || $year > 2199 || !in_array($semester, [0, 1, 2], true) || ($month !== null && ($month < 0 || $month > 12))) {
            throw new \InvalidArgumentException('Periodo SGI no valido.');
        }
        return $this->access->authorized($guard, 'sgi.read', function () use ($guard, $year, $semester, $month) {
            $from = sprintf('%04d-%02d-01', $year, $semester === 2 ? 7 : 1);
            $until = "$year-".($semester === 1 ? '06-30' : '12-31');
            if ($month !== null) {
                $from = sprintf('%04d-%02d-01', $year, $month ?: 1);
                $until = $month ? CarbonImmutable::parse($from)->endOfMonth()->format('Y-m-d') : "$year-12-31";
            }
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
            $details = array_fill_keys(['required','scheduled','on_time','performed','late','executed','programmed','pending','cancelled'], []);
            $monthly = [];
            for ($cursor = CarbonImmutable::parse($from)->startOfMonth(); $cursor->format('Y-m-d') <= $until; $cursor = $cursor->addMonth()) {
                $monthly[$cursor->format('Y-m')] = ['label' => $cursor->locale('es')->translatedFormat('F Y'), 'required' => 0,
                    'scheduled' => 0, 'on_time' => 0, 'performed' => 0, 'late' => 0, 'undated' => 0];
            }
            foreach ($occurrences as $key => $occurrence) {
                $schedule = $schedules[$key] ?? null;
                $execution = $schedule ? ($executions[$schedule->id] ?? null) : null;
                $state = $occurrence['totals'];
                $required = $state['authorized'] - $state['cancelled'];
                $confirmed = $execution ? min($required, $state['executed'], (int) $execution->quantity) : 0;
                $dueMonth = substr($occurrence['end'], 0, 7);
                $entry = ['key'=>$key, 'snapshot'=>$occurrence['snapshot'], 'end'=>$occurrence['end'],
                    'scheduled_on'=>$schedule?->scheduled_on, 'executed_on'=>$execution?->executed_on];
                $addDetail = static function (string $type, int $quantity) use (&$details, $entry): void {
                    if ($quantity > 0) $details[$type][] = $entry + ['quantity'=>$quantity];
                };
                if (isset($monthly[$dueMonth])) {
                    $monthly[$dueMonth]['required'] += $required;
                    $monthly[$dueMonth]['scheduled'] += $schedule ? min($required, (int) $schedule->quantity) : 0;
                    if ($execution && $execution->executed_on <= $occurrence['end']) $monthly[$dueMonth]['on_time'] += $confirmed;
                    $monthly[$dueMonth]['undated'] += max(0, $state['executed'] - $confirmed);
                    $addDetail('required', $required);
                    $addDetail('scheduled', $schedule ? min($required, (int) $schedule->quantity) : 0);
                    $addDetail('on_time', $execution && $execution->executed_on <= $occurrence['end'] ? $confirmed : 0);
                    $addDetail('executed', $state['executed']);
                    $addDetail('programmed', $occurrence['programmed']);
                    $addDetail('pending', $state['pending'] - $occurrence['programmed']);
                    $addDetail('cancelled', $state['cancelled']);
                }
                if ($execution && isset($monthly[substr($execution->executed_on, 0, 7)])) {
                    $executionMonth = substr($execution->executed_on, 0, 7);
                    $monthly[$executionMonth]['performed'] += $confirmed;
                    if ($execution->executed_on > $occurrence['end']) $monthly[$executionMonth]['late'] += $confirmed;
                    $addDetail('performed', $confirmed);
                    if ($execution->executed_on > $occurrence['end']) $addDetail('late', $confirmed);
                }
                if ($occurrence['end'] < $from || $occurrence['end'] > $until) continue;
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
            $notRequiredAssets = array_values(array_filter($notRequired, static fn ($element) => $element->mode !== 'space'));
            $totals['not_required_assets'] = count($notRequiredAssets);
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
            $indicators = ['required' => 0, 'scheduled' => 0, 'on_time' => 0, 'performed' => 0, 'late' => 0, 'undated' => 0];
            foreach ($monthly as &$values) {
                foreach ($indicators as $field => $unused) $indicators[$field] += $values[$field];
                $values['scheduling_rate'] = $values['required'] ? (int) round(100 * $values['scheduled'] / $values['required']) : null;
                $values['compliance_rate'] = $values['required'] ? (int) round(100 * $values['on_time'] / $values['required']) : null;
            }
            unset($values);
            $indicators['scheduling_rate'] = $indicators['required'] ? (int) round(100 * $indicators['scheduled'] / $indicators['required']) : null;
            $indicators['compliance_rate'] = $indicators['required'] ? (int) round(100 * $indicators['on_time'] / $indicators['required']) : null;
            // Use the same rows and order as the existing indicator detail pages.
            $priority = [];
            $today = now('America/Bogota')->format('Y-m-d');
            foreach (['pending', 'programmed'] as $type) {
                $items = $details[$type];
                usort($items, self::compareDetails(...));
                foreach ($items as $index => $item) {
                    $priority[] = $item + ['type'=>$type, 'detail_page'=>intdiv($index, 20)+1, 'overdue'=>$item['end'] < $today];
                }
            }
            usort($priority, static fn ($a,$b) => [$a['end'], $a['type'], $a['key']] <=> [$b['end'], $b['type'], $b['key']]);
            return ['year' => $year, 'semester' => $semester, 'month' => $month, 'from' => $from, 'until' => $until, 'totals' => $totals,
                'indicators' => $indicators, 'monthly' => $monthly, 'indicatorDetails' => $details, 'priority' => array_slice($priority, 0, 5),
                'compliance' => $totals['required'] > 0 ? (int) round(100 * $totals['executed'] / $totals['required']) : 0,
                'rows' => $rows, 'notRequired' => $notRequired, 'notRequiredAssets' => $notRequiredAssets, 'reviewPlans' => array_keys($reviewPlans), 'elements' => $elements->where('active', 1)->where('mode','<>','space')->values()->all(),
                'recent' => array_slice($recent, 0, 10)];
        });
    }

    public static function compareDetails(array $a, array $b): int
    {
        return [$a['end'] ?? '', $a['snapshot']['element']['name'] ?? '', $a['key'] ?? '']
            <=> [$b['end'] ?? '', $b['snapshot']['element']['name'] ?? '', $b['key'] ?? ''];
    }
}
