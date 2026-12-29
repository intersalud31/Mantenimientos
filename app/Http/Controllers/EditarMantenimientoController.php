<?php

namespace App\Http\Controllers;

use App\Services\Legacy\MantenimientoEventoRepository;
use App\Services\Legacy\MantenimientoEstados;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class EditarMantenimientoController extends Controller
{
    public function edit(Request $request, int $id)
    {
        $registro = DB::table('mantenimientos')->where('id', $id)->first();
        abort_unless($registro && MantenimientoEstados::normalizar($registro->estado) === MantenimientoEstados::REALIZADO, 404);
        $contexto = $request->only(['q_realizados','realizados_por_pagina','anio','semestre','realizados_pagina']);
        return view('panel.editar-mantenimiento', compact('registro', 'contexto'));
    }

    public function update(Request $request, int $id, MantenimientoEventoRepository $eventos)
    {
        $data = $request->validate([
            'fecha_programada' => ['nullable', 'date_format:Y-m-d'],
            'fecha_ejecucion' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'tecnico_responsable' => ['nullable', 'string', 'max:160'],
            'observaciones' => ['nullable', 'string', 'max:16000'],
            'version' => ['required', 'string'],
            'acta' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:5120'],
        ]);
        $path = null;
        try {
            DB::transaction(function () use ($request, $id, $data, $eventos, &$path) {
                $registro = DB::table('mantenimientos')->where('id', $id)->lockForUpdate()->first();
                abort_unless($registro && MantenimientoEstados::normalizar($registro->estado) === MantenimientoEstados::REALIZADO, 409);
                abort_unless(hash_equals(hash('sha256', json_encode((array) $registro)), $data['version']), 409, 'El registro cambio. Recarga antes de editar.');
                $values = array_intersect_key($data, array_flip(['fecha_programada','fecha_ejecucion','tecnico_responsable','observaciones']));
                if ($request->hasFile('acta')) {
                    abort_unless(file_get_contents($request->file('acta')->getRealPath(), false, null, 0, 5) === '%PDF-', 422);
                    $file = $request->file('acta');
                    $name = $file->hashName();
                    $candidate = 'constancias/'.$name;
                    if (Storage::disk('public')->exists($candidate)) throw new \RuntimeException('La ruta de evidencia ya existe.');
                    $path = $candidate;
                    if ($file->storeAs('constancias', $name, 'public') !== $path) throw new \RuntimeException('No se pudo guardar el acta.');
                    $values['evidencia_pdf'] = $path;
                }
                $values['updated_at'] = now();
                DB::table('mantenimientos')->where('id', $id)->update($values);
                $eventos->registrarEvento($id, 'ejecucion_editada', 'Correccion desde Ejecutados; no modifica programaciones posteriores.', (array) $registro, $values, (int) $request->user()->getAuthIdentifier(), $request->ip());
            });
        } catch (\Throwable $error) {
            if ($path) \App\Support\EvidenceCleanup::remove('public', $path);
            throw $error;
        }
        if ($request->expectsJson()) return response()->json(['ok' => true]);
        $contexto = $request->only(['q_realizados','realizados_por_pagina','anio','semestre','realizados_pagina']);
        return redirect()->to(route('panel.hechos', $contexto).'#tabla-realizados')->with('success', 'Mantenimiento actualizado.');
    }
}
