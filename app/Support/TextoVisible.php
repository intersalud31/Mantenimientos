<?php

namespace App\Support;

final class TextoVisible
{
    public static function nombreOArea(?string $valor, bool $conservarSiglas = false): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') return '';

        // Preserve short, established acronyms as the inventory already does.
        if ($conservarSiglas && preg_match('/^[A-Z0-9\s]+$/u', $valor) && mb_strlen($valor, 'UTF-8') <= 5) return $valor;

        return mb_convert_case(mb_strtolower($valor, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }
}
