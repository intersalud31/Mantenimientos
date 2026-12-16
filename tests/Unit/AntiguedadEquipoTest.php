<?php

namespace Tests\Unit;

use App\Services\Legacy\AntiguedadEquipo;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class AntiguedadEquipoTest extends TestCase
{
    public function test_aniversario_y_fechas_desconocidas(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00', 'America/Bogota'));
        try {
            $service = new AntiguedadEquipo();
            self::assertSame('Menos de un año', $service->label(null, 'menor_un_ano'));
            self::assertSame('Un año o más', $service->label(null, 'un_ano_o_mas'));
            self::assertSame('Un año o más', $service->label('2024-01-01', 'menor_un_ano'));
            self::assertSame('Menos de un año', $service->label('2025-12-16'));
            self::assertSame('Un año o más', $service->label('2025-12-15'));
            self::assertSame('Un año o más', $service->label('2024-01-01'));
            foreach ([null, '', 'invalid', '2026-12-16', '2026-02-30'] as $date) {
                self::assertSame('Antigüedad no registrada', $service->label($date));
            }
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2025-02-28', 'America/Bogota'));
            self::assertSame('Un año o más', $service->label('2024-02-29'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
