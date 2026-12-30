<?php

namespace App\Services\Sgi;

use App\Infrastructure\Sgi\ActivityStore;
use App\Infrastructure\Sgi\IndividualCycleStore;
use App\Security\Sgi\SgiAccess;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class PlanningService
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function planHasCommitments(Guard $guard, int $planId): bool
    {
        return $this->access->authorized($guard, 'sgi.read', fn () =>
            $this->db->table('sgi_activity_context')->where('plan_id', $planId)->exists()
            || $this->db->table('sgi_schedules')->where('plan_id', $planId)->exists());
    }

    public function catalog(Guard $guard): array
    {
        return $this->access->authorized($guard, 'sgi.read', function () {
            $data=[
            'elements' => $this->elementsQuery()->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('sgi_planning_audit as archived')
                    ->whereIn('archived.action',['inventory.individualized','element.removed'])
                    ->whereRaw('archived.subject = CAST(e.id AS CHAR)');
            })->orderBy('e.name')->orderBy('area_process')->orderBy('e.id')->get(),
            'spaces' => $this->db->table('sgi_spaces')->orderBy('name')->get(),
            'plans' => $this->db->table('sgi_plans')->orderBy('id')->get(),
            'proposals' => $this->db->table('sgi_proposals')->orderByDesc('created_at')->limit(20)->get(['id','year','status','version']),
            ];
            $data['scheduleRows']=[];
            foreach ($data['elements'] as $element) {
                $plans=$data['plans']->where('element_id',$element->id)->where('active',1);
                foreach ($plans->isEmpty() ? [null] : $plans as $plan) {
                    $data['scheduleRows'][]=['element'=>$element,'plan'=>$plan,
                        'frequency'=>$plan ? PlanningOptions::label(json_decode($plan->rule,true,512,JSON_THROW_ON_ERROR)) : 'Sin plan'];
                }
            }
            $data['interventions']=PlanningOptions::INTERVENTIONS;
            $data['frequencies']=PlanningOptions::FREQUENCIES;
            return $data;
        });
    }

    /** Read-only dates for the individual plans displayed in expanded schedule rows. */
    public function scheduleUnitDates(Guard $guard, array $plans): array
    {
        if ($plans===[]) return [];
        return $this->access->authorized($guard, 'sgi.read', function () use ($guard,$plans) {
            $today=now('America/Bogota')->format('Y-m-d');
            $until=\Carbon\CarbonImmutable::parse($today)->addYears(5)->format('Y-m-d');
            $latest=$this->db->table('sgi_executions as x')->join('sgi_schedules as s','s.id','=','x.schedule_id')
                ->whereIn('s.plan_id',array_keys($plans))->whereNull('x.reversed_at')->where('x.executed_on','<=',$today)
                ->groupBy('s.plan_id')->selectRaw('s.plan_id, MAX(x.executed_on) as last_execution')->pluck('last_execution','plan_id');
            $reconciliation=new CycleReconciliation($this->db,$this->access);
            $result=[];
            foreach ($plans as $id=>$plan) {
                $rule=json_decode($plan->rule,true,512,JSON_THROW_ON_ERROR);
                $reference=$plan->initial_reference_type ?? (($rule['reference_kind'] ?? null)==='last_maintenance' ? 'maintenance' : null);
                $last=$latest[$id] ?? null;
                if ($reference==='maintenance' && $plan->anchor && $plan->anchor<=$today && (!$last || $plan->anchor>$last)) $last=$plan->anchor;
                $result[$id]=['last'=>$last,'next'=>null,'end'=>null,'status'=>$plan->active ? 'unavailable' : 'inactive'];
                if (!$plan->active) continue;
                try {
                    $cycle=$reconciliation->inspect($guard,(int)$id,$until,$today)['cycle'];
                    if ($cycle['status']!=='ready') { $result[$id]['status']='review'; continue; }
                    $windows=array_merge($cycle['pending'],$cycle['proposed']);
                    usort($windows,static fn ($a,$b)=>[($a['adjusted_start'] ?? $a['start']),$a['key']] <=> [($b['adjusted_start'] ?? $b['start']),$b['key']]);
                    if ($windows!==[]) {
                        $result[$id]['next']=$windows[0]['adjusted_start'] ?? $windows[0]['start'];
                        $result[$id]['end']=$windows[0]['adjusted_end'] ?? $windows[0]['end'];
                        $result[$id]['status']='ready';
                    }
                } catch (\DomainException|\InvalidArgumentException|\OverflowException $e) {
                    report($e);
                    $result[$id]['status']='review';
                }
            }
            return $result;
        });
    }

    public function saveElement(Guard $guard, array $input): int
    {
        if (is_string($input['name'] ?? null)) $input['name']=preg_replace('/\s+/u',' ',trim($input['name']));
        if (empty($input['reason'])) $input['reason']=empty($input['id']) ? 'Creación de equipo/activo' : 'Edición de equipo/activo';
        $v = Validator::make($input, [
            'id'=>['nullable','integer','min:1'], 'version'=>['required','integer','min:0'],
            'name'=>['required','string','max:160'], 'code'=>['nullable','string','max:100'],
            'area_process'=>['nullable','string','max:160'], 'location'=>['nullable','string','max:200'],
            'space_id'=>['nullable','integer','min:1'],
            'mode'=>['required','in:individual,quantity,space'], 'quantity'=>['required','integer','min:1','max:1000000'],
            'active'=>['required','boolean'], 'reason'=>['required','string','max:1000'],
        ])->validate();
        return $this->access->authorized($guard, 'sgi.plan', function ($actor) use ($v) {
            $old = empty($v['id']) ? null : $this->db->table('sgi_elements')->where('id',$v['id'])->first();
            $this->checkVersion($old, $v);
            $spaceId=array_key_exists('space_id',$v) ? ($v['space_id'] ?? null) : ($old?->space_id ?? null);
            if ($old && (int)$spaceId!==(int)$old->space_id) throw new DomainException('Para cambiar de espacio, registra un traslado desde la ficha del activo.');
            $space=$spaceId ? $this->db->table('sgi_spaces')->where('id',$spaceId)->first() : null;
            if ($spaceId && (!$space || (!$space->active && !$old))) throw new DomainException('Selecciona un espacio activo.');
            if ($v['mode'] !== 'quantity' && (int) $v['quantity'] !== 1) throw new DomainException('Elementos individuales y espacios tienen cantidad 1.');
            if ($old && $this->db->table('sgi_plans')->where('element_id',$old->id)->where('quantity','>', $v['quantity'])->exists()) {
                throw new DomainException('La cantidad no puede ser menor que el alcance de sus planes.');
            }
            $values = ['space_id'=>$spaceId,'name'=>$v['name'],'code'=>array_key_exists('code',$v) ? $v['code'] : $old?->code,'mode'=>$v['mode'],'quantity'=>(int)$v['quantity'],
                'area_process'=>array_key_exists('area_process',$v) ? $v['area_process'] : $old?->area_process,
                'location'=>array_key_exists('location',$v) ? $v['location'] : $old?->location,
                'active'=>(bool)$v['active'],'version'=>(int)$v['version']+1];
            if ($space) {
                $values['area_process']=$old?->area_process ?? $space->name;
                $values['location']=$old?->location ?? $space->site;
            }
            if ($old) { $id=(int)$old->id; $this->db->table('sgi_elements')->where('id',$id)->update($values); }
            else $id=$this->db->table('sgi_elements')->insertGetId($values);
            $this->audit('element.saved', (string)$id, $actor, $old, $values, $v['reason']);
            return $id;
        });
    }

    public function saveScheduleRow(Guard $guard, array $input): int
    {
        $v=Validator::make($input,[
            'plan_id'=>['nullable','integer','min:1'], 'plan_version'=>['required','integer','min:0'],
            'plan_quantity'=>['nullable','integer','min:1','max:1000000'],
            'plan_active'=>['required','boolean'],
        ])->validate();
        return $this->access->authorized($guard,'sgi.plan',function () use ($guard,$input,$v) {
            $old=empty($v['plan_id']) ? null : $this->db->table('sgi_plans')->where('id',$v['plan_id'])->first();
            if ((!empty($v['plan_id']) && !$old) || ($old && (int)$old->element_id!==(int)($input['id'] ?? 0))) {
                throw new DomainException('El plan no pertenece al activo seleccionado.');
            }
            if (!$old && !empty($input['id']) && $this->db->table('sgi_plans')->where('element_id',$input['id'])->where('active',1)->exists()) {
                throw new DomainException('Seleccione Editar fila para actualizar un plan existente.');
            }
            $plan=array_merge($input,['id'=>$v['plan_id'] ?? null,'version'=>$v['plan_version'],
                'quantity'=>$v['plan_quantity'] ?? $input['quantity'] ?? null,'active'=>$v['plan_active']]);
            $existingElement=empty($input['id']) ? null : $this->db->table('sgi_elements')->where('id',$input['id'])->first();
            if (($existingElement->mode ?? null) === 'space') {
                $plan['intervention']=$old?->intervention ?? 'Mantenimiento de la ubicación';
            }
            if ($old && $existingElement && isset($input['quantity']) && (int)$input['quantity']<(int)$existingElement->quantity) {
                $this->savePlan($guard,array_merge($plan,['element_id'=>$existingElement->id]));
                return $this->saveElement($guard,$input);
            }
            $element=$this->saveElement($guard,$input);
            $plan['element_id']=$element;
            $this->savePlan($guard,$plan);
            return $element;
        });
    }

    public function savePlan(Guard $guard, array $input, bool $allowFutureReference = false): int
    {
        if (empty($input['reason'])) $input['reason']=empty($input['id']) ? 'Creación de plan' : 'Edición de plan';
        $v = Validator::make($input, [
            'id'=>['nullable','integer','min:1'], 'version'=>['required','integer','min:0'],
            'element_id'=>['required','integer','min:1'], 'intervention'=>['required','string','max:120'],
            'responsible'=>['nullable','string','max:160'], 'quantity'=>['required','integer','min:1','max:1000000'],
            'responsible_process'=>['nullable','string','max:160'], 'provider_personnel'=>['nullable','string','max:200'],
            'anchor'=>['required','date_format:Y-m-d'], 'until'=>['nullable','date_format:Y-m-d','after_or_equal:anchor'],
            'initial_reference_type'=>['nullable','in:purchase,maintenance'],
            'rule'=>['required','array'], 'document_policy'=>['required','in:optional,per_execution,closure'],
            'active'=>['required','boolean'], 'reason'=>['required','string','max:1000'],
        ])->validate();
        $rule = $this->rule($v['rule']);
        if (($v['rule']['start_is_first'] ?? false) === true) $rule['start_is_first'] = true;
        if (isset($v['rule']['reference_kind'])) {
            if (!in_array($v['rule']['reference_kind'], ['purchase','last_maintenance','first_due'], true)) throw new DomainException('Fecha de referencia inv?lida.');
            $rule['reference_kind']=$v['rule']['reference_kind'];
        }
        // Exercise all calendar months to reject overlapping/clamped periods before saving.
        (new ActivityGenerator())->generate('validation', $v['anchor'], $v['anchor'],
            ActivityGenerator::date($v['anchor'])->modify('+1 year')->format('Y-m-d'), $rule);
        return $this->access->authorized($guard, 'sgi.plan', function ($actor) use ($v, $rule, $allowFutureReference) {
            $hasReferenceColumn=$this->db->getSchemaBuilder()->hasColumn('sgi_plans','initial_reference_type');
            $old = empty($v['id']) ? null : $this->db->table('sgi_plans')->where('id',$v['id'])->first();
            if ($old && $this->db->table('sgi_planning_audit')->where('action','plan.retired')->where('subject',(string)$old->id)->exists()) {
                throw new DomainException('El plan retirado se conserva como historial. Crea un nuevo plan si lo necesitas.');
            }
            $oldRule=$old ? json_decode($old->rule,true) : [];
            if ($oldRule['start_is_first'] ?? false) $rule['start_is_first']=true;
            if (isset($oldRule['reference_kind'])) $rule['reference_kind']=$oldRule['reference_kind'];
            $referenceType=$v['initial_reference_type'] ?? ($old->initial_reference_type ?? null);
            if (!$hasReferenceColumn && $referenceType!==null && !isset($oldRule['reference_kind'])) {
                $rule['reference_kind']=$referenceType==='maintenance' ? 'last_maintenance' : 'purchase';
            }
            $this->checkVersion($old, $v);
            if (!in_array($v['intervention'],PlanningOptions::INTERVENTIONS,true) && (!$old || $old->intervention!==$v['intervention'])) {
                throw new DomainException('Seleccione Inspección, M Preventivo o M Correctivo.');
            }
            $element=$this->db->table('sgi_elements')->where('id',$v['element_id'])->first();
            if (!$element || !$element->active || (int)$v['quantity'] > (int)$element->quantity) {
                throw new DomainException('Elemento activo y alcance disponible requeridos.');
            }
            $values=['element_id'=>(int)$v['element_id'],'intervention'=>$v['intervention'],
                'responsible'=>array_key_exists('responsible',$v) ? ($v['responsible'] ?? '') : ($old?->responsible ?? ''),
                'responsible_process'=>array_key_exists('responsible_process',$v) ? $v['responsible_process'] : $old?->responsible_process,
                'provider_personnel'=>array_key_exists('provider_personnel',$v) ? $v['provider_personnel'] : $old?->provider_personnel,
                'quantity'=>(int)$v['quantity'],'anchor'=>$v['anchor'],'until'=>$v['until'] ?? null,
                'rule'=>json_encode($rule, JSON_THROW_ON_ERROR),'document_policy'=>$v['document_policy'],
                'active'=>(bool)$v['active'],'version'=>(int)$v['version']+1];
            if ($hasReferenceColumn) $values['initial_reference_type']=$referenceType;
            if (!$allowFutureReference && $referenceType!==null && $values['anchor']>now('America/Bogota')->format('Y-m-d')) {
                throw new DomainException('La fecha de referencia no puede estar en el futuro.');
            }
            if ($old && ($this->db->table('sgi_activity_context')->where('plan_id',$old->id)->exists()
                || $this->db->table('sgi_schedules')->where('plan_id',$old->id)->exists())) {
                foreach (array_merge(['element_id','anchor','rule'], $hasReferenceColumn ? ['initial_reference_type'] : []) as $field) {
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

    public function retirePlan(Guard $guard, int $elementId, int $planId, array $input): void
    {
        $v=Validator::make($input,['version'=>['required','integer','min:1'],'reason'=>['required','string','max:1000'],'confirm'=>['required','accepted']])->validate();
        $reason=trim($v['reason']);
        if ($reason==='') throw new DomainException('Indica el motivo del retiro.');
        $this->access->authorized($guard,'sgi.plan',function ($actor) use ($guard,$elementId,$planId,$v,$reason) {
            $this->access->actor($guard,'sgi.cancel');
            $plan=$this->db->table('sgi_plans')->where('id',$planId)->where('element_id',$elementId)->lockForUpdate()->first();
            abort_unless($plan,404);
            if ((int)$plan->version!==(int)$v['version']) throw new DomainException('El plan cambió. Actualiza la página antes de continuar.');
            if ($this->db->table('sgi_planning_audit')->where('action','plan.retired')->where('subject',(string)$planId)->exists()) throw new DomainException('El plan ya fue retirado.');
            $store=new ActivityStore($this->db);
            $schedules=$this->db->table('sgi_schedules')->where('plan_id',$planId)->orderBy('id')->lockForUpdate()->get();
            $cancelledSchedules=0;
            foreach ($schedules as $schedule) {
                $active=$this->db->table('sgi_executions')->where('schedule_id',$schedule->id)->whereNull('reversed_at')->exists();
                if ($active) continue;
                $activity=$this->db->table('sgi_activities')->where('occurrence_key',$schedule->occurrence_key)->lockForUpdate()->first();
                if (!$activity) {
                    $store->create('sgi-plan:'.$planId,['key'=>$schedule->occurrence_key,'start'=>$schedule->expected_start,
                        'end'=>$schedule->expected_end,'precision'=>$schedule->precision],(int)$schedule->quantity);
                } elseif ($activity->plan_reference!=='sgi-plan:'.$planId) {
                    throw new DomainException('Una programación requiere conciliación antes de retirar el plan.');
                }
                $this->audit('schedule.cancelled',(string)$schedule->id,$actor,(array)$schedule,['plan_id'=>$planId,'element_id'=>$elementId],$reason);
                $cancelledSchedules++;
            }
            $activities=$this->db->table('sgi_activities')->where('plan_reference','sgi-plan:'.$planId)->orderBy('id')->lockForUpdate()->get();
            foreach ($activities as $activity) {
                $state=new ActivityQuantities((int)$activity->original_quantity);
                foreach ($this->db->table('sgi_quantity_events')->where('activity_id',$activity->id)->orderBy('sequence')->get() as $event) {
                    if ($event->type==='reverse') $state->reverse($event->target_id,$event->reason);
                    else $state->record($event->request_id,$event->type,(int)$event->quantity,$event->reason,json_decode($event->dependencies,true,512,JSON_THROW_ON_ERROR));
                }
                $pending=$state->totals()['pending'];
                if ($pending>0) $store->append((int)$activity->id,(int)$activity->version,'retire-plan:'.$planId.':'.$activity->id,'cancel',$pending,$reason,$actor);
            }
            $this->db->table('sgi_plans')->where('id',$planId)->update(['active'=>0,'version'=>(int)$plan->version+1]);
            $this->audit('plan.retired',(string)$planId,$actor,(array)$plan,['element_id'=>$elementId,'active'=>false,'cancelled_schedules'=>$cancelledSchedules],$reason);
        });
    }

    public function propose(Guard $guard, int $year): string
    {
        if ($year < 1900 || $year > 2199) throw new DomainException('Año fuera del rango técnico 1900–2199.');
        return $this->access->authorized($guard, 'sgi.plan', function ($actor) use ($guard, $year) {
            $rows=[];
            foreach ($this->db->table('sgi_plans')->where('active',1)->orderBy('id')->get() as $plan) {
                $element=$this->elementsQuery()->where('e.id',$plan->element_id)->where('e.active',1)->first();
                if (!$element || $plan->anchor > "$year-12-31" || ($plan->until && $plan->until < "$year-01-01")) continue;
                if ($element->mode==='individual' && (int)$element->quantity===1 && (int)$plan->quantity===1) {
                    $today=now('America/Bogota')->format('Y-m-d');
                    $cycle=(new CycleReconciliation($this->db,$this->access))->inspect($guard,(int)$plan->id,"$year-12-31",$today);
                    if ($cycle['cycle']['status']!=='ready') {
                        throw new DomainException('El plan '.$plan->id.' requiere revisión de su ciclo antes de generar propuestas.');
                    }
                    $windows=array_values(array_filter($cycle['cycle']['proposed'],fn ($window) => $window['start'] >= "$year-01-01"));
                } else {
                    $windows=(new ActivityGenerator())->generate('sgi-plan:'.$plan->id,$plan->anchor,"$year-01-01","$year-12-31",
                        json_decode($plan->rule,true,512,JSON_THROW_ON_ERROR),$plan->until,afterAnchor:true);
                }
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

    /** Project active dated plans and reconcile persisted occurrences without writing. */
    public function upcoming(Guard $guard, string $today, string $search = ''): array
    {
        $until=\Carbon\CarbonImmutable::parse($today,'America/Bogota')->addMonthsNoOverflow(3)->format('Y-m-d');
        return $this->access->authorized($guard,'sgi.read',function () use ($guard,$today,$until,$search) {
            $rows=$this->db->table('sgi_activity_context as c')
                ->join('sgi_activities as a','a.id','=','c.activity_id')
                ->join('sgi_plans as p','p.id','=','c.plan_id')
                ->join('sgi_elements as e','e.id','=','p.element_id')
                ->where('p.active',1)->where('e.active',1)
                ->where('c.scheduled_start','<=',$until)
                ->orderBy('c.scheduled_start')->orderBy('a.id')
                ->select('a.*','c.snapshot','c.scheduled_start','c.scheduled_end','p.version as current_plan_version','p.quantity as plan_quantity','e.mode as element_mode','e.quantity as element_quantity')->get();
            $events=$this->db->table('sgi_quantity_events')->whereIn('activity_id',$rows->pluck('id'))
                ->orderBy('sequence')->get()->groupBy('activity_id');
            $result=[];$needle=mb_strtolower(trim($search),'UTF-8');
            // Include every persisted key, even outside the horizon or fully executed:
            // adjusted dates and historical events must never be replaced by projections.
            $known=array_fill_keys($this->db->table('sgi_activities')->pluck('occurrence_key')->all(),true);
            $scheduled=array_fill_keys($this->db->table('sgi_schedules')->pluck('occurrence_key')->all(),true);
            foreach ($rows as $row) {
                if ($row->element_mode==='individual' && (int)$row->element_quantity===1 && (int)$row->plan_quantity===1) continue;
                if (isset($scheduled[$row->occurrence_key])) continue;
                $snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
                if (!in_array($snapshot['plan']['intervention'],['Inspección','M Preventivo','Mantenimiento preventivo','Mantenimiento de la ubicación'],true)) continue;
                $element=$snapshot['element'];
                if ($needle!=='' && !str_contains(mb_strtolower(implode(' ',[$element['name'],$element['code'] ?? '',$element['area_process'] ?? '',$element['location'] ?? '']),'UTF-8'),$needle)) continue;
                $state=new ActivityQuantities((int)$row->original_quantity);
                foreach ($events[$row->id] ?? [] as $event) {
                    if ($event->type==='reverse') $state->reverse($event->target_id,$event->reason);
                    else $state->record($event->request_id,$event->type,(int)$event->quantity,$event->reason,json_decode($event->dependencies,true,512,JSON_THROW_ON_ERROR));
                }
                $row->totals=$state->totals();
                if ($row->totals['pending']===0) continue;
                $row->snapshot=$snapshot;$row->overdue=$row->scheduled_end<$today;
                $result[]=$row;
            }
            $elements=$this->elementsQuery()->where('e.active',1)->get()->keyBy('id');
            foreach ($this->db->table('sgi_plans')->where('active',1)->orderBy('id')->get() as $plan) {
                $element=$elements[$plan->element_id] ?? null;
                if (!$element || !$plan->anchor || $plan->anchor>$until ||
                    !in_array($plan->intervention,['Inspección','M Preventivo','Mantenimiento preventivo','Mantenimiento de la ubicación'],true)) continue;
                if ($needle!=='' && !str_contains(mb_strtolower(implode(' ',[$element->name,$element->code ?? '',$element->area_process ?? '',$element->location ?? '']),'UTF-8'),$needle)) continue;
                if ($element->mode==='individual' && (int)$element->quantity===1 && (int)$plan->quantity===1) {
                    $inspection=(new CycleReconciliation($this->db,$this->access))->inspect($guard,(int)$plan->id,$until,$today);
                    if ($inspection['cycle']['status']!=='ready') continue;
                    $windows=array_merge($inspection['cycle']['pending'],$inspection['cycle']['proposed']);
                    foreach ($windows as $window) {
                        if (isset($scheduled[$window['key']]) || $window['start']>$until) continue;
                        $existing=$rows->firstWhere('occurrence_key',$window['key']);
                        if ($existing) {
                            $existing->snapshot=json_decode($existing->snapshot,true,512,JSON_THROW_ON_ERROR);
                            $existing->totals=(new ActivityQuantities(1))->totals();
                            $existing->overdue=$existing->scheduled_end<$today;
                            $existing->cycle_window=$window;
                            $result[]=$existing;
                        } elseif (!isset($known[$window['key']])) {
                            $result[]=(object)['id'=>null,'occurrence_key'=>$window['key'],
                                'scheduled_start'=>$window['start'],'scheduled_end'=>$window['end'],
                                'snapshot'=>['element'=>(array)$element,'plan'=>(array)$plan],
                                'totals'=>(new ActivityQuantities(1))->totals(),'overdue'=>$window['end']<$today,'cycle_window'=>$window];
                        }
                    }
                    continue;
                }
                $windows=(new ActivityGenerator())->generate('sgi-plan:'.$plan->id,$plan->anchor,$plan->anchor,$until,
                    json_decode($plan->rule,true,512,JSON_THROW_ON_ERROR),$plan->until,afterAnchor:true);
                foreach ($windows as $window) {
                    if (isset($known[$window['key']]) || isset($scheduled[$window['key']])) continue;
                    $result[]=(object)['id'=>null,'occurrence_key'=>$window['key'],
                        'scheduled_start'=>$window['start'],'scheduled_end'=>$window['end'],
                        'snapshot'=>['element'=>(array)$element,'plan'=>(array)$plan],
                        'totals'=>(new ActivityQuantities((int)$plan->quantity))->totals(),
                        'overdue'=>$window['end']<$today];
                }
            }
            usort($result,static fn($a,$b)=>[$a->scheduled_start,$a->occurrence_key]<=>[$b->scheduled_start,$b->occurrence_key]);
            return $result;
        });
    }

    public function program(Guard $guard, string $key, int $version, string $date): int
    {
        Validator::make(['date'=>$date],['date'=>['required','date_format:Y-m-d']])->validate();
        if (!app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->esDiaHabil($date)) {
            throw new DomainException('La fecha programada debe ser un día hábil.');
        }
        return $this->access->authorized($guard,'sgi.plan',function ($actor) use ($guard,$key,$version,$date) {
            if ($this->db->table('sgi_schedules')->where('occurrence_key',$key)->exists()) throw new DomainException('La actividad ya está programada.');
            $rows=$this->upcoming($guard,now('America/Bogota')->format('Y-m-d'));
            $row=collect($rows)->firstWhere('occurrence_key',$key);
            if (!$row) throw new DomainException('La actividad ya no está disponible. Actualice el listado.');
            $plan=$this->db->table('sgi_plans')->where('id',$row->snapshot['plan']['id'])->first();
            if (!$plan || (int)$plan->version!==$version) throw new DomainException('El plan cambió. Actualice el listado.');
            if (isset($row->cycle_window)) $row->snapshot['cycle_window']=$row->cycle_window;
            $values=['occurrence_key'=>$key,'plan_id'=>$plan->id,'plan_version'=>$version,
                'expected_start'=>$row->scheduled_start,'expected_end'=>$row->scheduled_end,
                'scheduled_on'=>$date,'quantity'=>$row->totals['pending'],
                'snapshot'=>json_encode($row->snapshot,JSON_THROW_ON_ERROR),'actor_reference'=>$actor,'created_at'=>now()];
            $values['precision']=$row->cycle_window['precision'] ?? ($row->scheduled_start===$row->scheduled_end ? 'date' : 'period');
            $id=$this->db->table('sgi_schedules')->insertGetId($values);
            if (isset($row->cycle_window)) {
                $origin=$row->cycle_window['origin_execution_id'] ?? null;
                if ($origin!==null && !preg_match('/^execution:([1-9][0-9]*)$/D',$origin,$matches)) throw new DomainException('Procedencia de ciclo inválida.');
                (new IndividualCycleStore($this->db))->setOrigin((int)$id,$origin===null ? null : (int)$matches[1]);
            }
            $this->audit('activity.scheduled',(string)$id,$actor,null,$values,'Programación de actividad');
            return $id;
        });
    }

    public function programmed(Guard $guard, string $search): array
    {
        return $this->access->authorized($guard,'sgi.read',function () use ($search) {
            $rows=$this->db->table('sgi_schedules as s')
                ->leftJoin('sgi_cycle_origins as o','o.schedule_id','=','s.id')
                ->leftJoin('sgi_executions as origin','origin.id','=','o.origin_execution_id')
                ->whereNotIn('s.id',$this->db->table('sgi_executions')->whereNull('reversed_at')->select('schedule_id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sgi_planning_audit as ca')->where('ca.action','schedule.cancelled')->whereRaw('ca.subject = CAST(s.id AS CHAR)'))
                ->orderBy('s.scheduled_on')->orderBy('s.id')
                ->select('s.*','origin.reversed_at as origin_reversed_at')->get();
            $result=[];$needle=mb_strtolower(trim($search),'UTF-8');
            foreach ($rows as $row) {
                $row->snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
                if ($needle!=='' && !str_contains(mb_strtolower(implode(' ',array_intersect_key($row->snapshot['element'],array_flip(['name','code','area_process','location']))),'UTF-8'),$needle)) continue;
                $result[]=$row;
            }
            return $result;
        });
    }

    /** Read-only list of individual plans whose history needs review. */
    public function cyclesRequiringReview(Guard $guard, string $today): array
    {
        ActivityGenerator::date($today);
        $until=\Carbon\CarbonImmutable::parse($today,'America/Bogota')->addMonthsNoOverflow(3)->format('Y-m-d');
        return $this->access->authorized($guard,'sgi.read',function () use ($guard,$today,$until) {
            $plans=$this->db->table('sgi_plans as p')->join('sgi_elements as e','e.id','=','p.element_id')
                ->where('p.active',1)->where('e.active',1)->where('e.mode','individual')
                ->where('e.quantity',1)->where('p.quantity',1)
                ->orderBy('e.name')->orderBy('p.id')->get(['p.id','p.intervention','e.name','e.code']);
            $result=[];
            foreach ($plans as $plan) {
                $inspection=(new CycleReconciliation($this->db,$this->access))->inspect($guard,(int)$plan->id,$until,$today);
                if ($inspection['cycle']['status']==='ready') continue;
                $result[]=['plan_id'=>(int)$plan->id,'name'=>$plan->name,'code'=>$plan->code,
                    'intervention'=>$plan->intervention,'status'=>$inspection['cycle']['status'],
                    'issues'=>$inspection['issues'],'conflicts'=>$inspection['cycle']['conflicts'],
                    'missing_fields'=>$inspection['cycle']['missing_fields']];
            }
            return $result;
        });
    }

    public function executeSchedule(Guard $guard, array $input, ?\Illuminate\Http\UploadedFile $pdf = null): int
    {
        $v=Validator::make($input,[
            'schedule_id'=>['required','integer','min:1'],
            'fecha_ejecucion'=>['required','date_format:Y-m-d','before_or_equal:'.now('America/Bogota')->format('Y-m-d')],
            'performed_by'=>['required','string','max:160'], 'observaciones'=>['nullable','string','max:16000'],
        ])->validate();
        Validator::make(['constancia_pdf'=>$pdf],['constancia_pdf'=>['nullable','file','mimetypes:application/pdf','max:5120']])->validate();
        if ($pdf && file_get_contents($pdf->getRealPath(),false,null,0,5)!=='%PDF-') {
            throw \Illuminate\Validation\ValidationException::withMessages(['constancia_pdf'=>'La constancia debe ser un archivo PDF válido.']);
        }
        $path=null;
        try {
            return $this->access->authorized($guard,'sgi.execute',function ($actor) use ($v,$pdf,&$path) {
                // A retried database transaction must not leave its previous new file behind.
                if ($path!==null) {
                    if (!\App\Support\EvidenceCleanup::remove('local',$path)) throw new \RuntimeException('No fue posible limpiar la evidencia de un intento anterior.');
                    $path=null;
                }
                $schedule=$this->db->table('sgi_schedules')->where('id',$v['schedule_id'])->lockForUpdate()->first();
                if (!$schedule || $this->db->table('sgi_executions')->where('schedule_id',$schedule->id)->whereNull('reversed_at')->exists()) throw new DomainException('La actividad no está disponible o ya fue ejecutada.');
                if ($this->db->table('sgi_planning_audit')->where('action','schedule.cancelled')->where('subject',(string)$schedule->id)->exists()
                    || $this->db->table('sgi_planning_audit')->where('action','plan.retired')->where('subject',(string)$schedule->plan_id)->exists()) throw new DomainException('La programación fue cancelada al retirar el plan.');
                $snapshot=json_decode($schedule->snapshot,true,512,JSON_THROW_ON_ERROR);
                $store=new ActivityStore($this->db);
                if (isset($snapshot['cycle_window'])) {
                    $window=$snapshot['cycle_window'];
                    if (($window['key'] ?? null)!==$schedule->occurrence_key || ($window['plan_id'] ?? null)!=='sgi-plan:'.$schedule->plan_id) {
                        throw new DomainException('La ventana de ciclo no coincide con la programación.');
                    }
                    if ($pdf) {
                        $candidate='sgi/constancias/'.Str::uuid().'.pdf';
                        if (\Illuminate\Support\Facades\Storage::disk('local')->exists($candidate)) throw new \RuntimeException('La ruta de evidencia ya existe.');
                        $path=$candidate;
                        if (!\Illuminate\Support\Facades\Storage::disk('local')->putFileAs(dirname($path),$pdf,basename($path))) throw new \RuntimeException('No fue posible guardar el PDF.');
                    }
                    return (new IndividualCycleStore($this->db))->execute((int)$schedule->id,$v['fecha_ejecucion'],$v['performed_by'],
                        $v['observaciones'] ?? null,$path,$actor,function ($executionId) use ($store,$window,$schedule,$actor,$v,$path) {
                            $activity=$this->db->table('sgi_activities')->where('occurrence_key',$schedule->occurrence_key)->lockForUpdate()->first();
                            if ($activity && ($activity->plan_reference!=='sgi-plan:'.$schedule->plan_id || (int)$activity->original_quantity!==1
                                || $activity->starts_on!==$window['start'] || $activity->ends_on!==$window['end'] || $activity->precision!==$window['precision'])) {
                                throw new DomainException('La actividad guardada no coincide con el ciclo.');
                            }
                            $activityId=$activity ? (int)$activity->id : $store->create('sgi-plan:'.$schedule->plan_id,$window,1);
                            $store->append($activityId,$activity ? (int)$activity->version : 0,'execution:'.$executionId,'execute',1,'Cumplimiento de actividad programada',$actor);
                            $this->audit('activity.executed',(string)$executionId,$actor,null,['schedule_id'=>$schedule->id,'executed_on'=>$v['fecha_ejecucion'],
                                'performed_by'=>trim($v['performed_by']),'observations'=>$v['observaciones'] ?? null,'evidence_path'=>$path,'quantity'=>1,'actor_reference'=>$actor],
                                'Cumplimiento de actividad programada');
                        });
                }
                $activity=$this->db->table('sgi_activities')->where('occurrence_key',$schedule->occurrence_key)->first();
                if (!$activity) {
                    $plan=$snapshot['plan'];
                    $windows=(new ActivityGenerator())->generate('sgi-plan:'.$plan['id'],$plan['anchor'],$plan['anchor'],$schedule->expected_end,
                        json_decode($plan['rule'],true,512,JSON_THROW_ON_ERROR),$plan['until'] ?? null,afterAnchor:true);
                    $window=collect($windows)->firstWhere('key',$schedule->occurrence_key);
                    if (!$window) throw new DomainException('La ocurrencia original no coincide con su programación.');
                    $activityId=$store->create('sgi-plan:'.$plan['id'],$window,(int)$schedule->quantity);
                    $version=0;
                } else { $activityId=(int)$activity->id;$version=(int)$activity->version; }
                $store->append($activityId,$version,'schedule-execute:'.$schedule->id,'execute',(int)$schedule->quantity,'Cumplimiento de actividad programada',$actor);
                if ($pdf) {
                    $candidate='sgi/constancias/'.Str::uuid().'.pdf';
                    if (\Illuminate\Support\Facades\Storage::disk('local')->exists($candidate)) throw new \RuntimeException('La ruta de evidencia ya existe.');
                    $path=$candidate;
                    if (!\Illuminate\Support\Facades\Storage::disk('local')->putFileAs(dirname($path),$pdf,basename($path))) throw new \RuntimeException('No fue posible guardar el PDF.');
                }
                $values=['schedule_id'=>$schedule->id,'executed_on'=>$v['fecha_ejecucion'],'performed_by'=>trim($v['performed_by']),
                    'observations'=>$v['observaciones'] ?? null,'evidence_path'=>$path,'quantity'=>$schedule->quantity,'actor_reference'=>$actor,'created_at'=>now()];
                $id=$this->db->table('sgi_executions')->insertGetId($values);
                $this->audit('activity.executed',(string)$id,$actor,null,$values,'Cumplimiento de actividad programada');
                return $id;
            });
        } catch (\Throwable $error) {
            if ($path!==null) \App\Support\EvidenceCleanup::remove('local',$path);
            throw $error;
        }
    }

    public function reverseExecution(Guard $guard, int $id, string $reason): void
    {
        Validator::make(['reason'=>$reason],['reason'=>['required','string','max:1000']])->validate();
        $this->access->authorized($guard,'sgi.reverse',function ($actor) use ($id,$reason) {
            $execution=$this->db->table('sgi_executions as x')->join('sgi_schedules as s','s.id','=','x.schedule_id')
                ->join('sgi_plans as p','p.id','=','s.plan_id')->join('sgi_elements as e','e.id','=','p.element_id')
                ->where('x.id',$id)->select('x.*','s.snapshot','s.occurrence_key','s.plan_id','e.mode','e.quantity as element_quantity','p.quantity as plan_quantity')->first();
            if (!$execution || $execution->mode!=='individual' || (int)$execution->element_quantity!==1 || (int)$execution->plan_quantity!==1
                || !isset(json_decode($execution->snapshot,true,512,JSON_THROW_ON_ERROR)['cycle_window'])) {
                throw new DomainException('La ejecución requiere conciliación antes de revertirse.');
            }
            (new IndividualCycleStore($this->db))->reverse($id,now('America/Bogota')->format('Y-m-d'),$reason,$actor,
                function ($locked) use ($execution,$reason,$actor,$id) {
                    $unknown=$this->db->table('sgi_schedules as s')->where('s.plan_id',$execution->plan_id)
                        ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('sgi_cycle_origins as o')->whereColumn('o.schedule_id','s.id'))
                        ->lockForUpdate()->first();
                    if ($unknown) throw new DomainException('El plan contiene programaciones cuya procedencia requiere conciliación.');
                    $activity=$this->db->table('sgi_activities')->where('occurrence_key',$execution->occurrence_key)->lockForUpdate()->first();
                    if (!$activity || $activity->plan_reference!=='sgi-plan:'.$execution->plan_id || (int)$activity->original_quantity!==1) throw new DomainException('No se encontró la actividad individual.');
                    $target=$this->db->table('sgi_quantity_events')->where('activity_id',$activity->id)->where('request_id','execution:'.$id)->where('type','execute')->first();
                    if (!$target) throw new DomainException('La ejecución requiere conciliación antes de revertirse.');
                    (new ActivityStore($this->db))->append((int)$activity->id,(int)$activity->version,'reverse-execution:'.$id,'reverse',null,$reason,$actor,[],$target->request_id);
                    $this->audit('activity.reversed',(string)$id,$actor,null,['execution_id'=>$id],$reason);
                    if ($this->db->table('sgi_planning_audit')->where('action','plan.retired')->where('subject',(string)$execution->plan_id)->exists()) {
                        (new ActivityStore($this->db))->append((int)$activity->id,(int)$activity->version+1,'retire-reversal:'.$id,'cancel',1,'Plan retirado; cancelación tras reversión',$actor);
                        if (!$this->db->table('sgi_planning_audit')->where('action','schedule.cancelled')->where('subject',(string)$locked->schedule_id)->exists()) {
                            $this->audit('schedule.cancelled',(string)$locked->schedule_id,$actor,null,['plan_id'=>(int)$execution->plan_id], 'Plan retirado; cancelación tras reversión');
                        }
                    }
                });
        });
    }

    public function executed(Guard $guard, string $search): array
    {
        return $this->access->authorized($guard,'sgi.read',function () use ($search) {
            $rows=$this->db->table('sgi_executions as x')->join('sgi_schedules as s','s.id','=','x.schedule_id')
                ->leftJoin('sgi_execution_reversals as r','r.execution_id','=','x.id')
                ->orderByDesc('x.executed_on')->orderByDesc('x.id')->select('x.*','s.snapshot','s.scheduled_on','r.reason as reversal_reason','r.actor_reference as reversal_actor','r.reversed_on')->get();
            $result=[];$needle=mb_strtolower(trim($search),'UTF-8');
            foreach ($rows as $row) {
                $row->snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
                if ($needle!=='' && !str_contains(mb_strtolower(implode(' ',array_intersect_key($row->snapshot['element'],array_flip(['name','code','area_process','location']))),'UTF-8'),$needle)) continue;
                $result[]=$row;
            }
            return $result;
        });
    }

    public function executionEvidence(Guard $guard, int $id): array
    {
        return $this->access->authorized($guard,'sgi.read',function () use ($id) {
            $row=$this->db->table('sgi_executions as x')->join('sgi_schedules as s','s.id','=','x.schedule_id')
                ->where('x.id',$id)->first(['x.evidence_path','x.executed_on','s.snapshot']);
            $path=$row->evidence_path ?? null;
            if (!$path || !preg_match('#^sgi/constancias/[a-f0-9-]+\.pdf$#D',$path)) abort(404);
            $snapshot=json_decode($row->snapshot,true);
            if (!is_array($snapshot)) $snapshot=[];
            return ['path'=>$path,'name'=>\App\Support\EvidenceName::sgi($snapshot['plan']['intervention'] ?? null,
                $snapshot['element']['name'] ?? null,$snapshot['element']['code'] ?? null,$row->executed_on,$path)];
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

    private function elementsQuery(): \Illuminate\Database\Query\Builder
    {
        return $this->db->table('sgi_elements as e')->leftJoin('sgi_spaces as s','s.id','=','e.space_id')
            ->select('e.*')->selectRaw('COALESCE(s.name,e.area_process) AS area_process, COALESCE(s.site,e.location) AS location');
    }

    private function sourceHash(): string
    {
        return hash('sha256',json_encode([$this->db->table('sgi_elements')->orderBy('id')->get()->all(),
            $this->db->table('sgi_plans')->orderBy('id')->get()->all(),
            $this->db->table('sgi_spaces')->orderBy('id')->get()->all()],JSON_THROW_ON_ERROR));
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
