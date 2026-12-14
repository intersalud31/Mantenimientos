<?php

namespace App\Services\Legacy;

use App\Models\User;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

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
        $periods=[];
        if ($changes->isEmpty()) {
            $periods[]=['name'=>$equipment->nombre,'from'=>null,'until'=>null];
        } else {
            $periods[]=['name'=>$changes[0]->anterior_nombre,'from'=>null,'until'=>$changes[0]->fecha_inicio];
            foreach ($changes as $index=>$change) {
                $periods[]=['name'=>$change->nuevo_nombre,'from'=>$change->fecha_inicio,'until'=>$changes[$index+1]->fecha_inicio ?? null];
            }
        }
        return ['equipment'=>$equipment,'periods'=>array_reverse($periods),'lastId'=>(int)($changes->last()?->id ?? 0)];
    }

    public function reassign(Guard $guard, int $id, array $input): void
    {
        $v=Validator::make($input,[
            'nombre'=>['required','string','max:150'],
            'fecha_inicio'=>['required','date_format:Y-m-d','before_or_equal:'.now('America/Bogota')->format('Y-m-d')],
            'last_id'=>['required','integer','min:0'],'request_id'=>['required','uuid'],
            'expected_name'=>['required','string','max:150'],
        ])->validate();
        DB::transaction(function () use ($guard,$id,$v) {
            $actor=$this->authorize($guard,true);
            $equipment=DB::table('usuarios')->where('id',$id)->lockForUpdate()->first();
            if (!$equipment) abort(404);
            $duplicate=DB::table('ti_equipo_asignaciones')->where('request_id',$v['request_id'])->first();
            if ($duplicate) {
                if ((int)$duplicate->equipo_id===$id && $duplicate->nuevo_nombre===trim($v['nombre']) && $duplicate->fecha_inicio===$v['fecha_inicio']) return;
                throw new DomainException('La solicitud ya se utilizó para otro cambio. Actualice la página.');
            }
            $last=DB::table('ti_equipo_asignaciones')->where('equipo_id',$id)->orderByDesc('id')->first();
            if ((int)($last?->id ?? 0)!==(int)$v['last_id'] || $equipment->nombre!==$v['expected_name']) throw new DomainException('El responsable cambió. Actualice el historial antes de reasignar.');
            if (!(bool)$equipment->estado_usuario) throw new DomainException('Active el equipo antes de reasignarlo.');
            if ($last && $v['fecha_inicio']<$last->fecha_inicio) throw new DomainException('La fecha no puede ser anterior a la última entrega registrada.');
            $name=trim($v['nombre']);
            if (mb_strtolower(trim($equipment->nombre),'UTF-8')===mb_strtolower($name,'UTF-8')) throw new DomainException('Seleccione un responsable diferente del actual.');
            DB::table('ti_equipo_asignaciones')->insert([
                'equipo_id'=>$id,'anterior_nombre'=>$equipment->nombre,'nuevo_nombre'=>$name,'fecha_inicio'=>$v['fecha_inicio'],
                'codigo_activo'=>$equipment->codigo_activo,'serial_equipo'=>$equipment->serial_equipo,
                'actor_reference'=>'usuario_sistema:'.$actor->id,'request_id'=>$v['request_id'],'created_at'=>now(),
            ]);
            DB::table('usuarios')->where('id',$id)->update(['nombre'=>$name,'updated_at'=>now()]);
        },3);
    }
}
