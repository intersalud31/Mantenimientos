<?php

namespace App\Services\Legacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UsuarioRepository
{
    public function __construct(
        private readonly SerialEquipoNormalizer $serialNormalizer,
        private readonly UsuarioMantenimientoResumenService $resumenService,
        private readonly PeriodicidadMantenimientoService $periodicidadService,
        private readonly EstadoMantenimientoVigenteService $estadoVigenteService,
        private readonly AntiguedadEquipo $antiguedadEquipo
    ) {
    }

    public function listarTodos(?string $busqueda = '', ?int $estadoUsuario = null, ?string $asignacion = null): array
    {
        $query = DB::table('usuarios as u')
            ->leftJoin('areas as a', 'a.id', '=', 'u.area_id')
            ->select([
                'u.id',
                'u.nombre',
                'u.codigo_activo',
                'u.serial_equipo',
                'u.tipo_equipo',
                'u.fecha_ultimo_mantenimiento_base',
                'u.fecha_adquisicion',
                'u.antiguedad_declarada',
                'u.area_id',
                'u.estado_usuario',
                DB::raw("COALESCE(a.nombre, 'SIN AREA') AS area_nombre"),
            ])
            ->orderBy('area_nombre')
            ->orderBy('u.nombre')
            ->orderBy('u.id');

        $custodyReady = Schema::hasTable('ti_equipo_custodias');
        $availableSql = $custodyReady
            ? 'EXISTS (SELECT 1 FROM ti_equipo_custodias c WHERE c.equipo_id = u.id AND c.persona_id IS NULL)'
            : '0';
        $query->selectRaw($availableSql.' AS disponible');
        if ($asignacion === 'disponible') $query->whereRaw($availableSql);
        if ($asignacion === 'asignado') $query->whereRaw('NOT ('.$availableSql.')');

        if ($estadoUsuario === 0 || $estadoUsuario === 1) {
            $query->where('u.estado_usuario', $estadoUsuario);
        }

        $busqueda = trim((string) $busqueda);
        if ($busqueda !== '') {
            $busquedaNormalizada = mb_strtolower($busqueda, 'UTF-8');
            $terminoAntiguedad = mb_strtolower(\Illuminate\Support\Str::ascii($busqueda), 'UTF-8');
            $etiquetas = [
                $this->antiguedadEquipo->label(null, 'menor_un_ano'),
                $this->antiguedadEquipo->label(null, 'un_ano_o_mas'),
                $this->antiguedadEquipo->label(null),
            ];
            $buscarAntiguedad = collect($etiquetas)->contains(fn ($label) =>
                str_contains(mb_strtolower(\Illuminate\Support\Str::ascii($label), 'UTF-8'), $terminoAntiguedad));
            $idsAntiguedad = $buscarAntiguedad
                ? (clone $query)->reorder()->select('u.id', 'u.fecha_adquisicion', 'u.antiguedad_declarada')->get()
                    ->filter(fn ($row) => str_contains(mb_strtolower(\Illuminate\Support\Str::ascii(
                        $this->antiguedadEquipo->label($row->fecha_adquisicion, $row->antiguedad_declarada)
                    ), 'UTF-8'), $terminoAntiguedad))->pluck('id')->all()
                : [];
            $query->where(function ($subquery) use ($busqueda, $idsAntiguedad): void {
                $busquedaNormalizada = mb_strtolower($busqueda, 'UTF-8');

                $subquery
                    ->whereRaw('LOWER(u.nombre) LIKE ?', ['%' . $busquedaNormalizada . '%'])
                    ->orWhereRaw('LOWER(u.serial_equipo) LIKE ?', ['%' . $busquedaNormalizada . '%'])
                    ->orWhereRaw("LOWER(COALESCE(a.nombre, 'SIN AREA')) LIKE ?", ['%' . $busquedaNormalizada . '%']);
                if ($idsAntiguedad !== []) $subquery->orWhereIn('u.id', $idsAntiguedad);

                if (ctype_digit($busqueda)) {
                    $subquery->orWhereRaw('CAST(u.codigo_activo AS CHAR) LIKE ?', ['%' . $busqueda . '%']);
                } else {
                    $subquery->orWhereRaw('CAST(u.codigo_activo AS CHAR) LIKE ?', ['%' . $busquedaNormalizada . '%']);
                }
            });
        }

        $filas = $query->get()->map(function ($row) {
            $fila = (array) $row;
            $fila['serial_equipo'] = $this->serialNormalizer->normalizar($fila['serial_equipo'] ?? null);

            return $fila;
        })->all();

        return $this->estadoVigenteService->anexarEstadoVigente($filas, null, 'id');
    }

    public function listarAreasActivas(): array
    {
        return DB::table('areas')
            ->select('id', 'nombre')
            ->where('estado', 1)
            ->orderBy('nombre')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all();
    }

    public function obtenerPorId(int $usuarioId): ?array
    {
        $fila = DB::table('usuarios')
            ->select(
                'id',
                'nombre',
                'codigo_activo',
                'serial_equipo',
                'tipo_equipo',
                'fecha_ultimo_mantenimiento_base',
                'fecha_adquisicion',
                'antiguedad_declarada',
                'ultima_fecha_mantenimiento',
                'ultima_fecha_ejecucion',
                'proxima_fecha_mantenimiento',
                'area_id',
                'estado_usuario'
            )
            ->where('id', $usuarioId)
            ->first();

        if (!$fila) {
            return null;
        }

        $usuario = (array) $fila;
        $usuario['serial_equipo'] = $this->serialNormalizer->normalizar($usuario['serial_equipo'] ?? null);

        return $usuario;
    }

    public function crearUsuario(string $nombre, int $codigoActivo, string $serialEquipo, ?int $areaId, string $tipoEquipo = 'normal', ?string $fechaUltimoMantenimientoBase = null, ?string $fechaAdquisicion = null): array
    {
        $tipoEquipo = $this->normalizarTipoEquipo($tipoEquipo);
        $fechaUltimoMantenimientoBase = $this->normalizarFechaBase($fechaUltimoMantenimientoBase);
        $serialEquipo = (string) $this->serialNormalizer->normalizar($serialEquipo);

        try {
            DB::transaction(function () use ($nombre, $codigoActivo, $serialEquipo, $areaId, $tipoEquipo, $fechaUltimoMantenimientoBase, $fechaAdquisicion): void {
                $usuarioId = DB::table('usuarios')->insertGetId([
                    'nombre' => $nombre,
                    'codigo_activo' => $codigoActivo,
                    'serial_equipo' => $serialEquipo,
                    'tipo_equipo' => $tipoEquipo,
                    'fecha_ultimo_mantenimiento_base' => $fechaUltimoMantenimientoBase,
                    'fecha_adquisicion' => $fechaAdquisicion,
                    'area_id' => $areaId,
                    'estado_usuario' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->resumenService->sincronizarResumenUsuario($usuarioId);

                $fechaInicial = $this->obtenerProximaFechaMantenimientoUsuario($usuarioId);
                $observacionInicial = $tipoEquipo === 'nuevo'
                    ? 'Equipo nuevo registrado. Primer mantenimiento automatico programado a ' . $this->periodicidadService->textoCicloParaTipoEquipo($tipoEquipo) . '.'
                    : 'Mantenimiento inicial generado automaticamente al crear el usuario.';

                if ($fechaInicial !== null) {
                    $mantenimientoId = (int) DB::table('mantenimientos')->insertGetId([
                        'usuario_id' => $usuarioId,
                        'fecha_programada' => $fechaInicial,
                        'hora_programada' => null,
                        'estado' => 'pendiente',
                        'fecha_ejecucion' => null,
                        'observaciones' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    app(MantenimientoEventoRepository::class)->registrarEvento($mantenimientoId, 'creado_automaticamente', $observacionInicial);
                }

                $this->resumenService->sincronizarResumenUsuario($usuarioId);
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'mensaje' => 'No se pudo registrar el computador. Verifica si el codigo de activo o el serial ya existen.'];
        }

        $mensaje = $tipoEquipo === 'nuevo'
            ? 'Computador registrado correctamente. El primer mantenimiento quedo programado automaticamente para dentro de ' . $this->periodicidadService->textoCicloParaTipoEquipo($tipoEquipo) . '.'
            : 'Computador registrado correctamente. El primer mantenimiento quedo programado automaticamente para dentro de ' . $this->periodicidadService->textoCicloParaTipoEquipo($tipoEquipo) . '.';

        return ['ok' => true, 'mensaje' => $mensaje];
    }

    public function autorizarGestionEstado(bool $lock = false): \App\Models\User
    {
        $id=auth()->id();
        abort_unless($id,403);
        $query=\App\Models\User::whereKey($id);
        if ($lock) $query->lockForUpdate();
        $actor=$query->first();
        abort_unless($actor && \Illuminate\Support\Facades\Gate::forUser($actor)->allows('manage-equipment-state'),403);
        return $actor;
    }

    public function cambiarEstadoUsuario(int $usuarioId, bool $activo, ?int $esperado = null): bool
    {
        return DB::transaction(function () use ($usuarioId,$activo,$esperado): bool {
            $actor=$this->autorizarGestionEstado(true);
            $equipo=DB::table('usuarios')->where('id',$usuarioId)->lockForUpdate()->first();
            abort_unless($equipo,404);
            if ((int)$equipo->estado_usuario===(int)$activo) return true;
            if ($esperado!==null && (int)$equipo->estado_usuario!==$esperado) {
                throw \Illuminate\Validation\ValidationException::withMessages(['usuario_id'=>'El estado del equipo cambi?. Actualiza la consulta antes de continuar.']);
            }
            abort_unless(Schema::hasTable('ti_equipo_observaciones'),503,'La bit?cora debe estar activa antes de cambiar el estado.');
            DB::table('usuarios')->where('id',$usuarioId)->update(['estado_usuario'=>(int)$activo,'updated_at'=>now()]);
            DB::table('ti_equipo_observaciones')->insert([
                'equipo_id'=>$usuarioId,'autor_id'=>$actor->id,'autor_nombre'=>$actor->nombre,
                'categoria'=>'general','comentario'=>$activo ? 'Activaci?n administrativa del equipo.' : 'Desactivaci?n administrativa del equipo.',
                'request_id'=>(string)\Illuminate\Support\Str::uuid(),'created_at'=>now(),
            ]);
            return true;
        },3);
    }

    public function actualizarUsuario(int $usuarioId, string $nombre, int $codigoActivo, string $serialEquipo, ?int $areaId, string $tipoEquipo = 'normal', ?string $fechaUltimoMantenimientoBase = null, bool $actualizarFechaBase = true, bool $priorizarFechaBase = false, ?string $fechaAdquisicion = null, bool $actualizarAdquisicion = false, ?string $antiguedadDeclarada = null): bool
    {
        $tipoEquipo = $this->normalizarTipoEquipo($tipoEquipo);
        $fechaUltimoMantenimientoBase = $this->normalizarFechaBase($fechaUltimoMantenimientoBase);
        $serialEquipo = (string) $this->serialNormalizer->normalizar($serialEquipo);

        return DB::transaction(function () use ($usuarioId, $nombre, $codigoActivo, $serialEquipo, $areaId, $tipoEquipo, $fechaUltimoMantenimientoBase, $actualizarFechaBase, $priorizarFechaBase, $fechaAdquisicion, $actualizarAdquisicion, $antiguedadDeclarada): bool {
            if ($antiguedadDeclarada !== null) {
                if (!in_array($antiguedadDeclarada,['menor_un_ano','un_ano_o_mas'],true)) throw new \InvalidArgumentException('Antigüedad inválida.');
                DB::table('usuarios')->where('id',$usuarioId)->update(['antiguedad_declarada'=>$antiguedadDeclarada]);
            }
            $usuarioExiste = DB::table('usuarios')
                ->where('id', $usuarioId)
                ->lockForUpdate()->first();

            if (!$usuarioExiste) {
                return false;
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('ti_equipo_asignaciones') && $usuarioExiste->nombre!==$nombre) {
                throw \Illuminate\Validation\ValidationException::withMessages(['nombre'=>'Para cambiar el responsable use Historial / Reasignar equipo y registre la fecha de entrega.']);
            }

            $valores = [
                'nombre' => $nombre,
                'codigo_activo' => $codigoActivo,
                'serial_equipo' => $serialEquipo,
                'tipo_equipo' => $tipoEquipo,
                'area_id' => $areaId,
                'updated_at' => now(),
            ];

            if ($actualizarAdquisicion) {
                $valores['fecha_adquisicion'] = $fechaAdquisicion;
            }

            if ($actualizarFechaBase) {
                $valores['fecha_ultimo_mantenimiento_base'] = $fechaUltimoMantenimientoBase;
            }

            $actualizado = DB::table('usuarios')
                ->where('id', $usuarioId)
                ->limit(1)
                ->update($valores) > 0;

            $historialAjustado = false;
            if ($actualizarFechaBase && $fechaUltimoMantenimientoBase !== null) {
                $historialAjustado = $this->ajustarUltimoMantenimientoReal($usuarioId, $fechaUltimoMantenimientoBase);
            }

            if ($historialAjustado || $actualizarFechaBase || $usuarioExiste->tipo_equipo !== $tipoEquipo) {
                $this->resumenService->sincronizarResumenUsuario($usuarioId, null, $priorizarFechaBase);
            }

            return true;
        });
    }

    public function eliminarUsuarioSeguro(int $usuarioId): array
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('ti_equipo_observaciones') && DB::table('ti_equipo_observaciones')->where('equipo_id', $usuarioId)->exists()) {
            return ['ok'=>false,'mensaje'=>'El equipo conserva observaciones históricas. Usa Desactivar.'];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('ti_equipo_asignaciones') && DB::table('ti_equipo_asignaciones')->where('equipo_id',$usuarioId)->exists()) {
            return ['ok'=>false,'mensaje'=>'El equipo conserva un historial de asignaciones. Usa Desactivar.'];
        }
        $totalMantenimientos = (int) DB::table('mantenimientos')
            ->where('usuario_id', $usuarioId)
            ->count();

        if ($totalMantenimientos > 0) {
            return [
                'ok' => false,
                'mensaje' => 'No se puede eliminar este computador porque tiene mantenimientos asociados. Usa Desactivar.',
            ];
        }

        $eliminado = DB::table('usuarios')
            ->where('id', $usuarioId)
            ->limit(1)
            ->delete();

        if ($eliminado <= 0) {
            return ['ok' => false, 'mensaje' => 'No se encontro el computador para eliminar.'];
        }

        return ['ok' => true, 'mensaje' => 'Computador eliminado correctamente.'];
    }

    public function resolverCodigoActivoPorBusqueda(string $busqueda): array
    {
        $busqueda = trim($busqueda);
        if ($busqueda === '') {
            return ['ok' => false, 'mensaje' => 'Debes escribir el nombre o codigo activo del usuario.'];
        }

        $query = DB::table('usuarios')
            ->select('id', 'nombre', 'codigo_activo', 'estado_usuario')
            ->orderBy('nombre');

        if (ctype_digit($busqueda)) {
            $exacto = (clone $query)
                ->where('codigo_activo', (int) $busqueda)
                ->first();

            if ($exacto) {
                return [
                    'ok' => true,
                    'usuario_id' => (int) $exacto->id,
                    'nombre' => (string) $exacto->nombre,
                    'codigo_activo' => (int) $exacto->codigo_activo,
                ];
            }
        }

        $normalizado = mb_strtolower($busqueda, 'UTF-8');
        $coincidencia = (clone $query)
            ->whereRaw('LOWER(nombre) LIKE ?', ['%' . $normalizado . '%'])
            ->first();

        if (!$coincidencia && !ctype_digit($busqueda)) {
            $coincidencia = (clone $query)
                ->whereRaw('LOWER(nombre) = ?', [$normalizado])
                ->first();
        }

        if (!$coincidencia) {
            return ['ok' => false, 'mensaje' => 'No se encontro un usuario que coincida con la busqueda.'];
        }

        return [
            'ok' => true,
            'usuario_id' => (int) $coincidencia->id,
            'nombre' => (string) $coincidencia->nombre,
            'codigo_activo' => (int) $coincidencia->codigo_activo,
        ];
    }

    public function buscarCoincidenciasConfiguracion(string $busqueda, int $limit = 8): array
    {
        $busqueda = trim($busqueda);
        if ($busqueda === '') {
            return [];
        }

        $limit = max(1, min(15, $limit));
        $normalizado = mb_strtolower($busqueda, 'UTF-8');

        $query = DB::table('usuarios')
            ->select('id', 'nombre', 'codigo_activo', 'estado_usuario')
            ->where(function ($subquery) use ($normalizado, $busqueda): void {
                $subquery->whereRaw('LOWER(nombre) LIKE ?', ['%' . $normalizado . '%']);

                if (ctype_digit($busqueda)) {
                    $subquery->orWhere('codigo_activo', (int) $busqueda);
                    $subquery->orWhereRaw('CAST(codigo_activo AS CHAR) LIKE ?', ['%' . $busqueda . '%']);
                }
            })
            ->orderByRaw('CASE WHEN LOWER(nombre) = ? THEN 0 ELSE 1 END', [$normalizado])
            ->orderByRaw('CASE WHEN LOWER(nombre) LIKE ? THEN 0 ELSE 1 END', [$normalizado . '%'])
            ->orderBy('nombre')
            ->limit($limit)
            ->get();

        return $query->map(static fn ($row) => [
            'usuario_id' => (int) $row->id,
            'nombre' => (string) $row->nombre,
            'codigo_activo' => (int) $row->codigo_activo,
            'estado_usuario' => (int) $row->estado_usuario,
            'activo' => (int) $row->estado_usuario === 1,
        ])->all();
    }

    public function listarTecnicosActivos(): array
    {
        return DB::table('tecnicos')
            ->select('id', 'nombre', 'estado')
            ->where('estado', 1)
            ->orderBy('nombre')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all();
    }

    public function usuarioTieneHistorialReal(int $usuarioId): bool
    {
        return DB::table('mantenimientos')
            ->where('usuario_id', $usuarioId)
            ->whereIn('estado', MantenimientoEstados::estadosVisiblesEnHechos())
            ->exists();
    }

    private function normalizarTipoEquipo(string $tipoEquipo): string
    {
        return $tipoEquipo === 'nuevo' ? 'nuevo' : 'normal';
    }

    private function normalizarFechaBase(?string $fecha): ?string
    {
        $fecha = trim((string) $fecha);

        return $fecha !== '' ? $fecha : null;
    }

    private function obtenerProximaFechaMantenimientoUsuario(int $usuarioId): ?string
    {
        $fecha = DB::table('usuarios')
            ->where('id', $usuarioId)
            ->value('proxima_fecha_mantenimiento');

        $fecha = is_string($fecha) ? trim($fecha) : '';

        return $fecha !== '' ? $fecha : null;
    }

    private function ajustarUltimoMantenimientoReal(int $usuarioId, string $fechaUltimoMantenimientoBase): bool
    {
        $ultimoRealizado = DB::table('mantenimientos')
            ->select('id', 'fecha_programada', 'fecha_ejecucion')
            ->where('usuario_id', $usuarioId)
            ->whereIn('estado', MantenimientoEstados::estadosVisiblesEnHechos())
            ->orderByRaw('COALESCE(fecha_ejecucion, fecha_programada, created_at) DESC')
            ->orderByDesc('id')
            ->first();

        if (!$ultimoRealizado) {
            return false;
        }

        $valores = [
            'fecha_programada' => $fechaUltimoMantenimientoBase,
            'updated_at' => now(),
        ];

        if (trim((string) ($ultimoRealizado->fecha_ejecucion ?? '')) !== '') {
            $valores['fecha_ejecucion'] = $fechaUltimoMantenimientoBase;
        }

        return DB::table('mantenimientos')
            ->where('id', (int) $ultimoRealizado->id)
            ->update($valores) > 0;
    }

}
