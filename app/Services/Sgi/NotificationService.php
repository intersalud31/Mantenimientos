<?php

namespace App\Services\Sgi;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Guard;

final class NotificationService
{
    public function __construct(private readonly PlanningService $planning) {}

    public function collect(Guard $guard, string $today): array
    {
        $until=CarbonImmutable::parse($today,'America/Bogota')->addDays(7)->format('Y-m-d');
        $groups=['overdue'=>[], 'upcoming'=>[], 'today'=>[], 'review'=>[]];
        $unique=[]; $representedPlans=[];
        $pending=$this->planning->upcoming($guard,$today);
        $programmed=$this->planning->programmed($guard,'');
        foreach ($pending as $row) {
            $item=['key'=>$row->occurrence_key,'snapshot'=>$row->snapshot,'expected'=>$row->scheduled_end,'scheduled'=>null,'review'=>false];
            $this->addExpected($groups,$unique,$item,$today,$until);
            if (isset($unique[$item['key']])) $representedPlans[$item['snapshot']['plan']['id']]=true;
        }
        foreach ($programmed as $row) {
            $item=['key'=>$row->occurrence_key,'snapshot'=>$row->snapshot,'expected'=>$row->expected_end,'scheduled'=>$row->scheduled_on,'review'=>$row->origin_reversed_at!==null];
            if (!$item['review']) $this->addExpected($groups,$unique,$item,$today,$until);
            if ($row->scheduled_on===$today) { $groups['today'][]=$item; $unique[$item['key']]=true; }
            if (isset($unique[$item['key']])) $representedPlans[$item['snapshot']['plan']['id']]=true;
        }
        $groups['review']=$this->planning->cyclesRequiringReview($guard,$today);
        foreach ($groups['review'] as $plan) if (!isset($representedPlans[$plan['plan_id']])) $unique['review:'.$plan['plan_id']]=true;
        return ['groups'=>$groups,'total'=>count($unique)];
    }

    private function addExpected(array &$groups, array &$unique, array $item, string $today, string $until): void
    {
        $date=$item['expected'];
        $category=$date<$today ? 'overdue' : ($date<=$until ? 'upcoming' : null);
        if ($category!==null) { $groups[$category][]=$item; $unique[$item['key']]=true; }
    }

    public function summary(Guard $guard, string $today): array
    {
        $data=$this->collect($guard,$today); $groups=$data['groups'];
        $labels=['overdue'=>['Vencidas','danger'], 'upcoming'=>['Próximos 7 días','warning'], 'today'=>['Para hoy','info'], 'review'=>['Planes por revisar','warning']];
        $items=[];
        foreach ($labels as $key=>[$title,$tone]) {
            $count=count($groups[$key]);
            if ($key==='review' && !$count) continue;
            $items[]=['title'=>$title,'description'=>$count.' '.($key==='review' ? 'plan(es) requieren revisión.' : 'intervención(es).'),
                'tone'=>$tone,'route'=>'sgi.notifications','route_params'=>['category'=>$key]];
        }
        return ['total'=>$data['total'],'items'=>$items,'empty_message'=>'No tienes notificaciones pendientes.'];
    }
}
