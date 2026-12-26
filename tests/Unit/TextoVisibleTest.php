<?php

namespace Tests\Unit;

use App\Support\TextoVisible;
use PHPUnit\Framework\TestCase;

final class TextoVisibleTest extends TestCase
{
    public function test_formatea_nombres_areas_y_conserva_siglas_cortas(): void
    {
        self::assertSame('Idelgardo Buelvas', TextoVisible::nombreOArea('IDELGARDO BUELVAS'));
        self::assertSame('María Fernanda Arias', TextoVisible::nombreOArea('MARÍA FERNANDA ARIAS'));
        self::assertSame('Disponible (Fallo En Puerto De Carga)', TextoVisible::nombreOArea('DISPONIBLE (FALLO EN PUERTO DE CARGA)'));
        self::assertSame('Sistemas', TextoVisible::nombreOArea('SISTEMAS'));
        self::assertSame('CAAS', TextoVisible::nombreOArea('CAAS', true));
        self::assertSame('Ana', TextoVisible::nombreOArea('ANA'));
        self::assertSame('', TextoVisible::nombreOArea(null));
    }
}
