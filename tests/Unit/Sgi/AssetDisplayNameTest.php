<?php

namespace Tests\Unit\Sgi;

use App\Support\Sgi\AssetDisplayName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssetDisplayNameTest extends TestCase
{
    public static function forms(): array
    {
        return [
            ['Sillas','Silla','Sillas'],
            ['silla','silla','sillas'],
            ['Aire acondicionado','Aire acondicionado','Aires acondicionados'],
            ['Aires acondicionados','Aire acondicionado','Aires acondicionados'],
            ['Botiquin','Botiquín','Botiquines'],
            ['Camillas','Camilla','Camillas'],
            ['Extintor tipo ABC','Extintor tipo ABC','Extintores tipo ABC'],
            ['EXTINTORES tipo BC','EXTINTOR tipo BC','EXTINTORES tipo BC'],
            ['Mesas de examen','Mesa de examen','Mesas de examen'],
        ];
    }

    #[DataProvider('forms')]
    public function test_known_forms_are_used_for_rows_and_units(string $input, string $singular, string $plural): void
    {
        self::assertSame($singular,AssetDisplayName::label($input,false));
        self::assertSame($plural,AssetDisplayName::label($input,true));
        self::assertSame($singular.' 2',AssetDisplayName::unit($input,2));
    }

    public function test_unknown_names_are_not_inflected_or_lost(): void
    {
        self::assertSame('UPS',AssetDisplayName::label('UPS',true));
        self::assertSame('Unidad 1 · UPS',AssetDisplayName::unit('UPS',1));
        self::assertSame('Unidad 2 · Sillas especiales',AssetDisplayName::unit('Sillas especiales',2));
    }
}
