<?php

namespace App\Services\Sgi;

use App\Security\Sgi\SgiAccess;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SpaceService
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access, private readonly PlanningService $planning) {}

    public function catalog(Guard $guard, string $search = '', int $createdSpaceId = 0): array
    {
        $data=$this->planning->catalog($guard);
        $needle=mb_strtolower(trim($search),'UTF-8');
        $data['spaceRows']=$data['spaces']->filter(fn ($s)=>(int)$s->id===$createdSpaceId || $needle==='' || str_contains(mb_strtolower($s->name.' '.$s->site,'UTF-8'),$needle))
            ->map(fn ($s)=>['space'=>$s,'elements'=>$data['elements']->where('space_id',$s->id)->count()]);
        $data['unlocated']=$data['elements']->whereNull('space_id')->count();
        return $data;
    }

    public function detail(Guard $guard, int $id, string $search = ''): array
    {
        $data=$this->planning->catalog($guard);
        $space=$id ? $data['spaces']->firstWhere('id',$id) : (object)['id'=>0,'name'=>'Sin espacio asignado','site'=>'','active'=>true];
        abort_unless($space,404);
        $needle=mb_strtolower(trim($search),'UTF-8');
        $data['spaceElements']=$data['elements']->filter(function ($e) use ($id,$needle) {
            return (int)$e->space_id===$id && ($needle==='' || str_contains(mb_strtolower($e->name.' '.$e->code.' '.$e->area_process.' '.$e->location.' SGI-'.str_pad((string)$e->id,6,'0',STR_PAD_LEFT),'UTF-8'),$needle));
        });
        return $data+['space'=>$space];
    }

    public function save(Guard $guard, array $input): int
    {
        $v=Validator::make($input,['name'=>['required','string','max:160'],'site'=>['nullable','string','max:200'],'request_id'=>['required','uuid']])->validate();
        $v['name']=trim($v['name']);$v['site']=trim($v['site'] ?? '');
        if ($v['name']==='') throw new DomainException('Escribe el nombre del espacio.');
        return $this->mutate($guard,'space.created',$v,function ($actor) use ($v) {
            return $this->create($v['name'],$v['site'],$actor);
        });
    }

    private function create(string $name, string $site, string $actor): int
    {
        $key=fn ($s)=>mb_strtolower(preg_replace('/\s+/u',' ',trim($s)),'UTF-8');
        if ($this->db->table('sgi_spaces')->where('name_key',$key($name))->where('site_key',$key($site))->exists()) {
            throw new DomainException('Ya existe este espacio en la sede indicada.');
        }
        $values=['name'=>$name,'site'=>$site,'name_key'=>$key($name),'site_key'=>$key($site),'active'=>1,'version'=>1];
        $id=$this->db->table('sgi_spaces')->insertGetId($values);
        $this->audit('space.created',(string)$id,$actor,null,$values,'Registro de espacio');
        return $id;
    }

    public function removeAsset(Guard $guard, int $id, array $input): void
    {
        $v=Validator::make($input,['version'=>['required','integer','min:1'], 'confirm'=>['required','accepted']])->validate();
        $this->access->authorized($guard,'sgi.plan',function ($actor) use ($guard,$id,$v) {
            $identity=$this->db->table('usuarios_sistema')->where('id',$guard->id())->lockForUpdate()->first();
            abort_unless($identity && (int)$identity->estado===1 && strtolower(trim((string)$identity->rol))==='superadmin',403);
            $element=$this->db->table('sgi_elements')->where('id',$id)->lockForUpdate()->first();
            abort_unless($element,404);
            if ((int)$element->version!==(int)$v['version']) throw new DomainException('El equipo cambió. Actualiza la página antes de continuar.');
            if ($element->mode!=='individual' || (int)$element->quantity!==1) throw new DomainException('Solo se pueden retirar equipos individuales.');
            if ($this->db->table('sgi_planning_audit')->where('action','element.removed')->where('subject',(string)$id)->exists()) throw new DomainException('El equipo ya fue retirado.');
            if ($this->db->table('sgi_plans')->where('element_id',$id)->exists()
                || $this->db->table('sgi_element_notes')->where('element_id',$id)->exists()
                || $this->db->table('sgi_space_movements')->where('element_id',$id)->exists()) {
                throw new DomainException('El equipo tiene planes o historial. Desactívalo desde Editar para conservar su información.');
            }
            $this->db->table('sgi_elements')->where('id',$id)->update(['active'=>0,'version'=>(int)$element->version+1]);
            $this->audit('element.removed',(string)$id,$actor,$element,['active'=>false],'Retiro de equipo sin planes ni historial');
        });
    }

    public function addUnits(Guard $guard, array $input): array
    {
        $v=Validator::make($input,[
            'request_id'=>['required','uuid'],'source_space'=>['required','integer','min:0'],
            'entry_kind'=>['required','in:units,intervention'],'unit_count'=>['required','integer','min:1','max:100'],
            'with_plan'=>['nullable','boolean'],
            'location_observations'=>['nullable','string','max:16000'],
            'unit_codes'=>['nullable','array','max:100'],
            'unit_codes.*'=>['nullable','string','max:100','distinct:ignore_case'],
        ])->validate();
        return $this->mutate($guard,'space.units_added',$input,function ($actor) use ($guard,$input,$v) {
            $space=$this->space((int)$v['source_space']);
            if ($v['entry_kind']==='intervention' && !$space) throw new DomainException('Selecciona un espacio para registrar su intervención.');
            $count=$v['entry_kind']==='units' ? (int)$v['unit_count'] : 1;
            if (count($v['unit_codes'] ?? []) > $count) throw new DomainException('La cantidad de códigos supera la cantidad de equipos.');
            if ($count>1 && !empty($input['code'])) throw new DomainException('El código físico es individual. Déjalo vacío para un alta de varias unidades.');
            $ids=[];
            for ($i=0;$i<$count;$i++) {
                $element=array_merge($input,['id'=>null,'version'=>0,'space_id'=>$space?->id,
                    'code'=>array_key_exists('unit_codes',$v) && $v['entry_kind']==='units' ? ($v['unit_codes'][$i] ?? null) : ($input['code'] ?? null),
                    'mode'=>$v['entry_kind']==='units' ? 'individual' : 'space',
                    'quantity'=>1,'active'=>1,
                    'area_process'=>$space?->name ?? ($input['area_process'] ?? null),'location'=>$space?->site ?? ($input['location'] ?? null)]);
                if (!empty($v['with_plan'])) {
                    $element=array_merge($element,['plan_id'=>null,'plan_version'=>0,'plan_quantity'=>$element['quantity'],'plan_active'=>1]);
                    $ids[]=$this->planning->saveScheduleRow($guard,$element);
                } else $ids[]=$this->planning->saveElement($guard,$element);
                if ($v['entry_kind']==='intervention' && trim($v['location_observations'] ?? '')!=='') {
                    $note=['element_id'=>end($ids),'request_id'=>(string)\Illuminate\Support\Str::uuid(),'category'=>'general',
                        'body'=>trim($v['location_observations']),'actor_reference'=>$actor,'actor_name'=>$guard->user()->nombre,'created_at'=>now()];
                    $noteId=$this->db->table('sgi_element_notes')->insertGetId($note);
                    $this->audit('element.note_added',(string)end($ids),$actor,null,['note_id'=>$noteId], 'Observación inicial de actividad de ubicación');
                }
            }
            return $ids;
        });
    }

    /** Assign one independently persisted plan to each selected, unplanned unit. */
    public function assignPlans(Guard $guard, array $input): array
    {
        $v=Validator::make($input,[
            'request_id'=>['required','uuid'],
            'element_ids'=>['required','array','min:1','max:100'],
            'element_ids.*'=>['required','integer','min:1','distinct'],
            'versions'=>['required','array'], 'versions.*'=>['required','integer','min:1'],
            'date_mode'=>['required','in:common,individual'],
            'anchor'=>['nullable','date_format:Y-m-d'],
            'unit_dates'=>['nullable','array'], 'unit_dates.*'=>['nullable','date_format:Y-m-d'],
            'initial_reference_type'=>['required','in:purchase,maintenance'],
            'intervention'=>['required',Rule::in(['Inspección','M Preventivo'])],
            'frequency'=>['required',Rule::in(['weekly','monthly','bimonthly','quarterly','semiannual','annual','twice_monthly'])],
            'responsible_process'=>['nullable','string','max:160'], 'provider_personnel'=>['nullable','string','max:200'],
        ])->validate();
        if ($v['date_mode']==='common' && empty($v['anchor'])) throw new DomainException('Indica la fecha de referencia común.');
        return $this->mutate($guard,'plans.bulk_created',$v,function ($actor) use ($guard,$v) {
            $ids=array_map('intval',$v['element_ids']); sort($ids);
            $elements=$this->db->table('sgi_elements')->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            if ($elements->count()!==count($ids)) throw new DomainException('Uno de los equipos ya no está disponible.');
            $first=$elements->first(); $result=[];
            foreach ($elements as $element) {
                $version=$v['versions'][$element->id] ?? null;
                if ($version===null || (int)$version!==(int)$element->version || !$element->active || $element->mode!=='individual' || (int)$element->quantity!==1) {
                    throw new DomainException('Uno de los equipos cambió. Actualiza la página y vuelve a seleccionar.');
                }
                foreach (['name','space_id','area_process','location'] as $field) {
                    if ($element->$field!==$first->$field) throw new DomainException('Selecciona equipos de la misma fila agrupada.');
                }
                if ($this->db->table('sgi_plans')->where('element_id',$element->id)->where('active',1)->exists()) {
                    throw new DomainException('Uno de los equipos ya tiene un plan activo. Actualiza la página.');
                }
                $date=$v['date_mode']==='common' ? $v['anchor'] : ($v['unit_dates'][$element->id] ?? null);
                if (!$date) throw new DomainException('Indica la fecha de referencia de cada equipo seleccionado.');
                $result[]=$this->planning->savePlan($guard,[
                    'version'=>0,'element_id'=>(int)$element->id,'intervention'=>$v['intervention'],
                    'quantity'=>1,'active'=>1,'anchor'=>$date,'initial_reference_type'=>$v['initial_reference_type'],
                    'rule'=>PlanningOptions::PRESETS[$v['frequency']], 'document_policy'=>'optional',
                    'responsible_process'=>$v['responsible_process'] ?? null,'provider_personnel'=>$v['provider_personnel'] ?? null,
                    'reason'=>'Asignación múltiple de planes individuales',
                ], allowFutureReference: true);
            }
            return $result;
        });
    }

    public function move(Guard $guard, int $elementId, array $input): int
    {
        $v=Validator::make($input,['request_id'=>['required','uuid'],'version'=>['required','integer','min:1'],
            'space_id'=>['required','integer','min:0'],'moved_on'=>['required','date_format:Y-m-d','before_or_equal:'.now('America/Bogota')->format('Y-m-d')],
            'reason'=>['required','string','max:1000']])->validate();
        return $this->mutate($guard,'element.moved',$v+['element_id'=>$elementId],function ($actor) use ($elementId,$v) {
            $element=$this->db->table('sgi_elements')->where('id',$elementId)->lockForUpdate()->first();
            abort_unless($element,404);
            if ((int)$element->version!==(int)$v['version']) throw new DomainException('El activo cambió. Actualiza la ficha antes de trasladarlo.');
            if (!$element->active || $element->mode==='space') throw new DomainException('Solo se trasladan equipos o conjuntos activos. Las intervenciones del espacio permanecen en su lugar.');
            $space=$this->space((int)$v['space_id']);
            if ((int)$element->space_id===(int)($space?->id)) throw new DomainException('Elige un espacio distinto al actual.');
            $last=$this->db->table('sgi_space_movements')->where('element_id',$elementId)->orderByDesc('id')->first();
            if ($last && $v['moved_on']<$last->moved_on) throw new DomainException('La fecha no puede ser anterior al último traslado.');
            $values=['space_id'=>$space?->id,'version'=>(int)$element->version+1];
            // Legacy fields remain a compatible projection; snapshots of past operations never change.
            $values['area_process']=$space?->name;$values['location']=$space?->site;
            $this->db->table('sgi_elements')->where('id',$elementId)->update($values);
            $id=$this->db->table('sgi_space_movements')->insertGetId(['element_id'=>$elementId,'from_space_id'=>$element->space_id,
                'to_space_id'=>$space?->id,'moved_on'=>$v['moved_on'],'reason'=>$v['reason'],'actor_reference'=>$actor,
                'request_id'=>$v['request_id'],'created_at'=>now()]);
            $this->audit('element.moved',(string)$elementId,$actor,$element,$values+['movement_id'=>$id],$v['reason']);
            return $id;
        });
    }

    public function updateQuantity(Guard $guard, int $elementId, array $input): int
    {
        $v=Validator::make($input,[
            'request_id'=>['required','uuid'],'version'=>['required','integer','min:1'],
            'quantity'=>['required_without:units_to_add','prohibits:units_to_add','integer','min:1','max:1000000'],
            'units_to_add'=>['required_without:quantity','prohibits:quantity','integer','min:1','max:1000000'],
            'reason'=>['required','string','max:1000'],
        ])->validate();
        $v['reason']=trim($v['reason']);
        if ($v['reason']==='') throw new DomainException('Indica el motivo del ajuste.');

        return $this->access->authorized($guard,'sgi.plan',function () use ($elementId) {
            $element=$this->db->table('sgi_elements')->where('id',$elementId)->lockForUpdate()->first();
            abort_unless($element,404);
            throw new DomainException('Los conjuntos históricos no admiten ajustes de cantidad. Registra los nuevos equipos individualmente desde Cronograma.');
        });
    }

    public function element(Guard $guard, int $id): array
    {
        return $this->access->authorized($guard,'sgi.read',function () use ($guard,$id) {
            $data=$this->planning->catalog($guard);$element=$data['elements']->firstWhere('id',$id);abort_unless($element,404);
            $schedules=$this->db->table('sgi_schedules as s')->where('s.snapshot->element->id',$id)
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('sgi_executions as x')->whereColumn('x.schedule_id','s.id')->whereNull('x.reversed_at'))
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('sgi_planning_audit as ca')->where('ca.action','schedule.cancelled')->whereRaw('ca.subject = CAST(s.id AS CHAR)'))->orderBy('scheduled_on')->get();
            $contexts=$this->db->table('sgi_activity_context as c')->join('sgi_activities as a','a.id','=','c.activity_id')
                ->where('c.snapshot->element->id',$id)->select('c.*','a.original_quantity')->get();
            $events=$this->db->table('sgi_quantity_events')->whereIn('activity_id',$contexts->pluck('activity_id'))->orderBy('sequence')->get()->groupBy('activity_id');
            $pending=[];
            foreach ($contexts as $context) {
                $state=new ActivityQuantities((int)$context->original_quantity);
                foreach ($events[$context->activity_id] ?? [] as $event) {
                    if ($event->type==='reverse') $state->reverse($event->target_id,$event->reason);
                    else $state->record($event->request_id,$event->type,(int)$event->quantity,$event->reason,json_decode($event->dependencies,true,512,JSON_THROW_ON_ERROR));
                }
                if ($state->totals()['pending']>0) $pending[]=$context;
            }
            $movements=$this->db->table('sgi_space_movements as m')->leftJoin('sgi_spaces as f','f.id','=','m.from_space_id')
                ->leftJoin('sgi_spaces as t','t.id','=','m.to_space_id')->leftJoin('usuarios_sistema as u', $this->db->raw("CONCAT('usuario_sistema:',u.id)"),'=','m.actor_reference')->where('m.element_id',$id)
                ->select('m.*','f.name as from_name','t.name as to_name','u.nombre as actor_name')->orderByDesc('m.id')->get();
            $retirements=$this->db->table('sgi_planning_audit as a')
                ->join('sgi_plans as p',$this->db->raw('CAST(p.id AS CHAR)'),'=','a.subject')
                ->leftJoin('usuarios_sistema as u',$this->db->raw("CONCAT('usuario_sistema:',u.id)"),'=','a.actor_reference')
                ->where('a.action','plan.retired')->where('p.element_id',$id)
                ->select('a.*','p.intervention','u.nombre as actor_name')->orderByDesc('a.id')->get();
            $planCancellations=$this->db->table('sgi_planning_audit as a')
                ->join('sgi_schedules as s',$this->db->raw('CAST(s.id AS CHAR)'),'=','a.subject')
                ->join('sgi_plans as p','p.id','=','s.plan_id')
                ->leftJoin('usuarios_sistema as u',$this->db->raw("CONCAT('usuario_sistema:',u.id)"),'=','a.actor_reference')
                ->where('a.action','schedule.cancelled')->where('p.element_id',$id)
                ->select('a.*','s.plan_id','s.scheduled_on','u.nombre as actor_name')->orderBy('s.scheduled_on')->get()->groupBy('plan_id');
            return $data+compact('element','schedules','pending','movements','retirements','planCancellations');
        });
    }

    /** Explicit reconciliation manifest; never executed from a normal web request. */
    public function reconcile(Guard $guard, array $manifest): int
    {
        return $this->access->authorized($guard,'sgi.plan',function ($actor) use ($manifest) {
            $count=0;$spaces=[];
            foreach ($manifest as $row) {
                $element=$this->db->table('sgi_elements')->where('id',$row['element_id'])->lockForUpdate()->first();
                if (!$element || $element->area_process!==$row['original_area'] || $element->location!==$row['site']) throw new DomainException('El catálogo cambió; revisa la conciliación.');
                if (isset($row['expected_version']) && (int)$element->version!==(int)$row['expected_version']) throw new DomainException('El activo cambió durante la conciliación.');
                $key=$row['site'].'|'.$row['space_name'];
                if (!isset($spaces[$key])) {
                    $existing=$this->db->table('sgi_spaces')->where('name',$row['space_name'])->where('site',$row['site'])->first();
                    $spaces[$key]=$existing?->id ?? $this->create($row['space_name'],$row['site'],$actor);
                }
                if ($element->space_id!==null) {
                    if ((int)$element->space_id!==(int)$spaces[$key]) throw new DomainException('El activo ya pertenece a otro espacio.');
                    continue;
                }
                $this->db->table('sgi_elements')->where('id',$element->id)->update(['space_id'=>$spaces[$key]]);
                $this->audit('space.linked',(string)$element->id,$actor,['space_id'=>null],['space_id'=>$spaces[$key],'original_area'=>$row['original_area']], 'Conciliación inicial de espacios autorizada');
                $count++;
            }
            return $count;
        });
    }

    private function space(int $id): ?object
    {
        if (!$id) return null;
        $space=$this->db->table('sgi_spaces')->where('id',$id)->where('active',1)->first();
        if (!$space) throw new DomainException('El espacio no está disponible.');
        return $space;
    }

    private function mutate(Guard $guard, string $action, array $input, callable $operation): mixed
    {
        $v=Validator::make($input,['request_id'=>['required','uuid']])->validate();
        unset($input['_token']);ksort($input);
        $hash=hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));
        return $this->access->authorized($guard,'sgi.plan',function ($actor) use ($action,$v,$hash,$operation) {
            $old=$this->db->table('sgi_space_operations')->where('request_id',$v['request_id'])->first();
            if ($old) {
                if ($old->actor_reference!==$actor || $old->action!==$action || !hash_equals($old->payload_hash,$hash)) throw new DomainException('La solicitud ya fue usada para otra operación.');
                return json_decode($old->result,true,512,JSON_THROW_ON_ERROR);
            }
            $result=$operation($actor);
            $this->db->table('sgi_space_operations')->insert(['request_id'=>$v['request_id'],'action'=>$action,'actor_reference'=>$actor,
                'payload_hash'=>$hash,'result'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $result;
        });
    }

    private function audit(string $action, string $subject, string $actor, mixed $before, array $after, string $reason): void
    {
        $this->db->table('sgi_planning_audit')->insert(['action'=>$action,'subject'=>$subject,'actor_reference'=>$actor,
            'before_state'=>$before===null ? null : json_encode($before,JSON_THROW_ON_ERROR),'after_state'=>json_encode($after,JSON_THROW_ON_ERROR),
            'reason'=>$reason,'created_at'=>now()]);
    }
}
