<?php
namespace Tests\Unit\Sgi;

use App\Services\Sgi\ActivityGenerator;
use App\Services\Sgi\PlanningOptions;
use PHPUnit\Framework\TestCase;

final class PlanStartTest extends TestCase
{
    public function test_quarterly_first_due_is_after_three_months(): void
    {
        $rows=(new ActivityGenerator())->generate('plan','2026-12-01','2026-12-01','2027-06-01',PlanningOptions::PRESETS['quarterly'],afterAnchor:true);
        self::assertSame(['2027-03-01','2027-06-01'],array_column($rows,'start'));
    }

    public function test_month_end_uses_original_anchor_without_drift(): void
    {
        $rows=(new ActivityGenerator())->generate('plan','2027-01-31','2027-01-31','2027-04-30',PlanningOptions::PRESETS['monthly'],afterAnchor:true);
        self::assertSame(['2027-02-28','2027-03-31','2027-04-30'],array_column($rows,'start'));
    }

    public function test_twice_monthly_uses_next_calendar_period_and_exact_dates_remain_explicit(): void
    {
        $generator=new ActivityGenerator();
        $rows=$generator->generate('plan','2026-12-11','2026-12-11','2026-12-31',PlanningOptions::PRESETS['twice_monthly'],afterAnchor:true);
        self::assertSame(['2026-12-16'],array_column($rows,'start'));
        $rows=$generator->generate('plan','2026-12-11','2026-12-11','2026-12-31',['mode'=>'dates','dates'=>['2026-12-11']],afterAnchor:true);
        self::assertSame('2026-12-11',$rows[0]['start']);
    }
}
