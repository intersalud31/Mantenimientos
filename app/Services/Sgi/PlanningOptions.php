<?php

namespace App\Services\Sgi;

final class PlanningOptions
{
    public const INTERVENTIONS = ['Inspección', 'M Preventivo', 'M Correctivo', 'Mantenimiento de la ubicación'];

    public const FREQUENCIES = [
        'daily'=>'Diaria', 'weekly'=>'Semanal', 'fortnightly'=>'Cada dos semanas',
        'monthly'=>'Mensual', 'bimonthly'=>'Bimestral (cada dos meses)', 'quarterly'=>'Trimestral',
        'semiannual'=>'Semestral', 'annual'=>'Anual',
        'twice_monthly'=>'Bimensual (dos veces al mes: 1–15 / 16–fin)',
        'interval'=>'Intervalo personalizado', 'calendar'=>'Meses / periodos específicos', 'dates'=>'Fechas exactas',
    ];

    public const PRESETS = [
        'daily'=>['mode'=>'interval','unit'=>'days','every'=>1],
        'weekly'=>['mode'=>'interval','unit'=>'weeks','every'=>1],
        'fortnightly'=>['mode'=>'interval','unit'=>'weeks','every'=>2],
        'monthly'=>['mode'=>'interval','unit'=>'months','every'=>1],
        'bimonthly'=>['mode'=>'interval','unit'=>'months','every'=>2],
        'quarterly'=>['mode'=>'interval','unit'=>'months','every'=>3],
        'semiannual'=>['mode'=>'interval','unit'=>'months','every'=>6],
        'annual'=>['mode'=>'interval','unit'=>'years','every'=>1],
        'twice_monthly'=>['mode'=>'calendar','months'=>[1,2,3,4,5,6,7,8,9,10,11,12],'slots'=>[[1,15],[16,31]]],
    ];

    public static function frequency(array $rule): string
    {
        unset($rule['start_is_first'], $rule['reference_kind']);
        foreach (self::PRESETS as $key=>$preset) {
            if ($rule == $preset) return $key;
        }
        return $rule['mode'];
    }

    public static function label(array $rule): string
    {
        $key=self::frequency($rule);
        if ($key==='interval') {
            $units=['days'=>'días','weeks'=>'semanas','months'=>'meses','years'=>'años'];
            return 'Cada '.$rule['every'].' '.$units[$rule['unit']];
        }
        return self::FREQUENCIES[$key];
    }
}
