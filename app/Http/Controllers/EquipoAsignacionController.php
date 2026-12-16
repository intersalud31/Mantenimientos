<?php

namespace App\Http\Controllers;

use App\Services\Legacy\EquipoAsignacionService;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class EquipoAsignacionController extends Controller
{
    public function index(int $id, EquipoAsignacionService $service, Guard $guard)
    {
        return view('panel.equipo-asignaciones',$service->history($guard,$id));
    }

    public function store(int $id, Request $request, EquipoAsignacionService $service, Guard $guard)
    {
        try { $service->reassign($guard,$id,$request->all()); }
        catch (DomainException $error) { throw ValidationException::withMessages(['asignacion'=>$error->getMessage()]); }
        return redirect()->route('panel.equipo.asignaciones', ['id'=>$id] + $request->only('page','area_id','q_usuarios','estado_usuario','asignacion'))->with('panel_message',
            $request->input('accion')==='devolver' ? 'Equipo devuelto y disponible. Se conservó su historial.' : 'Equipo reasignado. Se conservó el responsable anterior en el historial.');
    }
}
