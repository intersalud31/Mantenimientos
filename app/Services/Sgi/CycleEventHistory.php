<?php

namespace App\Services\Sgi;

use DomainException;

/** Pure replay; event order is registration order, not execution-date order. */
final class CycleEventHistory
{
    private function date(mixed $value): string
    {
        if (!is_string($value)) throw new DomainException('A calendar date is required.');
        ActivityGenerator::date($value);
        return $value;
    }

    private function identifier(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') throw new DomainException('Identity required.');
        return $value;
    }

    public function replay(string $elementId, string $planId, array $occurrences, array $events, string $asOf): array
    {
        $this->date($asOf);
        $this->identifier($elementId);
        $this->identifier($planId);
        $known=[];
        foreach ($occurrences as $occurrence) {
            if (!is_array($occurrence)) throw new DomainException('Invalid occurrence.');
            if (($occurrence['element_id'] ?? null)!==$elementId || ($occurrence['plan_id'] ?? null)!==$planId || !is_string($occurrence['key'] ?? null) || $occurrence['key']==='' || isset($known[$occurrence['key']])) throw new DomainException('Invalid occurrence identity.');
            $this->identifier($occurrence['key']);
            $this->date($occurrence['start'] ?? null);
            $this->date($occurrence['end'] ?? null);
            if ($occurrence['start']>$occurrence['end']) throw new DomainException('Invalid window.');
            if (isset($occurrence['precision']) && !in_array($occurrence['precision'],['date','period','month'],true)) throw new DomainException('Invalid window precision.');
            if (!in_array($occurrence['commitment'] ?? 'confirmed', ['proposed', 'confirmed', 'scheduled'], true)) throw new DomainException('Invalid occurrence commitment.');
            if (isset($occurrence['origin_execution_id'])) $this->identifier($occurrence['origin_execution_id']);
            $known[$occurrence['key']]=$occurrence;
        }
        $seen=[];$executions=[];$active=[];
        foreach ($events as $event) {
            if (!is_array($event)) throw new DomainException('Invalid event.');
            if (array_key_exists('reversed',$event) || array_key_exists('depends_on',$event)) throw new DomainException('Event state and dependencies are derived from history.');
            $id=$event['id'] ?? null;
            if (!is_string($id) || $id==='' || isset($seen[$id]) || ($event['element_id'] ?? null)!==$elementId || ($event['plan_id'] ?? null)!==$planId) throw new DomainException('Invalid event identity.');
            $this->identifier($id);
            $this->date($event['date'] ?? null);
            if ($event['date']>$asOf) throw new DomainException('Future event.');
            if (($event['type'] ?? null)==='execute') {
                $key=$this->identifier($event['occurrence_key'] ?? null);
                if (!isset($known[$key]) || isset($active[$key])) throw new DomainException('Invalid or fulfilled occurrence.');
                $origin=$known[$key]['origin_execution_id'] ?? null;
                if ($origin!==null && (!is_string($origin) || !isset($executions[$origin]) || $executions[$origin]['reversed'])) throw new DomainException('Occurrence origin is not active.');
                if ($origin!==null && $event['date']<$executions[$origin]['date']) throw new DomainException('Execution precedes its cycle origin.');
                $executions[$id]=$event;
                $executions[$id]['depends_on']=$origin===null ? [] : [$origin];
                $executions[$id]['reversed']=false;$active[$key]=$id;
            } elseif (($event['type'] ?? null)==='reverse') {
                $target=$this->identifier($event['target_id'] ?? null);
                if (!isset($executions[$target]) || $executions[$target]['reversed'] || $event['date']<$executions[$target]['date']) throw new DomainException('Invalid reversal.');
                foreach ($executions as $execution) if (!$execution['reversed'] && in_array($target,$execution['depends_on'],true)) throw new DomainException('Active dependent execution.');
                foreach ($active as $key => $executionId) {
                    if (($known[$key]['origin_execution_id'] ?? null)===$target) throw new DomainException('Active dependent occurrence.');
                }
                $executions[$target]['reversed']=true;unset($active[$executions[$target]['occurrence_key']]);
            } else throw new DomainException('Invalid event type.');
            $seen[$id]=true;
        }
        // Even an unexecuted dependent must reference a real execution in this history.
        foreach ($known as $occurrence) {
            $origin=$occurrence['origin_execution_id'] ?? null;
            if ($origin !== null && (!isset($executions[$origin])
                || $executions[$origin]['occurrence_key'] === $occurrence['key']
                || $occurrence['start'] < $executions[$origin]['date'])) {
                throw new DomainException('Invalid occurrence origin.');
            }
        }
        return ['occurrences'=>$known,'executions'=>$executions,'active'=>$active];
    }

    /** Pure projection. Preserved records are never instructions to write or delete. */
    public function calculate(string $elementId, string $planId, ?string $anchor, string $until, array $rule, array $occurrences, array $events, string $asOf, ?string $purchaseDate = null, ?string $validUntil = null, ?string $lastKnownExecutionDate = null): array
    {
        $this->date($until);
        $this->date($asOf);
        if ($anchor !== null) $this->date($anchor);
        if ($validUntil !== null) {
            $this->date($validUntil);
            if ($anchor !== null && $validUntil < $anchor) throw new DomainException('Validity precedes plan start.');
        }
        if ($lastKnownExecutionDate !== null) {
            $this->date($lastKnownExecutionDate);
            if ($lastKnownExecutionDate > $asOf) throw new DomainException('Future known execution.');
        }
        $history=$this->replay($elementId,$planId,$occurrences,$events,$asOf);
        if ($purchaseDate !== null) {
            $this->date($purchaseDate);
            if ($purchaseDate > $asOf || ($anchor !== null && $anchor < $purchaseDate)
                || ($lastKnownExecutionDate !== null && $lastKnownExecutionDate < $purchaseDate)) {
                throw new DomainException('Invalid purchase or first intervention date.');
            }
            foreach ($history['executions'] as $execution) {
                if ($execution['date'] < $purchaseDate) throw new DomainException('Execution precedes purchase.');
            }
        }

        $missing=$this->missingRuleFields($rule);
        $mode=$rule['mode'] ?? null;
        $latest=$lastKnownExecutionDate;
        $latestId=null;
        foreach ($history['executions'] as $id => $execution) {
            // Registration order resolves ties; a later-registered backdated event cannot move the cycle backwards.
            if (!$execution['reversed'] && ($latest === null || $execution['date'] >= $latest)) {
                $latest=$execution['date'];
                $latestId=$execution['id'];
            }
        }
        if ($anchor === null && ($mode !== 'interval' || $latest === null)) $missing[]='anchor';
        $windows=[];
        if ($missing === []) {
            if ($mode === 'interval') {
                $origin=$latest ?? $anchor;
                $windows=$this->nextInterval($planId,$origin,$until,$rule,$validUntil,$latest !== null);
            } elseif ($anchor <= $until) {
                $windows=(new ActivityGenerator())->generate($planId,$anchor,$anchor,$until,$rule,$validUntil,10000,true);
            }
        }
        $candidates=[];
        foreach ($windows as $window) {
            $window+=['element_id'=>$elementId,'plan_id'=>$planId,'commitment'=>'proposed','executed'=>false];
            if ($mode === 'interval' && $latestId !== null) $window['origin_execution_id']=$latestId;
            $candidates[$window['key']]=$window;
        }

        $preserved=[];$pending=[];$superseded=[];$conflicts=[];$proposed=[];$replacements=[];
        $byDates=[];
        foreach ($history['occurrences'] as $key => $occurrence) {
            $byDates[$occurrence['start'].'|'.$occurrence['end']][]=$key;
        }
        foreach ($candidates as $key => $candidate) {
            foreach ($byDates[$candidate['start'].'|'.$candidate['end']] ?? [] as $existingKey) {
                if ((string)$existingKey === (string)$key) continue;
                $conflicts[$existingKey]=$history['occurrences'][$existingKey];
                $conflicts[$existingKey]['executed']=isset($history['active'][$existingKey]);
                $replacements[$key]=$candidate;
                unset($candidates[$key]);
            }
        }
        // A candidate with the same key must not conceal a different stored
        // window merely because another stored key already conflicted with it.
        foreach ($replacements as $key => $candidate) {
            if (!isset($history['occurrences'][$key])) continue;
            $existing=$history['occurrences'][$key];
            if ($existing['start'] !== $candidate['start'] || $existing['end'] !== $candidate['end']
                || (isset($existing['precision']) && $existing['precision'] !== $candidate['precision'])
                || ($existing['origin_execution_id'] ?? null) !== ($candidate['origin_execution_id'] ?? null)) {
                $existing['executed']=isset($history['active'][$key]);
                $conflicts[$key]=$existing;
            }
        }
        foreach ($history['occurrences'] as $key => $occurrence) {
            $occurrence['executed']=isset($history['active'][$key]);
            $preserved[$key]=$occurrence;
            if ($occurrence['executed']) {
                // The same dated identity cannot represent both a fulfilled window and a new cycle.
                if (isset($candidates[$key]) && ($mode === 'interval'
                    || $candidates[$key]['start'] !== $occurrence['start']
                    || $candidates[$key]['end'] !== $occurrence['end']
                    || (isset($occurrence['precision']) && $candidates[$key]['precision'] !== $occurrence['precision'])
                    || ($candidates[$key]['origin_execution_id'] ?? null) !== ($occurrence['origin_execution_id'] ?? null))) {
                    $conflicts[$key]=$occurrence;
                    $replacements[$key]=$candidates[$key];
                }
                unset($candidates[$key]);
                continue;
            }
            $origin=$occurrence['origin_execution_id'] ?? null;
            $invalidOrigin=$origin !== null && $history['executions'][$origin]['reversed'];
            $matches=isset($candidates[$key])
                && $candidates[$key]['start'] === $occurrence['start']
                && $candidates[$key]['end'] === $occurrence['end']
                && (!isset($occurrence['precision']) || $candidates[$key]['precision'] === $occurrence['precision'])
                && ($candidates[$key]['origin_execution_id'] ?? null) === $origin;
            $isProposal=($occurrence['commitment'] ?? 'confirmed') === 'proposed';
            $conflict=isset($conflicts[$key]) || $invalidOrigin || $missing !== []
                || (isset($candidates[$key]) && !$matches) || ($mode === 'interval' && $windows !== [] && !$matches);
            if ($isProposal && !$matches) $conflict=true;
            if ($conflict) {
                $identityConflict=isset($candidates[$key]) && !$matches;
                if ($identityConflict) $replacements[$key]=$candidates[$key];
                if ($isProposal && !$identityConflict && !isset($conflicts[$key])) $superseded[$key]=$occurrence;
                else $conflicts[$key]=$occurrence;
            } elseif ($isProposal) {
                if (isset($candidates[$key])) $proposed[$key]=$occurrence;
            } else {
                $pending[$key]=$occurrence;
            }
            // Existing identities always win; conflicting records cannot be silently replaced.
            unset($candidates[$key]);
        }
        $proposed=array_merge($proposed,$candidates);
        $review=$conflicts !== [];
        $result=$preserved+$candidates;
        $sort=static function (array $rows): array {
            $rows=array_values($rows);
            usort($rows,static fn ($a,$b)=>[$a['start'],$a['key']]<=>[$b['start'],$b['key']]);
            return $rows;
        };
        return ['status'=>$missing !== [] ? 'incomplete' : ($review ? 'requires_review' : 'ready'),
            'missing_fields'=>$missing,'windows'=>$sort($result),'history'=>$history,'preserved'=>$sort($preserved),
            'pending'=>$sort($pending),'superseded'=>$sort($superseded),'conflicts'=>$sort($conflicts),
            'proposed'=>$review ? [] : $sort($proposed),'requires_review'=>$review,
            'candidate_proposals'=>$sort($proposed+$replacements)];
    }

    private function missingRuleFields(array $rule): array
    {
        if (array_key_exists('start_is_first',$rule) && !is_bool($rule['start_is_first'])) throw new DomainException('Invalid first-date flag.');
        $mode=$rule['mode'] ?? null;
        if ($mode === null) return ['rule.mode'];
        if (!in_array($mode,['interval','calendar','dates'],true)) throw new DomainException('Invalid recurrence mode.');
        if ($mode === 'interval') {
            if ((isset($rule['unit']) && !in_array($rule['unit'],['days','weeks','months','years'],true))
                || (isset($rule['every']) && (!is_int($rule['every']) || $rule['every'] < 1 || $rule['every'] > 1200))) {
                throw new \InvalidArgumentException('Invalid interval.');
            }
        } elseif ($mode === 'calendar') {
            foreach (['months','slots'] as $field) {
                if (array_key_exists($field,$rule) && !is_array($rule[$field])) throw new DomainException('Invalid calendar entries.');
            }
            foreach ($rule['slots'] ?? [] as $slot) {
                if (!is_array($slot) || array_keys($slot) !== [0,1]) throw new DomainException('Invalid monthly period.');
            }
        } elseif (isset($rule['dates'])) {
            if (!is_array($rule['dates'])) throw new DomainException('Invalid exact dates.');
            foreach ($rule['dates'] as $date) $this->date($date);
        }
        $missing=[];
        foreach (match ($mode) { 'interval'=>['unit','every'], 'dates'=>['dates'], default=>[] } as $field) {
            if (!isset($rule[$field]) || $rule[$field] === []) $missing[]='rule.'.$field;
        }
        if ($missing === []) {
            // Validate even when expiry/horizon would otherwise skip generation. Include leap and non-leap February.
            (new ActivityGenerator())->generate('validation','2000-01-01','2000-01-01','2001-12-31',$rule);
        }
        return $missing;
    }

    private function nextInterval(string $plan, string $origin, string $until, array $rule, ?string $validUntil, bool $afterExecution): array
    {
        if ($origin > $until || ($validUntil !== null && $origin > $validUntil)) return [];
        $afterAnchor=$afterExecution || !($rule['start_is_first'] ?? false);
        if ($afterExecution) unset($rule['start_is_first']);
        // Bound generation to at most the anchor and the next interval, retaining the shared month's-end rules.
        $next=ActivityGenerator::date($origin)->modify('+'.$rule['every'].' '.$rule['unit']);
        $end=min(ActivityGenerator::date($until),$next);
        return array_slice((new ActivityGenerator())->generate($plan,$origin,$origin,$end->format('Y-m-d'),$rule,$validUntil,2,$afterAnchor),0,1);
    }
}
