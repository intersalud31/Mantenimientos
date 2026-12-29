<?php

namespace App\Services\Sgi;

use App\Security\Sgi\SgiAccess;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;

final class AssetInventorySummary
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function summarize(Guard $guard, array $elements, string $search, string $location): array
    {
        return $this->access->authorized($guard, 'sgi.read', function () use ($elements, $search, $location) {
            $spaces=$this->db->table('sgi_spaces')->orderBy('name')->orderBy('site')->get()->keyBy('id');
            $normalize=static fn ($value)=>mb_strtolower(preg_replace('/\s+/u',' ',trim((string)$value)),'UTF-8');
            $needle=$normalize($search); $groups=[]; $total=0; $filtered=0; $options=[];
            foreach ($elements as $element) {
                $quantity=(int)$element->quantity; $total+=$quantity;
                $space=$spaces[$element->space_id] ?? null;
                $filterKey=$space ? (string)$space->id : 'sin_asignar';
                $historical=trim(implode(' · ',array_filter([$element->area_process ?? '', $element->location ?? ''],static fn ($part)=>trim((string)$part)!=='')));
                $key=$space ? 'space:'.$space->id : 'historical:'.$normalize($historical);
                $label=$space ? trim($space->name.($space->site ? ' · '.$space->site : '')) : 'Sin ubicación asignada'.($historical!=='' ? ' · referencia histórica: '.$historical : '');
                $options[$filterKey]=$space ? $label : 'Sin ubicación asignada';
                if (($needle!=='' && !str_contains($normalize($element->name),$needle)) || ($location!=='' && $location!==$filterKey)) continue;
                $filtered+=$quantity; $nameKey=$normalize($element->name);
                if (!isset($groups[$nameKey])) $groups[$nameKey]=['name'=>$element->name,'quantity'=>0,'locations'=>[]];
                $groups[$nameKey]['quantity']+=$quantity;
                if (!isset($groups[$nameKey]['locations'][$key])) $groups[$nameKey]['locations'][$key]=[
                    'name'=>$label, 'site'=>$space && trim((string)$space->site)!=='' ? $space->site : 'Sin sede asignada',
                    'location'=>$space ? $space->name : $label, 'quantity'=>0,
                ];
                $groups[$nameKey]['locations'][$key]['quantity']+=$quantity;
            }
            uasort($options,static fn ($a,$b)=>strnatcasecmp($a,$b));
            uasort($groups,static fn ($a,$b)=>strnatcasecmp($a['name'],$b['name']));
            foreach ($groups as &$group) {
                $sites=[];
                foreach ($group['locations'] as $place) {
                    $siteKey=$normalize($place['site']);
                    if (!isset($sites[$siteKey])) $sites[$siteKey]=['name'=>$place['site'],'locations'=>[]];
                    $sites[$siteKey]['locations'][]=$place;
                }
                uasort($sites,static fn ($a,$b)=>strnatcasecmp($a['name'],$b['name']));
                foreach ($sites as &$site) usort($site['locations'],static fn ($a,$b)=>strnatcasecmp($a['location'],$b['location']));
                unset($site);
                $group['sites']=array_values($sites);
            }
            unset($group);
            return ['total'=>$total,'filtered'=>$filtered,'groups'=>array_values($groups),'locations'=>$options];
        });
    }
}
