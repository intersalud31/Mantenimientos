<?php

namespace Tests\Unit\Sgi;

use App\Services\Sgi\ActivityGenerator;
use App\Services\Sgi\ActivityQuantities;
use DomainException;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

final class BusinessRulesTest extends TestCase
{
    public function test_monthly_anchor_recovers_after_february(): void
    {
        $rows = (new ActivityGenerator())->generate('p', '2024-01-31', '2024-01-01', '2024-04-30', ['unit' => 'months']);
        $this->assertSame(['2024-01-31', '2024-02-29', '2024-03-31', '2024-04-30'], array_column($rows, 'start'));
    }

    public function test_yearly_leap_anchor_and_cross_year_continuity(): void
    {
        $g = new ActivityGenerator();
        $rows = $g->generate('p', '2024-02-29', '2025-01-01', '2028-12-31', ['unit' => 'years']);
        $this->assertSame(['2025-02-28', '2026-02-28', '2027-02-28', '2028-02-29'], array_column($rows, 'start'));
        $full = $g->generate('p', '2025-11-20', '2025-01-01', '2026-12-31', ['unit' => 'months', 'every' => 3]);
        $part = $g->generate('p', '2025-11-20', '2026-01-01', '2026-12-31', ['unit' => 'months', 'every' => 3]);
        $this->assertSame(array_slice($full, 1), $part);
    }

    public function test_twice_monthly_is_not_every_fifteen_days(): void
    {
        $g = new ActivityGenerator();
        $rows = $g->generate('kit', '2025-01-01', '2025-01-01', '2025-03-31', ['mode' => 'calendar', 'slots' => [[1, 15], [16, 31]]]);
        $this->assertCount(6, $rows);
        $this->assertSame('2025-02-28', $rows[3]['end']);
        $this->assertSame('period', $rows[0]['precision']);
        $this->assertCount(6, array_unique(array_column($rows, 'key')));
    }

    public function test_specific_months_dates_and_determinism(): void
    {
        $g = new ActivityGenerator();
        $rule = ['mode' => 'calendar', 'months' => [9, 3, 3]];
        $a = $g->generate('p', '2026-01-01', '2026-01-01', '2026-12-31', $rule);
        $this->assertSame($a, $g->generate('p', '2026-01-01', '2026-01-01', '2026-12-31', $rule));
        $this->assertSame(['2026-03-01', '2026-09-01'], array_column($a, 'start'));
        $this->assertSame('month', $a[0]['precision']);
        $dates = $g->generate('p', '2026-01-01', '2026-01-01', '2026-12-31', ['mode' => 'dates', 'dates' => ['2026-03-10', '2026-03-10', '2026-02-10']]);
        $this->assertSame(['2026-02-10', '2026-03-10'], array_column($dates, 'start'));
    }

    public function test_end_date_and_weekly_interval(): void
    {
        $rows = (new ActivityGenerator())->generate('p', '2026-12-25', '2026-12-01', '2027-02-01', ['unit' => 'weeks'], '2027-01-01');
        $this->assertSame(['2026-12-25', '2027-01-01'], array_column($rows, 'start'));
    }

    public function test_exceeding_limit_throws_instead_of_truncating(): void
    {
        $this->expectException(OverflowException::class);
        (new ActivityGenerator())->generate('p', '2026-01-01', '2026-01-01', '2026-01-10', ['unit' => 'days'], null, 2);
    }

    public function test_invalid_date_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ActivityGenerator::date('2026-02-30');
    }

    public function test_invalid_interval_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ActivityGenerator())->generate('p', '2026-01-01', '2026-01-01', '2026-02-01', ['every' => 0]);
    }

    public function test_invalid_generation_range_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ActivityGenerator())->generate('p', '2026-01-01', '2027-01-01', '2026-12-31', []);
    }

    public function test_quantity_overflow_is_rejected_atomically(): void
    {
        $q = new ActivityQuantities(PHP_INT_MAX);
        try { $q->record('a', 'expand', 1, 'Overflow'); $this->fail('Must reject'); }
        catch (DomainException $e) { $this->assertSame([], $q->history()); }
        $this->assertSame(PHP_INT_MAX, $q->totals()['authorized']);
    }

    public function test_zero_original_quantity_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        new ActivityQuantities(0);
    }

    public function test_missing_dependency_is_rejected(): void
    {
        $q = new ActivityQuantities(1);
        $this->expectException(DomainException::class);
        $q->record('e', 'execute', 1, 'Done', ['missing']);
    }

    public function test_partial_execution_expansion_cancellation_and_reversal(): void
    {
        $q = new ActivityQuantities(10);
        $q->record('e1', 'execute', 4, 'Partial');
        $q->record('a1', 'expand', 2, 'Additional scope');
        $q->record('c1', 'cancel', 3, 'Unavailable');
        $this->assertSame(['original'=>10, 'authorized'=>12, 'executed'=>4, 'cancelled'=>3, 'pending'=>5], $q->totals());
        $q->reverse('c1', 'Incorrect cancellation');
        $this->assertSame(8, $q->totals()['pending']);
        $this->assertTrue($q->history()['c1']['reversed']);
    }

    public function test_invalid_operation_does_not_mutate_state(): void
    {
        $q = new ActivityQuantities(2);
        foreach ([['x','execute',3], ['x','cancel',3], ['x','expand',-1], ['x','unknown',1]] as [$id,$type,$amount]) {
            try { $q->record($id, $type, $amount, 'Reason'); $this->fail('Must reject'); }
            catch (DomainException $e) { $this->assertSame([], $q->history()); }
        }
        $this->assertSame(2, $q->totals()['pending']);
    }

    public function test_expansion_cannot_be_reversed_when_consumed(): void
    {
        $q = new ActivityQuantities(2);
        $q->record('a', 'expand', 3, 'Scope');
        $q->record('e', 'execute', 5, 'Completed');
        try { $q->reverse('a', 'Wrong'); $this->fail('Must reject'); }
        catch (DomainException $e) { $this->assertSame(5, $q->totals()['authorized']); }
    }

    public function test_dependencies_and_duplicate_operations_are_rejected(): void
    {
        $q = new ActivityQuantities(2);
        $q->record('a', 'expand', 1, 'Scope');
        $q->record('e', 'execute', 1, 'Done', ['a']);
        try { $q->reverse('a', 'Wrong'); $this->fail('Must reject'); }
        catch (DomainException $e) { $this->assertFalse($q->history()['a']['reversed']); }
        $q->reverse('e', 'Wrong execution');
        $q->reverse('a', 'Wrong scope');
        $this->expectException(DomainException::class);
        $q->reverse('a', 'Duplicate');
    }

    public function test_duplicate_record_id_is_rejected(): void
    {
        $q = new ActivityQuantities(2);
        $q->record('a', 'execute', 1, 'Done');
        $this->expectException(DomainException::class);
        $q->record('a', 'execute', 1, 'Again');
    }

    public function test_periods_colliding_in_february_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ActivityGenerator())->generate('p', '2026-02-01', '2026-02-01', '2026-02-28',
            ['mode'=>'calendar', 'slots'=>[[28,28],[31,31]]]);
    }

    public function test_quantities_remain_consistent_through_a_sequence(): void
    {
        $q = new ActivityQuantities(100);
        for ($i = 0; $i < 50; $i++) {
            $q->record('e'.$i, 'execute', 1, 'Partial');
            $totals = $q->totals();
            $this->assertGreaterThanOrEqual(0, $totals['pending']);
            $this->assertSame($totals['authorized'], $totals['executed'] + $totals['cancelled'] + $totals['pending']);
        }
        for ($i = 49; $i >= 0; $i--) $q->reverse('e'.$i, 'Correction');
        $this->assertSame(100, $q->totals()['pending']);
    }

    public function test_cancelling_remaining_balance_does_not_claim_full_execution(): void
    {
        $q = new ActivityQuantities(10);
        $q->record('e', 'execute', 3, 'Done');
        $q->record('c', 'cancel', 7, 'Early closure');
        $this->assertSame(0, $q->totals()['pending']);
        $this->assertSame(3, $q->totals()['executed']);
        $this->assertSame(10, $q->totals()['original']);
    }
}
