<?php

namespace App\Infrastructure\Sgi;

use App\Services\Sgi\ActivityGenerator;
use DomainException;
use Illuminate\Database\Connection;

/** Internal persistence only. The calling service must authorize and coordinate quantity events and files. */
final class IndividualCycleStore
{
    public function __construct(private readonly Connection $db) {}

    /** A row with a null origin is a known root; no row means provenance is unknown. */
    public function setOrigin(int $scheduleId, ?int $executionId): void
    {
        $this->db->transaction(function () use ($scheduleId, $executionId) {
            $schedule = $this->lockPlanAndSchedule($scheduleId);
            $origin = $executionId === null ? null : $this->db->table('sgi_executions as x')->join('sgi_schedules as s', 's.id', '=', 'x.schedule_id')
                ->where('x.id', $executionId)->select('x.*', 's.plan_id')->lockForUpdate()->first();
            if (($executionId !== null && (!$origin || $origin->reversed_at !== null || (int) $origin->plan_id !== (int) $schedule->plan_id
                || (int) $origin->schedule_id === $scheduleId || $origin->executed_on > $schedule->expected_start))
                || ($origin && $this->db->table('sgi_executions')->where('schedule_id', $scheduleId)
                    ->where(fn ($query) => $query->where('executed_on', '<', $origin->executed_on)->orWhere('id', '<=', $executionId))
                    ->lockForUpdate()->first())) {
                throw new DomainException('Invalid cycle origin.');
            }
            $this->db->table('sgi_cycle_origins')->insert(['schedule_id' => $scheduleId, 'origin_execution_id' => $executionId]);
        }, 3);
    }

    /** The caller owns authorization, file compensation and the quantity/audit events. */
    public function execute(int $scheduleId, string $date, string $performedBy, ?string $observations,
        ?string $evidencePath, string $actor, callable $appendEvents): int
    {
        ActivityGenerator::date($date);
        if ($date > now('America/Bogota')->format('Y-m-d') || trim($performedBy) === '' || mb_strlen($performedBy) > 160
            || ($observations !== null && mb_strlen($observations) > 16000) || trim($actor) === '' || mb_strlen($actor) > 120
            || ($evidencePath !== null && !preg_match('#^sgi/constancias/[a-f0-9-]+\.pdf$#D', $evidencePath))) {
            throw new DomainException('Invalid execution metadata.');
        }
        return $this->db->transaction(function () use ($scheduleId, $date, $performedBy, $observations, $evidencePath, $actor, $appendEvents) {
            $schedule = $this->lockPlanAndSchedule($scheduleId);
            if ((int) $schedule->quantity !== 1 || $this->db->table('sgi_executions')->where('schedule_id', $scheduleId)->whereNull('reversed_at')->lockForUpdate()->first()) {
                throw new DomainException('Individual schedule unavailable.');
            }
            if (!$this->db->table('sgi_cycle_origins')->where('schedule_id', $scheduleId)->lockForUpdate()->first()) {
                throw new DomainException('Cycle provenance requires reconciliation.');
            }
            $origin = $this->db->table('sgi_cycle_origins as o')->join('sgi_executions as x', 'x.id', '=', 'o.origin_execution_id')
                ->where('o.schedule_id', $scheduleId)->select('x.executed_on', 'x.reversed_at')->lockForUpdate()->first();
            if ($origin && ($origin->reversed_at !== null || $origin->executed_on > $date)) {
                throw new DomainException('Cycle origin is not active.');
            }
            $id = $this->db->table('sgi_executions')->insertGetId(['schedule_id'=>$scheduleId, 'executed_on'=>$date,
                'performed_by'=>trim($performedBy), 'observations'=>$observations, 'evidence_path'=>$evidencePath,
                'quantity'=>1, 'actor_reference'=>$actor, 'created_at'=>now()]);
            $appendEvents($id);
            return $id;
        }, 3);
    }

    /** The callback must append the corresponding quantity/audit events on this connection. */
    public function reverse(int $executionId, string $date, string $reason, string $actor, callable $appendEvents): void
    {
        ActivityGenerator::date($date);
        if (trim($reason) === '' || mb_strlen($reason) > 16000 || trim($actor) === '' || mb_strlen($actor) > 120) {
            throw new DomainException('Invalid reversal metadata.');
        }
        $this->db->transaction(function () use ($executionId, $date, $reason, $actor, $appendEvents) {
            $scheduleId = $this->db->table('sgi_executions')->where('id', $executionId)->value('schedule_id');
            if (!$scheduleId) throw new DomainException('Execution not found.');
            $this->lockPlanAndSchedule((int) $scheduleId);
            $execution = $this->db->table('sgi_executions')->where('id', $executionId)->lockForUpdate()->first();
            if (!$execution || $execution->reversed_at !== null || $date < $execution->executed_on
                || $date > now('America/Bogota')->format('Y-m-d')) {
                throw new DomainException('Invalid reversal.');
            }
            $dependent = $this->db->table('sgi_cycle_origins as o')
                ->join('sgi_executions as x', 'x.schedule_id', '=', 'o.schedule_id')
                ->where('o.origin_execution_id', $executionId)->whereNull('x.reversed_at')->lockForUpdate()->first();
            if ($dependent) throw new DomainException('Active dependent execution.');
            $appendEvents($execution);
            $now = now();
            $this->db->table('sgi_execution_reversals')->insert(['execution_id' => $executionId,
                'reversed_on' => $date, 'reason' => $reason, 'actor_reference' => $actor, 'created_at' => $now]);
            $this->db->table('sgi_executions')->where('id', $executionId)->update(['reversed_at' => $now]);
        }, 3);
    }

    private function lockPlanAndSchedule(int $scheduleId): object
    {
        $planId = $this->db->table('sgi_schedules')->where('id', $scheduleId)->value('plan_id');
        if (!$planId || !$this->db->table('sgi_plans')->where('id', $planId)->lockForUpdate()->first()) {
            throw new DomainException('Schedule plan not found.');
        }
        $schedule = $this->db->table('sgi_schedules')->where('id', $scheduleId)->lockForUpdate()->first();
        if (!$schedule || (int) $schedule->plan_id !== (int) $planId) throw new DomainException('Schedule changed.');
        return $schedule;
    }
}
