<?php

namespace App\Services\Sgi;

use App\Security\Sgi\SgiAccess;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;

/** Read-only diagnostic; it does not authorize changes to existing schedules. */
final class CycleReconciliation
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function inspect(Guard $guard, int $planId, string $until, string $asOf): array
    {
        if ($planId < 1) throw new DomainException('Invalid plan identity.');
        ActivityGenerator::date($until);
        ActivityGenerator::date($asOf);

        return $this->access->authorized($guard, 'sgi.read', function () use ($planId, $until, $asOf) {
            $plan=$this->db->table('sgi_plans')->where('id',$planId)->first();
            if (!$plan) throw new DomainException('Plan not found.');
            $element=$this->db->table('sgi_elements')->where('id',$plan->element_id)->first();
            if (!$element) throw new DomainException('Plan element not found.');
            $reference='sgi-plan:'.$planId;
            $activities=$this->db->table('sgi_activities as a')
                ->leftJoin('sgi_activity_context as c','c.activity_id','=','a.id')
                ->where(function ($q) use ($planId,$reference) {
                    $q->where('c.plan_id',$planId)->orWhere('a.plan_reference',$reference);
                })->select('a.*','c.plan_id as context_plan_id','c.scheduled_start','c.scheduled_end','c.snapshot as context_snapshot')->orderBy('a.id')->get();
            $schedules=$this->db->table('sgi_schedules')->where('plan_id',$planId)->orderBy('id')->get();
            $allExecutions=$this->db->table('sgi_executions')->whereIn('schedule_id',$schedules->pluck('id'))->orderBy('id')->get();
            $executions=$allExecutions->keyBy('schedule_id');
            $reversals=$this->db->table('sgi_execution_reversals')->whereIn('execution_id',$allExecutions->pluck('id'))->get()->keyBy('execution_id');
            $origins=$this->db->table('sgi_cycle_origins')->whereIn('schedule_id',$schedules->pluck('id'))->get()->keyBy('schedule_id');
            $events=$this->db->table('sgi_quantity_events')->whereIn('activity_id',$activities->pluck('id'))->orderBy('activity_id')->orderBy('sequence')->get()->groupBy('activity_id');
            $issues=[];$occurrences=[];$history=[];$knownActivities=[];$matchedEvents=[];
            foreach ($activities as $activity) {
                if ($activity->plan_reference!==$reference || ($activity->context_plan_id!==null && (int)$activity->context_plan_id!==$planId)) {
                    $issues[]=['code'=>'activity_plan_mismatch','activity_id'=>(int)$activity->id];
                    continue;
                }
                $knownActivities[$activity->occurrence_key]=$activity;
                $state=new ActivityQuantities((int)$activity->original_quantity);
                foreach ($events[$activity->id] ?? [] as $event) {
                    if ($event->type==='reverse') $state->reverse($event->target_id,$event->reason);
                    else $state->record($event->request_id,$event->type,(int)$event->quantity,$event->reason,json_decode($event->dependencies,true,512,JSON_THROW_ON_ERROR));
                }
                $totals=$state->totals();
                if ($totals['authorized']!==1 || $totals['cancelled']!==0 || $totals['executed']>1) $issues[]=['code'=>'non_individual_quantity','activity_id'=>(int)$activity->id];
                $occurrences[$activity->occurrence_key]=['key'=>$activity->occurrence_key,'element_id'=>(string)$plan->element_id,
                    'plan_id'=>$reference,'start'=>$activity->starts_on,'end'=>$activity->ends_on,'precision'=>$activity->precision,
                    'commitment'=>'confirmed','activity_id'=>(int)$activity->id,'adjusted_start'=>$activity->scheduled_start,
                    'adjusted_end'=>$activity->scheduled_end];
                if ($activity->context_snapshot !== null) {
                    $context=json_decode($activity->context_snapshot,true,512,JSON_THROW_ON_ERROR);
                    if (isset($context['window']['origin_execution_id'])) {
                        $occurrences[$activity->occurrence_key]['origin_execution_id']=$context['window']['origin_execution_id'];
                    }
                }
            }
            foreach ($schedules as $schedule) {
                $key=$schedule->occurrence_key;
                $activity=$knownActivities[$key] ?? null;
                if (!$activity && $this->db->table('sgi_activities')->where('occurrence_key',$key)->exists()) {
                    $issues[]=['code'=>'schedule_activity_plan_mismatch','schedule_id'=>(int)$schedule->id];
                }
                if ($activity && (($activity->scheduled_start ?? $activity->starts_on)!==$schedule->expected_start || ($activity->scheduled_end ?? $activity->ends_on)!==$schedule->expected_end)) {
                    $issues[]=['code'=>'schedule_window_mismatch','schedule_id'=>(int)$schedule->id];
                }
                if ((int)$schedule->quantity!==1) $issues[]=['code'=>'non_individual_schedule','schedule_id'=>(int)$schedule->id];
                if (!isset($occurrences[$key])) {
                    $occurrences[$key]=['key'=>$key,'element_id'=>(string)$plan->element_id,'plan_id'=>$reference,
                        'start'=>$schedule->expected_start,'end'=>$schedule->expected_end,'precision'=>$schedule->precision,'commitment'=>'scheduled'];
                }
                $occurrences[$key]['commitment']='scheduled';
                $occurrences[$key]['schedule_id']=(int)$schedule->id;
                $occurrences[$key]['scheduled_on']=$schedule->scheduled_on;
                $occurrences[$key]['expected_start']=$schedule->expected_start;
                $occurrences[$key]['expected_end']=$schedule->expected_end;
                if (isset($origins[$schedule->id]) && $origins[$schedule->id]->origin_execution_id !== null) {
                    $occurrences[$key]['origin_execution_id']='execution:'.$origins[$schedule->id]->origin_execution_id;
                }
                foreach ($allExecutions->where('schedule_id',$schedule->id) as $execution) {
                    if (!$activity || (int)$execution->quantity!==1) {
                        $issues[]=['code'=>'execution_without_individual_activity','execution_id'=>(int)$execution->id];
                        continue;
                    }
                    $activityEvents=collect($events[$activity->id] ?? []);
                    $matching=$activityEvents->firstWhere('request_id','execution:'.$execution->id);
                    if (!$matching && $allExecutions->where('schedule_id',$schedule->id)->first()->id===$execution->id) {
                        $matching=$activityEvents->firstWhere('request_id','schedule-execute:'.$schedule->id);
                    }
                    $reversal=$reversals[$execution->id] ?? null;
                    $reverseEvent=$matching ? $activityEvents->first(fn ($event) => $event->type==='reverse' && $event->target_id===$matching->request_id) : null;
                    if (!$matching || $matching->type!=='execute' || (int)$matching->quantity!==1
                        || (($execution->reversed_at!==null) !== ($reversal!==null)) || (($reversal!==null) !== ($reverseEvent!==null))) {
                        $issues[]=['code'=>'execution_history_requires_review','execution_id'=>(int)$execution->id];
                        continue;
                    }
                    $matchedEvents[$matching->id]=true;
                    $history[]=['id'=>'execution:'.$execution->id,'element_id'=>(string)$plan->element_id,'plan_id'=>$reference,
                        'type'=>'execute','date'=>$execution->executed_on,'occurrence_key'=>$key,'registration_id'=>(int)$matching->id];
                    if ($reversal) $history[]=['id'=>'reversal:'.$reversal->id,'element_id'=>(string)$plan->element_id,
                        'plan_id'=>$reference,'type'=>'reverse','date'=>$reversal->reversed_on,'target_id'=>'execution:'.$execution->id,
                        'registration_id'=>(int)$reverseEvent->id];
                }
            }
            foreach ($activities as $activity) {
                foreach ($events[$activity->id] ?? [] as $event) {
                    if ($event->type==='execute' && !isset($matchedEvents[$event->id])) {
                        $issues[]=['code'=>'unmatched_execution_event','activity_id'=>(int)$activity->id];
                    }
                }
            }
            if ($element->mode!=='individual' || (int)$element->quantity!==1 || (int)$plan->quantity!==1) $issues[]=['code'=>'non_individual_plan'];
            usort($history,static fn ($a,$b) => $a['registration_id'] <=> $b['registration_id']);
            // Existing records do not establish relationships between consecutive cycle occurrences.
            $unknown=$schedules->filter(fn ($schedule) => !isset($origins[$schedule->id]));
            $legacyRoot=$unknown->count()===1 && $history!==[]
                && isset($executions[$unknown->first()->id])
                && 'execution:'.$executions[$unknown->first()->id]->id===$history[0]['id'];
            $rule=json_decode($plan->rule,true,512,JSON_THROW_ON_ERROR);
            if (($rule['mode'] ?? null)==='interval' && count($history)>1 && $unknown->isNotEmpty() && !$legacyRoot) $issues[]=['code'=>'cycle_provenance_unavailable'];
            $unknownConfirmed=collect($occurrences)->contains(fn ($occurrence) => !isset($occurrence['schedule_id'])
                && !isset($occurrence['origin_execution_id']) && !($occurrence['executed'] ?? false));
            if (($rule['mode'] ?? null)==='interval' && $history!==[] && count($occurrences)>count($history)
                && (($unknown->isNotEmpty() && !$legacyRoot) || $unknownConfirmed)) {
                $issues[]=['code'=>'commitment_provenance_unavailable'];
            }
            $referenceType=$plan->initial_reference_type ?? match ($rule['reference_kind'] ?? null) {
                'purchase' => 'purchase',
                'last_maintenance' => 'maintenance',
                default => null,
            };
            // A future reference anchors the plan but is not yet a historical event.
            $knownReference=$plan->anchor!==null && $plan->anchor<=$asOf ? $plan->anchor : null;
            $result=(new CycleEventHistory())->calculate((string)$plan->element_id,$reference,$plan->anchor,$until,$rule,array_values($occurrences),$history,$asOf,
                $referenceType==='purchase' ? $knownReference : null,$plan->until,$referenceType==='maintenance' ? $knownReference : null);
            if ($issues!==[]) {
                $result['status']='requires_review';
                $result['requires_review']=true;
                $result['proposed']=[];
            }
            return ['plan_id'=>$planId,'plan_version'=>(int)$plan->version,'issues'=>$issues,'cycle'=>$result];
        });
    }
}
