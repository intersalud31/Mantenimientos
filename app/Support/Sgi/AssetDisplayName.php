<?php

namespace App\Support\Sgi;

/** Presentation only: unknown names are never changed automatically. */
final class AssetDisplayName
{
    private const FORMS = [
        ['aire acondicionado', 'aires acondicionados'],
        ['silla', 'sillas'],
        ['botiquín', 'botiquines', 'botiquin'],
        ['camilla', 'camillas'],
        ['extintor', 'extintores'],
        ['mesa', 'mesas'],
        ['escritorio', 'escritorios'],
        ['computador', 'computadores'],
        ['computadora', 'computadoras'],
        ['monitor', 'monitores'],
        ['impresora', 'impresoras'],
        ['archivador', 'archivadores'],
        ['dispensador', 'dispensadores'],
        ['ventilador', 'ventiladores'],
        ['estante', 'estantes'],
        ['pantalla', 'pantallas'],
        ['cámara', 'cámaras', 'camara', 'camaras'],
        ['equipo', 'equipos'],
    ];

    public static function label(string $name, bool $plural): string
    {
        return self::convert($name, $plural) ?? $name;
    }

    public static function unit(string $name, int $number): string
    {
        $singular = self::convert($name, false);
        return $singular === null ? 'Unidad '.$number.' · '.$name : $singular.' '.$number;
    }

    private static function convert(string $name, bool $plural): ?string
    {
        foreach (self::FORMS as $forms) {
            foreach ($forms as $form) {
                $pattern = '/^('.preg_quote($form, '/').')(?=$|\s+(?:de|del|para|con|sin|tipo|marca)\b)(.*)$/iu';
                if (!preg_match($pattern, $name, $match)) continue;
                $head = $forms[$plural ? 1 : 0];
                if (mb_strtoupper($match[1], 'UTF-8') === $match[1]) {
                    $head = mb_strtoupper($head, 'UTF-8');
                } elseif (mb_strtoupper(mb_substr($match[1], 0, 1, 'UTF-8'), 'UTF-8') === mb_substr($match[1], 0, 1, 'UTF-8')) {
                    $head = mb_strtoupper(mb_substr($head, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($head, 1, null, 'UTF-8');
                }
                return $head.$match[2];
            }
        }
        return null;
    }
}
