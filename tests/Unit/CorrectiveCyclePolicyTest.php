<?php

namespace Tests\Unit;

use App\Services\Sgi\CorrectiveCyclePolicy;
use PHPUnit\Framework\TestCase;

final class CorrectiveCyclePolicyTest extends TestCase
{
    public function test_only_preventive_plans_are_affected(): void
    {
        $policy = new CorrectiveCyclePolicy();

        self::assertTrue($policy->affects('M Preventivo'));
        self::assertTrue($policy->affects('Mantenimiento preventivo'));
        self::assertFalse($policy->affects('Inspección'));
        self::assertFalse($policy->affects('M Correctivo'));
        self::assertFalse($policy->affects('Mantenimiento de la ubicación'));
    }
}
