<?php

namespace App\Services\Legacy;

use App\Models\User;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class RegularizarDisponiblesService
{
    /** Explicit, reviewed asset codes only. Never infer availability in ordinary reads. */
    public function apply(Guard $guard, array $codes): int
    {
        return DB::transaction(function () use ($guard, $codes): int {
            $identity=$guard->user();
            abort_unless($identity instanceof User,403);
            $actor=User::whereKey($identity->id)->lockForUpdate()->first();
            abort_unless($actor && $actor->estado===1 && Gate::forUser($actor)->allows('access-panel'),403);
            $rows=DB::table('usuarios')->whereIn('codigo_activo',$codes)->orderBy('id')->lockForUpdate()->get();
            if ($rows->count()!==count(array_unique($codes))) throw new DomainException('El inventario cambió. Revisa los códigos.');
            $changed=0;
            foreach ($rows as $row) {
                $custody=DB::table('ti_equipo_custodias')->where('equipo_id',$row->id)->first();
                if ($custody && $custody->persona_id===null) continue;
                if ($custody || !str_starts_with(mb_strtolower(trim($row->nombre),'UTF-8'),'disponible')) {
                    throw new DomainException('El equipo cambió de responsable. Revisa la regularización.');
                }
                DB::table('ti_equipo_observaciones')->insert([
                    'equipo_id'=>$row->id,'autor_id'=>$actor->id,'autor_nombre'=>$actor->nombre,
                    'categoria'=>'general','request_id'=>(string)Str::uuid(),'created_at'=>now(),
                    'comentario'=>'Regularización autorizada de disponibilidad. Nombre anterior: '.$row->nombre.'. Se conserva como antecedente; la fecha original de la novedad no está registrada.',
                ]);
                DB::table('ti_equipo_custodias')->insert(['equipo_id'=>$row->id,'persona_id'=>null]);
                DB::table('usuarios')->where('id',$row->id)->update([
                    'nombre'=>'Disponible (sin responsable)', 'updated_at'=>$row->updated_at,
                ]);
                $changed++;
            }
            return $changed;
        },3);
    }
}
