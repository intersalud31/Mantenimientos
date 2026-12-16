<?php

namespace App\Services\Legacy;

use Carbon\CarbonImmutable;

final class AntiguedadEquipo
{
    public function label(?string $fechaAdquisicion, ?string $declaracion = null): string
    {
        if (!$fechaAdquisicion) {
            return match ($declaracion) {
                'menor_un_ano' => 'Menos de un año',
                'un_ano_o_mas' => 'Un año o más',
                default => 'Antigüedad no registrada',
            };
        }

        try {
            $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $fechaAdquisicion, 'America/Bogota');
        } catch (\Throwable) {
            return 'Antigüedad no registrada';
        }
        $hoy = CarbonImmutable::today('America/Bogota');

        if (!$fecha || $fecha->format('Y-m-d') !== $fechaAdquisicion || $fecha->greaterThan($hoy)) {
            return 'Antigüedad no registrada';
        }

        return $hoy->lessThan($fecha->addYearNoOverflow()) ? 'Menos de un año' : 'Un año o más';
    }
}
