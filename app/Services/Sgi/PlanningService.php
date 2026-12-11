<?php

namespace App\Services\Sgi;

use App\Infrastructure\Sgi\ActivityStore;
use App\Security\Sgi\SgiAccess;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class PlanningService
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function catalog(Guard $guard): array
    {
        return $this->access->authorized($guard, 'sgi.read', fn () => [
            'elements' => $this->db->table('sgi_elements')->orderBy('id')->get(),
            'plans' => $this->db->table('sgi_plans')->orderBy('id')->get(),
            'proposals' => $this->db->table('sgi_proposals')->orderByDesc('created_at')->limit(20)->get(['id','year','status','version']),
        ]);
    }

    public function saveElement(Guard $guard, array $input): int
    {
        $v = Validator::make($input, [
            'id'=>['nullable','integer','min:1'], 'version'=>['required','integer','min:0'],
            'name'=>['required','string','max:160'], 'code'=>['nullable','string','max:100'],
            'mode'=>['required','in:individual,quantity,space'], 'quantity'=>['required','integer','min:1','max:1000000'],
            'active'=>['required','boolean'], 'reason'=>['required','string','max:1000'],
        ])->validate();
        return $this->access->authorized($guard, 'sgi.plan', function ($actor) use ($v) {
            $old = empty($v['id']) ? null : $this->db->table('sgi_elements')->where('id',$v['id'])->first();
            $this->checkVersion($old, $v);
            if ($v['mode'] !== 'quantity' && (int) $v['quantity'] !== 1) throw new DomainException('Elementos individuales y espacios tienen cantidad 1.');
            if ($old && $this->db->table('sgi_plans')->where('element_id',$old->id)->where('quantity','>', $v['quantity'])->exists()) {
                throw new DomainException('La cantidad no puede ser menor que el alcance de sus planes.');
            }
            $values = ['name'=>$v['name'],'code'=>$v['code'] ?? null,'mode'=>$v['mode'],'quantity'=>(int)$v['quantity'],
                'active'=>(bool)$v['active'],'version'=>(int)$v['version']+1];
            if ($old) { $id=(int)$old->id; $this->db->table('sgi_elements')->where('id',$id)->update($values); }
            else $id=$this->db->table('sgi_elements')->insertGetId($values);
            $this->audit('element.saved', (string)$id, $actor, $old, $values, $v['reason']);
            return $id;
        });
    }

    public function savePlan(Guard $guard, array $input): int
    {
        $v = Validator::make($input, [
            'id'=>['nullable','integer','min:1'], 'version'=>['required','integer','min:0'],
            'element_id'=>['required','integer','min:1'], 'intervention'=>['required','string','max:120'],
            'responsible'=>['required','string','max:160'], 'quantity'=>['required','integer','min:1','max:1000000'],
            'anchor'=>['required','date_format:Y-m-d'], 'until'=>['nullable','date_format:Y-m-d','after_or_equal:anchor'],
            'rule'=>['required','array'], 'document_policy'=>['required','in:optional,per_execution,closure'],
            'active'=>['required','boolean'], 'reason'=>['required','string','max:1000'],
        ])->validate();
        $rule = $this->rule($v['rule']);
        // Exercise all calendar months to reject overlapping/clamped periods before saving.
        (new ActivityGenerator())->generate('validation', $v['anchor'], $v['anchor'],
            ActivityGenerator::date($v['anchor'])->modify('+1 year')->format('Y-m-d'), $rule);
        return $this->access->authorized($guard, 'sgi.plan', function ($actor) use ($v, $rule) {
            $old = empty($v['id']) ? null : $this->db->table('sgi_plans')->where('id',$v['id'])->first();
            $this->checkVersion($old, $v);
            $element=$this->db->table('sgi_elements')->where('id',$v['element_id'])->first();
            if (!$element || !$element->active || (int)$v['quantity'] > (int)$element->quantity) {
                throw new DomainException('Elemento activo y alcance disponible requeridos.');
            }
            $values=['element_id'=>(int)$v['element_id'],'intervention'=>$v['intervention'],'responsible'=>$v['responsible'],
                'quantity'=>(int)$v['quantity'],'anchor'=>$v['anchor'],'until'=>$v['until'] ?? null,
                'rule'=>json_encode($rule, JSON_THROW_ON_ERROR),'document_policy'=>$v['document_policy'],
                'active'=>(bool)$v['active'],'version'=>(int)$v['version']+1];
            if ($old && $this->db->table('sgi_activity_context')->where('plan_id',$old->id)->exists()) {
                foreach (['element_id','anchor','rule'] as $field) {
                    if ((string)$old->$field !== (string)$values[$field]) {
                        throw new DomainException('Un plan confirmado conserva elemento, anclaje y frecuencia. Cree otro plan o desactive el anterior.');
                    }
                }
            }
            if ($old) { $id=(int)$old->id; $this->db->table('sgi_plans')->where('id',$id)->update($values); }
            else $id=$this->db->table('sgi_plans')->insertGetId($values);
            $this->audit('plan.saved',(string)$id,$actor,$old,$values,$v['reason']);
            return $id;
        });
    }

    public function propose(Guard $guard, int $year): string
    {
        if ($year < 1900 || $year > 2199) throw new DomainException('Año fuera del rango técnico 1900–2199.');
        return $this->access->authorized($guard, 'sgi.plan', function ($actor) use ($year) {
            $rows=[];
            foreach ($this->db->table('sgi_plans')->where('active',1)->orderBy('id')->get() as $plan) {
                $element=$this->db->table('sgi_elements')->where('id',$plan->element_id)->where('active',1)->first();
                if (!$element || $plan->anchor > "$year-12-31" || ($plan->until && $plan->until < "$year-01-01")) continue;
                $windows=(new ActivityGenerator())->generate('sgi-plan:'.$plan->id,$plan->anchor,"$year-01-01","$year-12-31",
                    json_decode($plan->rule,true,512,JSON_THROW_ON_ERROR),$plan->until);
                $existing=[];
                foreach (array_chunk(array_column($windows,'key'),1000) as $keys) {
                    foreach ($this->db->table('sgi_activities')->whereIn('occurrence_key',$keys)->pluck('occurrence_key') as $key) $existing[$key]=true;
                }
                // Keep large exact-date rules once in plan audit, not once per occurrence.
                $snapshot=(array)$plan;
                $snapshot['rule_hash']=hash('sha256',$plan->rule);
                unset($snapshot['rule']);
                foreach ($windows as $window) {
                    if (isset($existing[$window['key']])) continue;
                    $rows[$window['key']]=['window'=>$window,'plan'=>$snapshot,'element'=>(array)$element,
                        'scheduled_start'=>$window['start'],'scheduled_end'=>$window['end'],'included'=>true];
                    if (count($rows)>10000) throw new DomainException('La propuesta excede 10000 actividades; reduzca el alcance.');
                }
            }
            $payload=json_encode($rows,JSON_THROW_ON_ERROR);
            if (strlen($payload)>8*1024*1024) throw new DomainException('La propuesta excede 8 MiB; reduzca el alcance. No se guardaron filas parciales.');
            $id=(string)Str::uuid();
            $this->db->table('sgi_proposals')->insert(['id'=>$id,'year'=>$year,'source_hash'=>$this->sourceHash(),
                'rows'=>$payload,'version'=>0,'status'=>'draft','actor_reference'=>$actor,'created_at'=>now()]);
            $this->audit('proposal.created',$id,$actor,null,['year'=>$year,'count'=>count($rows)],'Generación explícita de propuesta');
            return $id;
        });
    }

    public function proposal(Guard $guard, string $id): object
    {
        return $this->access->authorized($guard, 'sgi.plan', function () use ($id) {
            $p=$this->db->table('sgi_proposals')->where('id',$id)->first();
            if (!$p) throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Propuesta no encontrada.');
            $p->stale=$p->source_hash !== $this->sourceHash();
            $p->rows=json_decode($p->rows,true,512,JSON_THROW_ON_ERROR);
            return $p;
        });
    }

    public function adjust(Guard $guard, string $id, string $key, array $input): void
    {
        $v=Validator::make($input,['version'=>['required','integer','min:0'],
            'scheduled_start'=>['required','date_format:Y-m-d'],'scheduled_end'=>['required','date_format:Y-m-d','after_or_equal:scheduled_start'],
            'included'=>['required','boolean'],'reason'=>['required','string','max:1000']])->validate();
        $this->access->authorized($guard,'sgi.plan',function ($actor) use ($id,$key,$v) {
            $p=$this->draft($id,(int)$v['version']);
            $rows=json_decode($p->rows,true,512,JSON_THROW_ON_ERROR);
            if (!isset($rows[$key])) throw new DomainException('Ocurrencia no encontrada.');
            $before=$rows[$key];
            $rows[$key]=array_merge($before,['scheduled_start'=>$v['scheduled_start'],'scheduled_end'=>$v['scheduled_end'],'included'=>(bool)$v['included']]);
            $this->db->table('sgi_proposals')->where('id',$id)->update(['rows'=>json_encode($rows,JSON_THROW_ON_ERROR),'version'=>$p->version+1]);
            $this->audit('proposal.adjusted',$id,$actor,['key'=>$key,'row'=>$before],['key'=>$key,'row'=>$rows[$key]],$v['reason']);
        });
    }

    public function confirm(Guard $guard, string $id, int $version, string $reason): int
    {
        Validator::make(['reason'=>$reason],['reason'=>['required','string','max:1000']])->validate();
        return $this->access->authorized($guard,'sgi.plan',function ($actor) use ($id,$version,$reason) {
            $p=$this->draft($id,$version);
            $rows=json_decode($p->rows,true,512,JSON_THROW_ON_ERROR);
            $count=0; $store=new ActivityStore($this->db);
            foreach ($rows as $row) {
                if (!$row['included']) continue;
                if ($this->db->table('sgi_activities')->where('occurrence_key',$row['window']['key'])->exists()) {
                    throw new DomainException('Otra propuesta ya confirmó una ocurrencia. Genere una propuesta nueva.');
                }
                $activity=$store->create('sgi-plan:'.$row['plan']['id'],$row['window'],(int)$row['plan']['quantity']);
                $this->db->table('sgi_activity_context')->insert(['activity_id'=>$activity,'plan_id'=>$row['plan']['id'],
                    'proposal_id'=>$id,'snapshot'=>json_encode($row,JSON_THROW_ON_ERROR),
                    'scheduled_start'=>$row['scheduled_start'],'scheduled_end'=>$row['scheduled_end']]);
                $count++;
            }
            if (!$count) throw new DomainException('No hay actividades seleccionadas para confirmar.');
            $this->db->table('sgi_proposals')->where('id',$id)->update(['status'=>'confirmed','version'=>$p->version+1,'confirmed_at'=>now()]);
            $this->audit('proposal.confirmed',$id,$actor,null,['activities'=>$count,'version'=>$version],$reason);
            return $count;
        });
    }

    public function activities(Guard $guard, int $year, ?int $month, ?int $plan)
    {
        return $this->access->authorized($guard,'sgi.read',function () use ($year,$month,$plan) {
            $from=sprintf('%04d-%02d-01',$year,$month ?? 1);
            $until=$month ? ActivityGenerator::date($from)->modify('last day of this month')->format('Y-m-d') : "$year-12-31";
            $page=$this->db->table('sgi_activity_context as c')->join('sgi_activities as a','a.id','=','c.activity_id')
                ->where('c.scheduled_start','<=',$until)->where('c.scheduled_end','>=',$from)
                ->when($plan,fn ($q)=>$q->where('c.plan_id',$plan))->orderBy('c.scheduled_start')->orderBy('a.id')
                ->select('a.*','c.snapshot','c.scheduled_start','c.scheduled_end')->paginate(25)->withQueryString();
            $events=$this->db->table('sgi_quantity_events')->whereIn('activity_id',$page->pluck('id'))->orderBy('sequence')->get()->groupBy('activity_id');
            foreach ($page as $row) {
                $state=new ActivityQuantities((int)$row->original_quantity);
                foreach ($events[$row->id] ?? [] as $event) {
                    if ($event->type==='reverse') $state->reverse($event->target_id,$event->reason);
                    else $state->record($event->request_id,$event->type,(int)$event->quantity,$event->reason,json_decode($event->dependencies,true,512,JSON_THROW_ON_ERROR));
                }
                $row->totals=$state->totals(); $row->snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
            }
            return $page;
        });
    }

    private function draft(string $id, int $version): object
    {
        $p=$this->db->table('sgi_proposals')->where('id',$id)->lockForUpdate()->first();
        if (!$p || $p->status!=='draft' || (int)$p->version!==$version) throw new DomainException('Propuesta no disponible o versión desactualizada.');
        if ($p->source_hash!==$this->sourceHash()) throw new DomainException('Los elementos o planes cambiaron. Genere una nueva propuesta.');
        return $p;
    }

    private function checkVersion(?object $old, array $v): void
    {
        if ((!empty($v['id']) && !$old) || ($old && (int)$old->version!==(int)$v['version']) || (!$old && (int)$v['version']!==0)) {
            throw new DomainException('Registro no disponible o versión desactualizada.');
        }
    }

    private function sourceHash(): string
    {
        return hash('sha256',json_encode([$this->db->table('sgi_elements')->orderBy('id')->get()->all(),
            $this->db->table('sgi_plans')->orderBy('id')->get()->all()],JSON_THROW_ON_ERROR));
    }

    private function rule(array $rule): array
    {
        $mode=$rule['mode'] ?? 'interval';
        $rules=match ($mode) {
            'interval'=>['unit'=>['required','in:days,weeks,months,years'],'every'=>['required','integer','min:1','max:1200']],
            'dates'=>['dates'=>['required','array','min:1','max:10000'],'dates.*'=>['required','date_format:Y-m-d']],
            'calendar'=>['months'=>['required','array','min:1','max:12'],'months.*'=>['required','integer','min:1','max:12'],
                'slots'=>['required','array','min:1','max:31'],'slots.*'=>['required','array','size:2'],
                'slots.*.*'=>['required','integer','min:1','max:31']],
            default=>throw new DomainException('Frecuencia no válida.'),
        };
        $v=Validator::make($rule,$rules)->validate();
        if ($mode==='interval') return ['mode'=>$mode,'unit'=>$v['unit'],'every'=>(int)$v['every']];
        if ($mode==='dates') return ['mode'=>$mode,'dates'=>array_values($v['dates'])];
        return ['mode'=>$mode,'months'=>array_map('intval',array_values($v['months'])),
            'slots'=>array_map(fn ($slot)=>array_map('intval',array_values($slot)),$v['slots'])];
    }

    private function audit(string $action, string $subject, string $actor, mixed $before, mixed $after, string $reason): void
    {
        $this->db->table('sgi_planning_audit')->insert(['action'=>$action,'subject'=>$subject,'actor_reference'=>$actor,
            'before_state'=>$before===null ? null : json_encode($before,JSON_THROW_ON_ERROR),
            'after_state'=>json_encode($after,JSON_THROW_ON_ERROR),'reason'=>$reason,'created_at'=>now()]);
    }
}
