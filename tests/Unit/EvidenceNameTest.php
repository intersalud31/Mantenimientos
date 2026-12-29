<?php

namespace Tests\Unit;

use App\Support\EvidenceName;
use PHPUnit\Framework\TestCase;

final class EvidenceNameTest extends TestCase
{
    public function test_names_are_readable_safe_and_distinct_for_different_files(): void
    {
        $first = EvidenceName::ti(784, '2026-12-22', 'constancias/one.pdf');
        self::assertMatchesRegularExpression('/^TI_Mantenimiento_Activo-784_2026-12-22_[a-f0-9]{8}\.pdf$/', $first);
        self::assertNotSame($first, EvidenceName::ti(784, '2026-12-22', 'constancias/two.pdf'));
        $sgi = EvidenceName::sgi('Inspección', '../../Botiquín', null, '2026-12-22', 'sgi/constancias/abc.pdf');
        self::assertMatchesRegularExpression('/^SGI_Inspeccion_Botiquin_2026-12-22_[a-f0-9]{8}\.pdf$/', $sgi);
        self::assertStringNotContainsString('/', $sgi);
        self::assertStringContainsString('_Sin-fecha_', EvidenceName::ti(null, null, 'old.pdf'));
    }
}
