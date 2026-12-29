<?php

namespace App\Support;

use Illuminate\Support\Str;

final class EvidenceName
{
    public static function ti(mixed $code, mixed $date, string $path): string
    {
        return self::build('TI', 'Mantenimiento', $code ? 'Activo-'.$code : 'Activo', $date, $path);
    }

    public static function sgi(mixed $intervention, mixed $name, mixed $code, mixed $date, string $path): string
    {
        $type = match ((string) $intervention) {
            'M Preventivo' => 'Mantenimiento-preventivo',
            'M Correctivo' => 'Mantenimiento-correctivo',
            'Inspección' => 'Inspeccion',
            'Mantenimiento de la ubicación' => 'Mantenimiento-ubicacion',
            default => 'Intervencion',
        };
        $asset = self::part($name, 'Activo');
        if ($code !== null && trim((string) $code) !== '') $asset .= '-'.self::part($code, 'codigo');
        return self::build('SGI', $type, $asset, $date, $path);
    }

    private static function build(string $module, string $type, string $asset, mixed $date, string $path): string
    {
        $date = substr((string) $date, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) $date = 'Sin-fecha';
        return implode('_', [$module, $type, self::part($asset, 'Activo'), $date, substr(hash('sha256', $path), 0, 8)]).'.pdf';
    }

    private static function part(mixed $value, string $fallback): string
    {
        $value = Str::ascii((string) $value);
        $value = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value), '-');
        return substr($value, 0, 60) ?: $fallback;
    }
}
