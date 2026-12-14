<?php

namespace Tests\Unit\Sgi;

use App\Services\Sgi\ActivityGenerator;
use App\Services\Sgi\PlanningOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlanningOptionsTest extends TestCase
{
    public static function frequencies(): array
    {
        return [['daily',365],['weekly',53],['fortnightly',27],['monthly',12],['bimonthly',6],
            ['quarterly',4],['semiannual',2],['annual',1],['twice_monthly',24]];
    }

    #[DataProvider('frequencies')]
    public function test_presets_round_trip_without_changing_the_schedule(string $frequency, int $count): void
    {
        $rule=PlanningOptions::PRESETS[$frequency];
        self::assertSame($frequency,PlanningOptions::frequency($rule));
        self::assertSame(PlanningOptions::FREQUENCIES[$frequency],PlanningOptions::label($rule));
        self::assertCount($count,(new ActivityGenerator())->generate('test','2026-01-01','2026-01-01','2026-12-31',$rule));
    }

    public function test_custom_rules_keep_their_meaning(): void
    {
        self::assertSame('Cada 5 meses',PlanningOptions::label(['mode'=>'interval','unit'=>'months','every'=>5]));
        self::assertSame('calendar',PlanningOptions::frequency(['mode'=>'calendar','months'=>[3,9],'slots'=>[[1,31]]]));
        self::assertSame('dates',PlanningOptions::frequency(['mode'=>'dates','dates'=>['2026-12-11']]));
    }
}
