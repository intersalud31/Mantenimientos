<?php

namespace Tests\Unit\Sgi;

use App\Services\Sgi\CycleEventHistory;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CycleEventHistoryTest extends TestCase
{
    public function test_chained_reversals_restore_history_in_dependency_order(): void
    {
        $windows=[['key'=>'a','element_id'=>'e','plan_id'=>'p','start'=>'2026-01-01','end'=>'2026-01-01'],
            ['key'=>'b','element_id'=>'e','plan_id'=>'p','start'=>'2026-02-01','end'=>'2026-02-01','origin_execution_id'=>'x']];
        $events=[['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-01-01','occurrence_key'=>'a'],
            ['id'=>'y','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-02-01','occurrence_key'=>'b'],
            ['id'=>'ry','element_id'=>'e','plan_id'=>'p','type'=>'reverse','date'=>'2026-02-02','target_id'=>'y'],
            ['id'=>'rx','element_id'=>'e','plan_id'=>'p','type'=>'reverse','date'=>'2026-02-02','target_id'=>'x']];
        $history=(new CycleEventHistory())->replay('e','p',$windows,$events,'2026-02-02');
        self::assertSame([], $history['active']);
        self::assertSame(['x'], $history['executions']['y']['depends_on']);
        self::assertTrue($history['executions']['x']['reversed']);
    }

    public function test_caller_cannot_supply_dependency_flags(): void
    {
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p',[],[['depends_on'=>[]]],'2026-01-01');
    }

    public function test_pending_commitment_requires_review_instead_of_another_proposal(): void
    {
        $rule=['mode'=>'interval','unit'=>'months','every'=>1];
        $saved=[['key'=>'saved','element_id'=>'e','plan_id'=>'p','start'=>'2026-02-10','end'=>'2026-02-10']];
        $result=(new CycleEventHistory())->calculate('e','p','2026-02-01','2026-06-01',$rule,$saved,[],'2026-02-01');
        self::assertTrue($result['requires_review']);
        self::assertSame([], $result['proposed']);
        self::assertSame('saved', $result['preserved'][0]['key']);
        self::assertCount(1, $result['candidate_proposals']);
    }

    public function test_plan_expiry_does_not_remove_preserved_occurrences(): void
    {
        $saved=[['key'=>'saved','element_id'=>'e','plan_id'=>'p','start'=>'2026-03-01','end'=>'2026-03-01']];
        $result=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-06-01',['mode'=>'dates','dates'=>['2026-03-01']],$saved,[],'2026-02-01',null,'2026-02-28');
        self::assertSame([], $result['proposed']);
        self::assertSame('saved', $result['preserved'][0]['key']);
    }

    public function test_rejects_future_execution(): void
    {
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p', [['key'=>'a','element_id'=>'e','plan_id'=>'p','start'=>'2026-01-01','end'=>'2026-01-01']], [['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-01-02','occurrence_key'=>'a']], '2026-01-01');
    }

    public function test_rejects_foreign_plan_occurrence(): void
    {
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p', [['key'=>'a','element_id'=>'e','plan_id'=>'other','start'=>'2026-01-01','end'=>'2026-01-01']], [], '2026-01-01');
    }

    public function test_rejects_duplicate_event_identifiers(): void
    {
        $event = ['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-01-01','occurrence_key'=>'a'];
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p', [['key'=>'a','element_id'=>'e','plan_id'=>'p','start'=>'2026-01-01','end'=>'2026-01-01']], [$event,$event], '2026-01-01');
    }

    public function test_all_modes_preserve_occurrences_after_early_late_execution_and_reversal(): void
    {
        $cycle = new CycleEventHistory();
        foreach ([['mode'=>'interval','unit'=>'months','every'=>1], ['mode'=>'calendar','months'=>[2,3],'slots'=>[[1,15]]], ['mode'=>'dates','dates'=>['2026-02-01','2026-03-01']]] as $rule) {
            foreach (['2026-01-30', '2026-03-05'] as $date) {
                $initial = $cycle->calculate('e','p','2026-02-01','2026-06-30',$rule,[],[],'2026-03-31')['windows'];
                $events = [['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>$date,'occurrence_key'=>$initial[0]['key']]];
                $done = $cycle->calculate('e','p','2026-02-01','2026-06-30',$rule,$initial,$events,'2026-03-31');
                self::assertSame('x', $done['history']['active'][$initial[0]['key']]);
                $events[] = ['id'=>'r','element_id'=>'e','plan_id'=>'p','type'=>'reverse','date'=>'2026-03-31','target_id'=>'x'];
                $undone = $cycle->calculate('e','p','2026-02-01','2026-06-30',$rule,$initial,$events,'2026-03-31');
                self::assertSame([], $undone['history']['active']);
                self::assertSame($initial[0]['start'], $undone['history']['occurrences'][$initial[0]['key']]['start']);
            }
        }
    }

    public function test_leap_year_interval_clamps_without_touching_other_plans(): void
    {
        $cycle = new CycleEventHistory();
        $rule = ['mode'=>'interval','unit'=>'years','every'=>1,'start_is_first'=>true];
        $windows = [['key'=>'original','element_id'=>'e','plan_id'=>'p','start'=>'2024-02-29','end'=>'2024-02-29']];
        $events = [['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2024-02-29','occurrence_key'=>'original']];
        $result = $cycle->calculate('e','p','2024-02-29','2025-12-31',$rule,$windows,$events,'2024-03-01');
        self::assertSame('2025-02-28', $result['windows'][1]['start']);
        self::assertSame('2024-03-05', $cycle->calculate('other','other-plan','2024-03-05','2025-12-31',$rule,[],[],'2024-03-01')['windows'][0]['start']);
    }

    public function test_interval_only_projects_one_occurrence_and_execution_resets_anchor(): void
    {
        $cycle = new CycleEventHistory();
        $rule = ['mode' => 'interval', 'unit' => 'months', 'every' => 1, 'start_is_first' => true];
        $initial = $cycle->calculate('e', 'p', '2026-01-31', '2026-12-31', $rule, [], [], '2026-01-30');
        self::assertCount(1, $initial['windows']);
        self::assertSame('2026-01-31', $initial['windows'][0]['start']);

        $event = ['id' => 'x', 'element_id' => 'e', 'plan_id' => 'p', 'type' => 'execute', 'date' => '2026-02-28', 'occurrence_key' => $initial['windows'][0]['key']];
        $updated = $cycle->calculate('e', 'p', '2026-01-31', '2026-12-31', $rule, $initial['windows'], [$event], '2026-02-28');
        self::assertCount(2, $updated['windows']);
        self::assertTrue($updated['windows'][0]['executed']);
        self::assertSame('2026-03-28', $updated['windows'][1]['start']);
        self::assertSame('x', $updated['windows'][1]['origin_execution_id']);
    }

    public function test_reversal_rejects_an_executed_occurrence_derived_from_that_execution(): void
    {
        $cycle = new CycleEventHistory();
        $rule = ['mode' => 'interval', 'unit' => 'months', 'every' => 1, 'start_is_first' => true];
        $first = $cycle->calculate('e', 'p', '2026-01-01', '2026-06-01', $rule, [], [], '2026-01-01')['windows'];
        $events = [['id' => 'x', 'element_id' => 'e', 'plan_id' => 'p', 'type' => 'execute', 'date' => '2026-01-01', 'occurrence_key' => $first[0]['key']]];
        $windows = $cycle->calculate('e', 'p', '2026-01-01', '2026-06-01', $rule, $first, $events, '2026-01-01')['windows'];
        $events[] = ['id' => 'y', 'element_id' => 'e', 'plan_id' => 'p', 'type' => 'execute', 'date' => '2026-02-01', 'occurrence_key' => $windows[1]['key']];
        $events[] = ['id' => 'r', 'element_id' => 'e', 'plan_id' => 'p', 'type' => 'reverse', 'date' => '2026-02-02', 'target_id' => 'x'];
        $this->expectException(DomainException::class);
        $cycle->calculate('e', 'p', '2026-01-01', '2026-06-01', $rule, $windows, $events, '2026-02-02');
    }

    public function test_interval_uses_real_execution_and_fixed_dates_keep_calendar(): void
    {
        $cycle=new CycleEventHistory();
        $window=['key'=>'old','element_id'=>'e','plan_id'=>'p','start'=>'2026-02-01','end'=>'2026-02-01'];
        $event=['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-02-05','occurrence_key'=>'old'];
        $interval=$cycle->calculate('e','p','2026-02-01','2026-04-30',['mode'=>'interval','unit'=>'months','every'=>1],[$window],[$event],'2026-02-10');
        self::assertSame('2026-02-01',$interval['windows'][0]['start']);
        self::assertTrue($interval['windows'][0]['executed']);
        self::assertSame('2026-03-05',$interval['windows'][1]['start']);
        $dates=$cycle->calculate('e','p','2026-01-01','2026-03-31',['mode'=>'dates','dates'=>['2026-02-01','2026-03-01']],[$window],[$event],'2026-02-10');
        self::assertContains('2026-03-01',array_column($dates['windows'],'start'));
    }
    public function test_reversal_uses_real_dependencies(): void
    {
        $windows=[];
        foreach (['a','b'] as $key) $windows[]=['key'=>$key,'element_id'=>'e','plan_id'=>'p','start'=>'2026-01-01','end'=>'2026-01-31'];
        $windows[1]['start']='2026-02-02';
        $windows[1]['end']='2026-02-02';
        $windows[1]['origin_execution_id']='x';
        $events=[['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-02-01','occurrence_key'=>'a'],
            ['id'=>'y','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-02-02','occurrence_key'=>'b']];
        self::assertCount(2,(new CycleEventHistory())->replay('e','p',$windows,$events,'2026-03-01')['active']);
        $events[]=['id'=>'r','element_id'=>'e','plan_id'=>'p','type'=>'reverse','date'=>'2026-02-03','target_id'=>'x'];
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p',$windows,$events,'2026-03-01');
    }

    public function test_calendar_and_dates_keep_occurrences_on_early_execution_and_reversal(): void
    {
        $cycle=new CycleEventHistory();
        foreach ([['mode'=>'dates','dates'=>['2026-02-01','2026-03-01']],['mode'=>'calendar','months'=>[2,3],'slots'=>[[1,15]]]] as $rule) {
            $initial=$cycle->calculate('e','p','2026-01-01','2026-03-31',$rule,[],[],'2026-01-31');
            $first=$initial['windows'][0];
            $events=[['id'=>'x','element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>'2026-01-30','occurrence_key'=>$first['key']]];
            $done=$cycle->calculate('e','p','2026-01-01','2026-03-31',$rule,$initial['windows'],$events,'2026-01-31');
            self::assertTrue($done['windows'][0]['executed']);self::assertSame($initial['windows'][1]['key'],$done['windows'][1]['key']);
            $events[]=['id'=>'r','element_id'=>'e','plan_id'=>'p','type'=>'reverse','date'=>'2026-01-31','target_id'=>'x'];
            self::assertFalse($cycle->calculate('e','p','2026-01-01','2026-03-31',$rule,$initial['windows'],$events,'2026-01-31')['windows'][0]['executed']);
        }
    }

    public function test_legacy_anchor_and_explicit_first_date_keep_distinct_contracts(): void
    {
        $cycle=new CycleEventHistory();
        $rule=['mode'=>'interval','unit'=>'months','every'=>3];
        $legacy=$cycle->calculate('e','p','2026-01-01','2026-12-31',$rule,[],[],'2026-01-01');
        $first=$cycle->calculate('e','p','2026-01-01','2026-12-31',$rule+['start_is_first'=>true],[],[],'2026-01-01');
        self::assertSame('2026-04-01',$legacy['proposed'][0]['start']);
        self::assertSame('2026-01-01',$first['proposed'][0]['start']);
        self::assertSame('proposed',$first['proposed'][0]['commitment']);
    }

    public function test_long_daily_horizon_only_calculates_the_next_window(): void
    {
        $result=(new CycleEventHistory())->calculate('e','p','2000-01-01','2030-01-01',
            ['mode'=>'interval','unit'=>'days','every'=>1],[],[],'2026-01-01');
        self::assertCount(1,$result['proposed']);
        self::assertSame('2000-01-02',$result['proposed'][0]['start']);
    }

    public function test_reversed_origin_supersedes_only_the_uncommitted_derived_proposal(): void
    {
        [$cycle,$rule,$windows,$events]=$this->derivedCycle();
        $events[]=$this->reversal('rx','x','2026-01-02');
        $result=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$windows,$events,'2026-01-02');
        self::assertFalse($result['requires_review']);
        self::assertSame([$windows[1]['key']],array_column($result['superseded'],'key'));
        self::assertSame([$windows[0]['key']],array_column($result['proposed'],'key'));
        self::assertCount(2,$result['preserved']);
        self::assertSame([],$result['pending']);
        self::assertSame($windows[1]['start'],$result['superseded'][0]['start']);
    }

    public function test_reversed_origin_requires_review_for_a_scheduled_dependent(): void
    {
        [$cycle,$rule,$windows,$events]=$this->derivedCycle();
        $windows[1]['commitment']='scheduled';
        $events[]=$this->reversal('rx','x','2026-01-02');
        $result=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$windows,$events,'2026-01-02');
        self::assertSame('requires_review',$result['status']);
        self::assertSame([$windows[1]['key']],array_column($result['conflicts'],'key'));
        self::assertSame([],$result['proposed']);
        self::assertSame([],$result['superseded']);
        self::assertCount(1,$result['candidate_proposals']);
    }

    public function test_scheduled_matching_window_is_not_proposed_twice(): void
    {
        [$cycle,$rule,$windows,$events]=$this->derivedCycle();
        $windows[1]['commitment']='scheduled';
        $result=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$windows,$events,'2026-01-01');
        self::assertSame('ready',$result['status']);
        self::assertCount(1,$result['pending']);
        self::assertSame([],$result['proposed']);
        self::assertCount(2,$result['windows']);
    }

    public function test_missing_anchor_returns_incomplete_and_preserves_commitments(): void
    {
        $window=$this->occurrence('saved','2026-02-01');
        $result=(new CycleEventHistory())->calculate('e','p',null,'2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[$window],[],'2026-01-01');
        self::assertSame('incomplete',$result['status']);
        self::assertSame(['anchor'],$result['missing_fields']);
        self::assertSame([],$result['proposed']);
        self::assertCount(1,$result['preserved']);
        self::assertTrue($result['requires_review']);
    }

    public function test_missing_frequency_is_not_replaced_with_an_invented_default(): void
    {
        $cycle=new CycleEventHistory();
        $result=$cycle->calculate('e','p','2026-01-01','2026-12-31',[],[],[],'2026-01-01');
        self::assertSame('incomplete',$result['status']);
        self::assertSame(['rule.mode'],$result['missing_fields']);
        self::assertSame([],$result['windows']);
        $result=$cycle->calculate('e','p','2026-01-01','2026-12-31',['mode'=>'interval'],[],[],'2026-01-01');
        self::assertSame(['rule.unit','rule.every'],$result['missing_fields']);
    }

    public function test_known_execution_is_a_baseline_without_a_fabricated_history_event(): void
    {
        $result=(new CycleEventHistory())->calculate('e','p',null,'2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[],[],'2026-03-01',null,null,'2026-01-31');
        self::assertSame('ready',$result['status']);
        self::assertSame('2026-02-28',$result['proposed'][0]['start']);
        self::assertSame([],$result['history']['executions']);
        self::assertArrayNotHasKey('origin_execution_id',$result['proposed'][0]);
    }

    public function test_vigency_is_inclusive_and_never_removes_saved_commitments(): void
    {
        $cycle=new CycleEventHistory();
        $rule=['mode'=>'interval','unit'=>'months','every'=>1];
        $result=$cycle->calculate('e','p','2026-01-01','2026-12-31',$rule,[],[],'2026-01-01',null,'2026-02-01');
        self::assertSame('2026-02-01',$result['proposed'][0]['start']);
        $window=$result['proposed'][0];$window['commitment']='scheduled';
        $result=$cycle->calculate('e','p','2026-01-01','2026-12-31',$rule,[$window],[],'2026-01-01',null,'2026-01-31');
        self::assertSame([],$result['proposed']);
        self::assertSame('ready',$result['status']);
        self::assertSame([$window['key']],array_column($result['pending'],'key'));
        self::assertCount(1,$result['preserved']);
    }

    public function test_horizon_before_start_is_empty_without_invalidating_saved_windows(): void
    {
        $window=$this->occurrence('saved','2027-02-01');
        $result=(new CycleEventHistory())->calculate('e','p','2027-01-01','2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[$window],[],'2026-01-01');
        self::assertSame('ready',$result['status']);
        self::assertSame([],$result['proposed']);
        self::assertCount(1,$result['pending']);
    }

    public function test_latest_real_date_wins_and_registration_order_breaks_ties(): void
    {
        $windows=[$this->occurrence('a','2026-01-01'),$this->occurrence('b','2026-01-02'),$this->occurrence('c','2026-01-03')];
        $events=[$this->execution('x','a','2026-02-02'),$this->execution('y','b','2026-02-01'),$this->execution('z','c','2026-02-02')];
        $result=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],$windows,$events,'2026-02-03');
        self::assertSame('2026-03-02',$result['proposed'][0]['start']);
        self::assertSame('z',$result['proposed'][0]['origin_execution_id']);
    }

    public function test_nonexistent_origin_is_rejected_even_without_an_execution(): void
    {
        $window=$this->occurrence('a','2026-01-01')+['origin_execution_id'=>'missing'];
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p',[$window],[],'2026-01-01');
    }

    public function test_future_known_execution_and_purchase_are_rejected(): void
    {
        $cycle=new CycleEventHistory();
        $rule=['mode'=>'interval','unit'=>'months','every'=>1];
        foreach ([['2026-02-01',null],[null,'2026-02-01']] as [$purchase,$known]) {
            try {
                $cycle->calculate('e','p','2026-03-01','2026-12-31',$rule,[],[],'2026-01-01',$purchase,null,$known);
                self::fail('Future source dates must be rejected.');
            } catch (DomainException $error) {
                self::assertNotSame('',$error->getMessage());
            }
        }
    }

    public function test_invalid_rule_is_rejected_even_outside_the_horizon(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new CycleEventHistory())->calculate('e','p','2027-01-01','2026-01-01',
            ['mode'=>'interval','unit'=>'months','every'=>0],[],[],'2026-01-01');
    }

    public function test_calendar_and_exact_date_identities_match_the_existing_generator(): void
    {
        $rules=[['mode'=>'calendar','months'=>[1,2,3],'slots'=>[[1,15],[16,31]]],
            ['mode'=>'dates','dates'=>['2026-01-01','2026-02-28','2026-03-01']]];
        foreach ($rules as $rule) foreach ([false,true] as $first) {
            $rule['start_is_first']=$first;
            $expected=(new \App\Services\Sgi\ActivityGenerator())->generate('p','2026-01-01','2026-01-01','2026-03-31',$rule,afterAnchor:true);
            $actual=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-03-31',$rule,[],[],'2026-01-01');
            self::assertSame(array_column($expected,'key'),array_column($actual['proposed'],'key'));
        }
    }

    public function test_numeric_string_execution_identifiers_survive_another_calculation(): void
    {
        $cycle=new CycleEventHistory();
        $rule=['mode'=>'interval','unit'=>'months','every'=>1];
        $windows=[$this->occurrence('1','2026-01-01')];
        $events=[$this->execution('123','1','2026-01-01')];
        $result=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$windows,$events,'2026-01-01');
        self::assertSame('123',$result['proposed'][0]['origin_execution_id']);
        $again=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$result['windows'],$events,'2026-01-01');
        self::assertSame($result['windows'],$again['windows']);
        self::assertSame($result['proposed'],$again['proposed']);
        self::assertSame($result['history']['executions'],$again['history']['executions']);
    }

    public function test_missing_purchase_does_not_invent_an_acquisition_or_execution(): void
    {
        $result=(new CycleEventHistory())->calculate('e','p',null,'2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[],[],'2026-01-01');
        self::assertSame('incomplete',$result['status']);
        self::assertSame([],$result['history']['executions']);
        self::assertSame([],$result['proposed']);
    }

    public function test_purchase_cannot_follow_the_anchor_or_known_execution(): void
    {
        $rule=['mode'=>'interval','unit'=>'months','every'=>1];
        foreach ([['2026-01-01',null],[null,'2026-01-01']] as [$anchor,$known]) {
            try {
                (new CycleEventHistory())->calculate('e','p',$anchor,'2026-12-31',$rule,[],[],
                    '2026-03-01','2026-02-01',null,$known);
                self::fail('Purchase chronology must be validated.');
            } catch (DomainException $error) {
                self::assertNotSame('',$error->getMessage());
            }
        }
    }

    public function test_expired_cycle_keeps_history_after_a_late_execution(): void
    {
        $window=$this->occurrence('saved','2026-02-01');
        $result=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[$window],[$this->execution('x','saved','2026-03-05')],
            '2026-03-05',null,'2026-02-28');
        self::assertSame('ready',$result['status']);
        self::assertSame([],$result['proposed']);
        self::assertTrue($result['preserved'][0]['executed']);
    }

    public function test_invalid_validity_preceding_the_anchor_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->calculate('e','p','2026-02-01','2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[],[],'2026-01-01',null,'2026-01-31');
    }

    public function test_malformed_payloads_fail_without_warnings_or_partial_results(): void
    {
        $rules=[['mode'=>'calendar','months'=>'1,2'],['mode'=>'calendar','slots'=>['bad']],
            ['mode'=>'dates','dates'=>'2026-01-01'],['mode'=>'dates','dates'=>[[]]],
            ['mode'=>'interval','every'=>1,'unit'=>'months','start_is_first'=>'true']];
        foreach ($rules as $rule) {
            try {
                (new CycleEventHistory())->calculate('e','p',null,'2026-12-31',$rule,[],[],'2026-01-01');
                self::fail('Malformed rules must be rejected even when the anchor is missing.');
            } catch (DomainException $error) {
                self::assertNotSame('',$error->getMessage());
            }
        }
    }

    public function test_existing_metadata_is_preserved_and_input_execution_flags_are_not_trusted(): void
    {
        $window=$this->occurrence('saved','2026-02-01')+['executed'=>true,'commitment'=>'scheduled','evidence_reference'=>'historical.pdf'];
        $result=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-12-31',
            ['mode'=>'interval','unit'=>'months','every'=>1],[$window],[],'2026-01-01');
        self::assertFalse($result['preserved'][0]['executed']);
        self::assertSame('historical.pdf',$result['preserved'][0]['evidence_reference']);
        self::assertTrue($window['executed']);
        self::assertTrue($result['requires_review']);
    }

    public function test_same_dated_identity_with_another_origin_requires_explicit_review(): void
    {
        [$cycle,$rule,$windows,$events]=$this->derivedCycle();
        $events[]=$this->reversal('rx','x','2026-01-02');
        $events[]=$this->execution('y',$windows[0]['key'],'2026-01-01');
        $result=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$windows,$events,'2026-01-02');
        self::assertTrue($result['requires_review']);
        self::assertSame('x',$result['conflicts'][0]['origin_execution_id']);
        self::assertSame('y',$result['candidate_proposals'][0]['origin_execution_id']);
        self::assertSame([],$result['proposed']);
        self::assertCount(2,$result['windows']);
    }

    public function test_same_window_under_another_key_is_not_duplicated_after_execution(): void
    {
        $window=$this->occurrence('legacy-key','2026-02-01');
        $result=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-03-31',
            ['mode'=>'dates','dates'=>['2026-02-01','2026-03-01']],[$window],
            [$this->execution('x','legacy-key','2026-02-02')],'2026-02-03');
        self::assertTrue($result['requires_review']);
        self::assertSame([],$result['proposed']);
        self::assertCount(1,array_filter($result['windows'],static fn ($row)=>$row['start']==='2026-02-01'));
        self::assertSame('legacy-key',$result['conflicts'][0]['key']);
    }

    public function test_period_validity_limits_its_start_without_truncating_the_window(): void
    {
        $rule=['mode'=>'calendar','months'=>[2],'slots'=>[[1,15],[16,31]]];
        $result=(new CycleEventHistory())->calculate('e','p','2026-01-01','2026-03-31',$rule,
            [],[],'2026-01-01',null,'2026-02-10');
        self::assertCount(1,$result['proposed']);
        self::assertSame('2026-02-01',$result['proposed'][0]['start']);
        self::assertSame('2026-02-15',$result['proposed'][0]['end']);
    }

    public function test_invalid_history_is_rejected_instead_of_returning_partial_state(): void
    {
        $window=$this->occurrence('a','2026-01-01');
        $execution=$this->execution('x','a','2026-01-01');
        $invalidEvents=[[$execution,$execution],[$execution,$this->reversal('r','x','2025-12-31')],
            [$execution,$this->reversal('r','x','2026-01-02'),$this->reversal('r2','x','2026-01-02')],
            [array_replace($execution,['plan_id'=>'other'])],
            [array_replace($execution,['reversed'=>false])],
            [array_replace($execution,['occurrence_key'=>[]])]];
        foreach ($invalidEvents as $events) {
            try {
                (new CycleEventHistory())->replay('e','p',[$window],$events,'2026-01-02');
                self::fail('Invalid history must be rejected.');
            } catch (DomainException $error) {
                self::assertNotSame('',$error->getMessage());
            }
        }
    }

    public function test_duplicate_occurrence_keys_are_rejected(): void
    {
        $window=$this->occurrence('a','2026-01-01');
        $this->expectException(DomainException::class);
        (new CycleEventHistory())->replay('e','p',[$window,$window],[],'2026-01-01');
    }

    public function test_conflicting_keys_do_not_hide_a_second_identity_conflict(): void
    {
        $rule=['mode'=>'dates','dates'=>['2026-02-01']];
        $cycle=new CycleEventHistory();
        $candidate=$cycle->calculate('e','p','2026-01-01','2026-12-31',$rule,[],[],'2026-01-01')['proposed'][0];
        $sameKey=$candidate;
        $sameKey['start']='2026-03-01';
        $sameKey['end']='2026-03-01';
        $sameKey['commitment']='scheduled';
        $other=$this->occurrence('legacy-key','2026-02-01');
        $result=$cycle->calculate('e','p','2026-01-01','2026-12-31',$rule,[$sameKey,$other],[],'2026-01-01');
        self::assertTrue($result['requires_review']);
        self::assertEqualsCanonicalizing([$candidate['key'],'legacy-key'],array_column($result['conflicts'],'key'));
        self::assertSame([],$result['proposed']);
    }

    private function occurrence(string $key, string $date): array
    {
        return ['key'=>$key,'element_id'=>'e','plan_id'=>'p','start'=>$date,'end'=>$date];
    }

    private function execution(string $id, string $key, string $date): array
    {
        return ['id'=>$id,'element_id'=>'e','plan_id'=>'p','type'=>'execute','date'=>$date,'occurrence_key'=>$key];
    }

    private function reversal(string $id, string $target, string $date): array
    {
        return ['id'=>$id,'element_id'=>'e','plan_id'=>'p','type'=>'reverse','date'=>$date,'target_id'=>$target];
    }

    private function derivedCycle(): array
    {
        $cycle=new CycleEventHistory();
        $rule=['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true];
        $windows=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,[],[],'2026-01-01')['windows'];
        $events=[$this->execution('x',$windows[0]['key'],'2026-01-01')];
        $windows=$cycle->calculate('e','p','2026-01-01','2026-06-01',$rule,$windows,$events,'2026-01-01')['windows'];
        return [$cycle,$rule,$windows,$events];
    }
}
