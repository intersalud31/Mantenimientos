<?php

namespace App\Infrastructure\Sgi;

use App\Services\Sgi\ActivityGenerator;
use App\Services\Sgi\ActivityQuantities;
use DomainException;
use Illuminate\Database\Connection;

/** Internal persistence adapter. No HTTP/CLI entry point or authorization bypass. */
final class ActivityStore
{
    public function __construct(private readonly Connection $db) {}

    public function create(string $plan, array $window, int $original): int
    {
        $start = ActivityGenerator::date($window['start']);
        $end = ActivityGenerator::date($window['end']);
        new ActivityQuantities($original);
        if (trim($plan) === '' || strlen($plan) > 120 || $original > 4294967295 || $end < $start
            || !in_array($window['precision'], ['date', 'period', 'month'], true)) {
            throw new DomainException('Invalid activity.');
        }
        $key = hash('sha256', json_encode([$plan, $window['start'], $window['end'], $window['precision']], JSON_THROW_ON_ERROR));
        if (($window['key'] ?? null) !== $key) throw new DomainException('Invalid occurrence identity.');
        // Unique key rejects duplicates; callers must reconcile changed plans explicitly.
        return $this->db->table('sgi_activities')->insertGetId([
            'occurrence_key' => $key, 'plan_reference' => $plan,
            'starts_on' => $window['start'], 'ends_on' => $window['end'],
            'precision' => $window['precision'], 'original_quantity' => $original,
            'version' => 0, 'created_at' => now(),
        ]);
    }

    public function append(int $activityId, int $expectedVersion, string $requestId, string $type,
        ?int $quantity, string $reason, string $actor, array $dependencies = [], ?string $target = null): array
    {
        if (trim($requestId) === '' || strlen($requestId) > 100 || trim($actor) === '' || strlen($actor) > 120
            || trim($reason) === '' || strlen($reason) > 16000 || $expectedVersion < 0
            || ($quantity !== null && $quantity > 4294967295)) throw new DomainException('Invalid event metadata.');
        return $this->db->transaction(function () use ($activityId, $expectedVersion, $requestId, $type, $quantity, $reason, $actor, $dependencies, $target) {
            $activity = $this->db->table('sgi_activities')->where('id', $activityId)->lockForUpdate()->first();
            if (!$activity || (int) $activity->version !== $expectedVersion) throw new DomainException('Activity missing or stale version.');
            $state = new ActivityQuantities((int) $activity->original_quantity);
            $events = $this->db->table('sgi_quantity_events')->where('activity_id', $activityId)->orderBy('sequence')->get();
            foreach ($events as $event) {
                if ($event->type === 'reverse') $state->reverse($event->target_id, $event->reason);
                else $state->record($event->request_id, $event->type, (int) $event->quantity, $event->reason, json_decode($event->dependencies, true, 512, JSON_THROW_ON_ERROR));
                if ($event->request_id === $requestId) throw new DomainException('Duplicate request.');
            }
            if ($type === 'reverse') {
                if ($quantity !== null || $target === null || $dependencies !== []) throw new DomainException('Invalid reversal payload.');
                $state->reverse($target, $reason);
            } else {
                if ($quantity === null || $target !== null) throw new DomainException('Invalid operation payload.');
                $state->record($requestId, $type, $quantity, $reason, $dependencies);
            }
            $this->db->table('sgi_quantity_events')->insert([
                'activity_id' => $activityId, 'sequence' => $expectedVersion + 1,
                'request_id' => $requestId, 'type' => $type, 'quantity' => $quantity,
                'target_id' => $target, 'dependencies' => json_encode($dependencies, JSON_THROW_ON_ERROR),
                'reason' => $reason, 'actor_reference' => $actor, 'created_at' => now(),
            ]);
            $this->db->table('sgi_activities')->where('id', $activityId)->update(['version' => $expectedVersion + 1]);
            return $state->totals();
        }, 3);
    }
}
