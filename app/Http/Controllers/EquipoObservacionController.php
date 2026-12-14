<?php

namespace App\Http\Controllers;

use App\Services\Legacy\EquipoObservacionService;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class EquipoObservacionController extends Controller
{
    public function index(int $id, EquipoObservacionService $service, Guard $guard)
    {
        return view('panel.equipo-observaciones', $service->history($guard, $id));
    }

    public function store(int $id, Request $request, EquipoObservacionService $service, Guard $guard)
    {
        $service->add($guard, $id, $request->all());
        if ($request->expectsJson()) {
            $request->query->remove('notas_page');
            return response()->json([
                'html' => view('panel.partials.equipo-observaciones-listado', $service->history($guard, $id))->render(),
                'request_id' => (string) Str::uuid(),
                'message' => 'Observación registrada. Se conservó el historial del equipo.',
            ]);
        }
        return redirect()->route('panel.equipo.observaciones', ['id' => $id] + $request->only('page', 'area_id', 'q_usuarios', 'estado_usuario'))
            ->with('panel_message', 'Observación registrada. Se conservó el historial del equipo.');
    }
}
