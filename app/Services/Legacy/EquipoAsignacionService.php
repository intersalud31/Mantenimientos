<?php

namespace App\Services\Legacy;

use App\Models\User;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class EquipoAsignacionService
{
    private function authorize(Guard $guard, bool $lock = false): User
    {
        $identity=$guard->user();
        if (!$identity instanceof User) abort(403);
        $query=User::query()->whereKey($identity->getAuthIdentifier());
        if ($lock) $query->lockForUpdate();
        $user=$query->first();
        if (!$user || (int)$user->estado!==1 || !Gate::forUser($user)->allows('access-panel')) abort(403);
        return $user;
    }

    public function history(Guard $guard, int $id): array
    {
        $this->authorize($guard);
        $equipment=DB::table('usuarios')->where('id',$id)->first();
        if (!$equipment) abort(404);
        $changes=DB::table('ti_equipo_asignaciones')->where('equipo_id',$id)->orderBy('id')->get();
        $ready=Schema::hasTable('ti_asignacion_detalles');
        $details=$ready ? DB::table('ti_asignacion_detalles')->whereIn('asignacion_id',$changes->pluck('id'))->get()->keyBy('asignacion_id') : collect();
        $periods=[];
        if ($changes->isEmpty()) {
            $periods[]=['name'=>$equipment->nombre,'from'=>null,'until'=>null];
        } else {
            $periods[]=['name'=>$changes[0]->anterior_nombre,'from'=>null,'until'=>$changes[0]->fecha_inicio];
            foreach ($changes as $index=>$change) {
                $periods[]=['name'=>$change->nuevo_nombre,'email'=>$details->get($change->id)?->correo,
                    'returned'=>$details->get($change->id)?->tipo==='devolver',
                    'from'=>$change->fecha_inicio,'until'=>$changes[$index+1]->fecha_inicio ?? null];
            }
        }
        $custody=$ready ? DB::table('ti_equipo_custodias')->where('equipo_id',$id)->first() : null;
        if ($changes->isEmpty() && $custody && $custody->persona_id===null) {
            $periods=[['name'=>'Sin asignar','from'=>null,'until'=>null,'returned'=>true]];
        }
        $people=$ready ? $this->people() : [];
        $areas=DB::table('areas')->where('estado',1)->orderBy('nombre')->get();
        return ['equipment'=>$equipment,'periods'=>array_reverse($periods),'lastId'=>(int)($changes->last()?->id ?? 0),
            'ready'=>$ready,'available'=>$custody && $custody->persona_id===null,'people'=>$people,'areas'=>$areas];
    }

    private function nameKey(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u',' ',trim($name)),'UTF-8');
    }

    private function people(): array
    {
        $people=[];
        $known=[];
        foreach (DB::table('ti_personas')->orderBy('nombre')->get() as $person) {
            $known[$this->nameKey($person->nombre)]=true;
            $people[]=['key'=>'person:'.$person->id,'name'=>$person->nombre,'email'=>$person->correo,
                'equipment'=>DB::table('usuarios as u')->join('ti_equipo_custodias as c','c.equipo_id','=','u.id')
                    ->where('c.persona_id',$person->id)->pluck('u.codigo_activo')->all()];
        }
        // Read-only legacy suggestions. No identities or assignments are inferred or persisted.
        foreach (DB::table('usuarios as u')->leftJoin('ti_equipo_custodias as c','c.equipo_id','=','u.id')
            ->whereNull('c.equipo_id')->where('u.estado_usuario',1)->orderBy('u.nombre')->select('u.id','u.nombre','u.codigo_activo')->get() as $legacy) {
            $key=$this->nameKey($legacy->nombre);
            if (isset($known[$key]) || str_starts_with($key,'disponible')) continue;
            $known[$key]=true;
            $people[]=['key'=>'legacy:'.$legacy->id,'name'=>$legacy->nombre,'email'=>null,
                'equipment'=>DB::table('usuarios')->where('nombre',$legacy->nombre)->pluck('codigo_activo')->all()];
        }
        return $people;
    }

    public function reassign(Guard $guard, int $id, array $input): void
    {
        $this->authorize($guard);
        abort_unless(Schema::hasTable('ti_asignacion_detalles'),503,'Gestión de personas pendiente de activar.');
        $v=Validator::make($input,[
            'accion'=>['required','in:asignar,devolver'],
            'confirmar_devolucion'=>['accepted_if:accion,devolver'],
            'destinatario'=>['required_if:accion,asignar','nullable','string','max:50'],
            'nombre'=>['nullable','string','max:150'],
            'correo'=>['nullable','email:rfc','max:254'],
            'area_id'=>['required_if:accion,asignar','nullable','integer'],
            'fecha_inicio'=>['required','date_format:Y-m-d','before_or_equal:'.now('America/Bogota')->format('Y-m-d')],
            'last_id'=>['required','integer','min:0'],'request_id'=>['required','uuid'],
            'expected_name'=>['required','string','max:150'],
            'expected_area'=>['present','nullable','integer'],
            'expected_recipient'=>['nullable','string','max:150'],
        ])->validate();
        $hash=hash('sha256',json_encode(array_intersect_key($v,array_flip(['accion','destinatario','nombre','correo','area_id','fecha_inicio','expected_recipient'])),JSON_UNESCAPED_UNICODE));
        DB::transaction(function () use ($guard,$id,$v,$hash) {
            $actor=$this->authorize($guard,true);
            $equipment=DB::table('usuarios')->where('id',$id)->lockForUpdate()->first();
            if (!$equipment) abort(404);
            $duplicate=DB::table('ti_equipo_asignaciones')->where('request_id',$v['request_id'])->first();
            if ($duplicate) {
                $detail=DB::table('ti_asignacion_detalles')->where('asignacion_id',$duplicate->id)->first();
                if ((int)$duplicate->equipo_id===$id && $duplicate->actor_reference==='usuario_sistema:'.$actor->id && $detail && hash_equals($detail->payload_hash,$hash)) return;
                throw new DomainException('La solicitud ya se utilizó para otro cambio. Actualice la página.');
            }
            $last=DB::table('ti_equipo_asignaciones')->where('equipo_id',$id)->orderByDesc('id')->first();
            if ((int)($last?->id ?? 0)!==(int)$v['last_id'] || $equipment->nombre!==$v['expected_name']) throw new DomainException('El responsable cambió. Actualice el historial antes de reasignar.');
            if (($equipment->area_id===null ? null : (int)$equipment->area_id)!==($v['expected_area']===null ? null : (int)$v['expected_area'])) throw new DomainException('El área del equipo cambió. Actualice la página.');
            if (!(bool)$equipment->estado_usuario) throw new DomainException('Active el equipo antes de reasignarlo.');
            if ($last && $v['fecha_inicio']<$last->fecha_inicio) throw new DomainException('La fecha no puede ser anterior a la última entrega registrada.');
            $custody=DB::table('ti_equipo_custodias')->where('equipo_id',$id)->first();
            $return=$v['accion']==='devolver';
            if ($return && $custody && $custody->persona_id===null) throw new DomainException('El equipo ya está disponible.');
            $person=null;
            $area=$equipment->area_id;
            if (!$return) {
                if (!DB::table('areas')->where('id',$v['area_id'])->where('estado',1)->exists()) throw new DomainException('Seleccione un área de destino activa.');
                $area=(int)$v['area_id'];
                $person=$this->recipient($v);
                if ($this->nameKey($equipment->nombre)===$this->nameKey($person->nombre) && !($custody && $custody->persona_id===null)) throw new DomainException('Seleccione un responsable diferente del actual.');
            }
            $name=$person?->nombre ?? 'Disponible (sin responsable)';
            $event=DB::table('ti_equipo_asignaciones')->insertGetId([
                'equipo_id'=>$id,'anterior_nombre'=>$equipment->nombre,'nuevo_nombre'=>$name,'fecha_inicio'=>$v['fecha_inicio'],
                'codigo_activo'=>$equipment->codigo_activo,'serial_equipo'=>$equipment->serial_equipo,
                'actor_reference'=>'usuario_sistema:'.$actor->id,'request_id'=>$v['request_id'],'created_at'=>now(),
            ]);
            DB::table('ti_asignacion_detalles')->insert(['asignacion_id'=>$event,'tipo'=>$v['accion'],
                'anterior_persona_id'=>$custody?->persona_id,'persona_id'=>$person?->id,
                'anterior_area_id'=>$equipment->area_id,'area_id'=>$area,'correo'=>$person?->correo,'payload_hash'=>$hash]);
            DB::table('ti_equipo_custodias')->updateOrInsert(['equipo_id'=>$id],['persona_id'=>$person?->id]);
            DB::table('usuarios')->where('id',$id)->update(['nombre'=>$name,'area_id'=>$area,'updated_at'=>now()]);
        },3);
    }

    private function recipient(array $v): object
    {
        $choice=$v['destinatario'];
        $person=null;
        if (preg_match('/^person:([1-9][0-9]*)$/D',$choice,$match)) {
            $person=DB::table('ti_personas')->where('id',$match[1])->lockForUpdate()->first();
            if (!$person) throw new DomainException('La persona seleccionada no existe.');
            if ($person->correo) return $person;
            $name=$person->nombre;
        } elseif (preg_match('/^legacy:([1-9][0-9]*)$/D',$choice,$match)) {
            $legacy=DB::table('usuarios')->where('id',$match[1])->where('estado_usuario',1)->lockForUpdate()->first();
            if (!$legacy || str_starts_with($this->nameKey($legacy->nombre),'disponible') || DB::table('ti_equipo_custodias')->where('equipo_id',$legacy->id)->exists()) throw new DomainException('La referencia anterior cambió. Actualice la página.');
            if ($legacy->nombre!==($v['expected_recipient'] ?? null)) throw new DomainException('La persona del registro anterior cambió. Actualice la página.');
            $name=$legacy->nombre;
        } elseif ($choice==='new') {
            $name=trim($v['nombre'] ?? '');
            if (DB::table('usuarios')->pluck('nombre')->contains(fn ($existing)=>$this->nameKey($existing)===$this->nameKey($name))) throw new DomainException('Ese nombre ya figura en TI. Seleccione el registro anterior y complete su correo.');
        } else {
            throw new DomainException('Seleccione una persona o registre una nueva.');
        }
        $email=mb_strtolower(trim($v['correo'] ?? ''),'UTF-8');
        Validator::make(['nombre'=>$name,'correo'=>$email],[
            'nombre'=>['required','string','max:150'], 'correo'=>['required','email:rfc','max:254'],
        ])->validate();
        $key=$this->nameKey($name);
        if (!$person && DB::table('ti_personas')->where('nombre_clave',$key)->exists()) throw new DomainException('La persona ya está registrada. Selecciónela de la lista.');
        if (DB::table('ti_personas')->where('correo',$email)->exists()) throw new DomainException('El correo corporativo ya pertenece a una persona registrada.');
        if ($person) {
            try {
                DB::table('ti_personas')->where('id',$person->id)->update(['correo'=>$email,'updated_at'=>now()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
                throw ValidationException::withMessages(['correo'=>'El correo ya se registró. Actualice la lista.']);
            }
            $person->correo=$email;
            return $person;
        }
        try {
            $id=DB::table('ti_personas')->insertGetId(['nombre'=>$name,'nombre_clave'=>$key,'correo'=>$email,'created_at'=>now(),'updated_at'=>now()]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['destinatario'=>'La persona o el correo ya se registró. Actualice la lista.']);
        }
        return (object)['id'=>$id,'nombre'=>$name,'correo'=>$email];
    }
}
