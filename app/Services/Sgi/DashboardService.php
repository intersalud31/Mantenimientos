<?php

namespace App\Services\Sgi;

use App\Security\Sgi\SgiAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;

final class DashboardService
{
    public function __construct(
        private readonly Connection $db,
        private readonly SgiAccess $access,
        private readonly PlanningService $planning,
    ) {}

    public function overview(Guard $guard, string $today, string $status = 'todos', string $search = ''): array
    {
        return $this->access->authorized($guard, 'sgi.read', function () use ($guard, $today, $status, $search) {
            // Reuse operational lists so recurrence, snapshots and quantity events keep their existing semantics.
            $upcoming = $this->planning->upcoming($guard, $today);
            $programmed = $this->planning->programmed($guard, '');
            $executed = array_values(array_filter($this->planning->executed($guard, ''), fn ($execution) => $execution->reversed_at === null));
            $byPlan = static function (array $activities): array {
                $counts = [];
                foreach ($activities as $activity) {
                    $id = (int) $activity->snapshot['plan']['id'];
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
                return $counts;
            };
            $upcomingCounts = $byPlan($upcoming);
            $programmedCounts = $byPlan($programmed);
            $executedCounts = $byPlan($executed);
            $everScheduled = array_fill_keys($this->db->table('sgi_schedules')->distinct()->pluck('plan_id')->all(), true);
            $plans = $this->db->table('sgi_plans as p')->join('sgi_elements as e', 'e.id', '=', 'p.element_id')
                ->where('p.active', 1)->where('e.active', 1)->orderBy('e.name')->orderBy('e.area_process')->orderBy('p.id')
                ->get(['p.id','p.element_id','p.intervention','p.rule','e.name','e.code','e.area_process','e.location']);
            $totals = ['active_plans'=>$plans->count(), 'sin_programar'=>0, 'programados'=>0, 'ejecutados'=>0];
            $rows = [];
            $needle = mb_strtolower(trim($search), 'UTF-8');
            foreach ($plans as $plan) {
                $id = (int) $plan->id;
                $row = [
                    'plan'=>$plan, 'frequency'=>PlanningOptions::label(json_decode($plan->rule, true, 512, JSON_THROW_ON_ERROR)),
                    'never_scheduled'=>!isset($everScheduled[$id]),
                    'upcoming'=>$upcomingCounts[$id] ?? 0, 'programmed'=>$programmedCounts[$id] ?? 0, 'executed'=>$executedCounts[$id] ?? 0,
                ];
                $flags = ['sin_programar'=>$row['never_scheduled'], 'programados'=>$row['programmed'] > 0, 'ejecutados'=>$row['executed'] > 0];
                foreach ($flags as $key=>$matches) if ($matches) $totals[$key]++;
                if ($status !== 'todos' && !($flags[$status] ?? false)) continue;
                if ($needle !== '' && !str_contains(mb_strtolower(implode(' ', [$plan->name,$plan->code,$plan->area_process,$plan->location]), 'UTF-8'), $needle)) continue;
                $rows[] = $row;
            }
            $withoutPlan = $this->db->table('sgi_elements as e')->where('e.active', 1)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('sgi_plans as p')->whereColumn('p.element_id', 'e.id')->where('p.active', 1))->count();

            return [
                'totals'=>$totals, 'rows'=>$rows, 'withoutPlan'=>$withoutPlan, 'today'=>$today,
                'until'=>CarbonImmutable::parse($today, 'America/Bogota')->addMonthsNoOverflow(3)->format('Y-m-d'),
                'activities'=>['upcoming'=>count($upcoming), 'programmed'=>count($programmed), 'executed'=>count($executed)],
            ];
        });
    }
}
