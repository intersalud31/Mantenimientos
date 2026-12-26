@php
    $origenEquipoPresenter = $origenEquipoPresenter ?? app(\App\Services\Legacy\OrigenEquipoPresenter::class);
    $usuariosObjeto = $usuarios ?? null;
    $usuariosFuente = is_object($usuariosObjeto) && method_exists($usuariosObjeto, 'items')
        ? $usuariosObjeto->items()
        : (is_array($usuariosObjeto) ? $usuariosObjeto : []);

    $sinArea = html_entity_decode('Sin &aacute;rea', ENT_QUOTES, 'UTF-8');
    $usuariosAgrupados = collect($usuariosFuente)->filter(fn ($fila) => (int) ($fila['estado_usuario'] ?? 1) === 1)
        ->groupBy(function ($fila) use ($sinArea) {
            $area = trim((string) ($fila['area_nombre'] ?? $sinArea));

            return $area !== '' ? $area : $sinArea;
        })
        ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
    $desactivados = collect($usuariosFuente)->filter(fn ($fila) => (int) ($fila['estado_usuario'] ?? 1) === 0)
        ->sortBy(fn ($fila) => mb_strtolower((string) ($fila['nombre'] ?? ''), 'UTF-8'))->values();
    if ($desactivados->isNotEmpty()) $usuariosAgrupados->put('Desactivados', $desactivados);

    $presentarTexto = static function (?string $valor): string {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return '-';
        }

        if (preg_match('/^[A-Z0-9\s]+$/u', $valor) && mb_strlen($valor, 'UTF-8') <= 5) {
            return $valor;
        }

        return mb_convert_case(mb_strtolower($valor, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    };

    $totalUsuarios = is_object($usuariosObjeto) && method_exists($usuariosObjeto, 'total')
        ? (int) $usuariosObjeto->total()
        : count($usuariosFuente);

    $editarId = (int) ($usuarioEdicion['id'] ?? 0);
    $numeroFila = is_object($usuariosObjeto) && method_exists($usuariosObjeto, 'firstItem')
        ? (int) ($usuariosObjeto->firstItem() ?? 1) - 1 : 0;
    $busquedaActual = $busqueda ?? '';
    $estadoUsuarioFiltro = $estadoUsuarioSeleccion ?? '1';
@endphp

<section class="card users-module-shell users-module-shell--table" id="usuarios-listado" data-panel-filter-live-target>
    <div class="panel-card-header panel-topline-spaced">
        <div class="panel-title-block">
            <h2 class="panel-section-title">Computadores por &aacute;rea</h2>
            <p class="muted panel-section-subtitle">{{ $totalUsuarios }} registro(s)</p>
        </div>
    </div>

    <div class="tabla-premium-wrap">
        <table class="tabla-premium user-table">
            <thead>
                <tr>
                    <th scope="col" class="table-row-number">N.º</th>
                    <th>Responsable</th>
                    <th>C&oacute;digo de activo</th>
                    <th>Serial</th>
                    <th>&Aacute;rea</th>
                    <th>Asignación</th>
                    <th class="equipment-age-column">Antigüedad del equipo</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            @forelse ($usuariosAgrupados as $areaNombre => $grupoUsuarios)
                <tbody class="users-group-shell" data-users-group-shell data-open="true">
                    @php $grupoCount = count($grupoUsuarios); @endphp
                    <tr class="group-row">
                        <td colspan="8">
                            <button type="button" class="users-group-toggle" data-users-group-toggle aria-expanded="true">
                                <span class="users-group-toggle-main">
                                    <span class="users-group-caret"></span>
                                    <span>
                                        <h3 class="users-group-title">{{ $presentarTexto($areaNombre) }}</h3>
                                        <span class="users-group-count">{{ $grupoCount }} computador(es)</span>
                                    </span>
                                </span>
                            </button>
                        </td>
                    </tr>
                        @foreach ($grupoUsuarios as $fila)
                        @php
                            $tipoEquipo = (string) ($fila['tipo_equipo'] ?? 'normal');
                            $areaFila = $presentarTexto($fila['area_nombre'] ?? $sinArea);
                            $nombreFila = !empty($fila['disponible']) ? 'Sin asignar' : $presentarTexto($fila['nombre'] ?? '');
                            $codigoFila = (string) ($fila['codigo_activo'] ?? '');
                            $serialFila = trim((string) ($fila['serial_equipo'] ?? ''));
                            $serialFila = $serialFila !== '' ? $serialFila : '-';
                            $accionesFila = [
                                [
                                    'type' => 'link',
                                    'label' => 'Ver ficha del equipo',
                                    'href' => route('panel.equipo.observaciones', ['id'=>$fila['id']] + request()->only('page','area_id','q_usuarios','estado_usuario','asignacion')),
                                ],
                                [
                                    'type' => 'link',
                                    'label' => 'Editar equipo',
                                    'href' => route('panel.usuarios', array_filter([
                                        'q_usuarios' => $busquedaActual,
                                        'asignacion' => request('asignacion'),
                                        'editar_usuario_id' => $fila['id'],
                                        'estado_usuario' => $estadoUsuarioFiltro,
                                    ], static fn ($valor) => $valor !== null && $valor !== '')),
                                ],
                            ];
                        @endphp
                        @can('manage-equipment-state')
                            @php
                                $activo = (int) ($fila['estado_usuario'] ?? 1) === 1;
                                $accionEstado = $activo ? 'Desactivar equipo' : 'Activar equipo';
                                $accionesFila[] = [
                                    'type' => 'form',
                                    'label' => $accionEstado,
                                    'action' => route('panel.usuarios.estado'),
                                    'variant' => $activo ? 'danger' : '',
                                    'confirm' => '¿Confirmas '.($activo ? 'desactivar' : 'activar').' el equipo con código de activo '.$codigoFila.'? Se conservarán su responsable, asignaciones y mantenimientos.',
                                    'fields' => [
                                        'usuario_id' => $fila['id'],
                                        'nuevo_estado' => $activo ? 0 : 1,
                                        'estado_esperado' => $activo ? 1 : 0,
                                        'confirmar_estado' => 1,
                                        'q_usuarios' => $busquedaActual,
                                        'asignacion' => request('asignacion'),
                                        'estado_usuario' => $estadoUsuarioFiltro,
                                    ],
                                ];
                            @endphp
                        @endcan
                        <tr class="user-record">
                            <td class="table-row-number">{{ ++$numeroFila }}</td>
                            <td>
                                <span class="user-row-name">{{ $nombreFila }}</span>
                                @if ((int) ($fila['estado_usuario'] ?? 1) === 0)<span class="estado-tabla estado-tabla-info">Inactivo</span>@endif
                            </td>
                            <td>{{ $codigoFila }}</td>
                            <td>{{ $serialFila }}</td>
                            <td><span class="user-badge-area">{{ $areaFila }}</span></td>
                            <td><span class="estado-tabla {{ !empty($fila['disponible']) ? 'estado-tabla-exito' : 'estado-tabla-info' }}">{{ !empty($fila['disponible']) ? 'Disponible' : 'Asignado' }}</span></td>
                            <td class="equipment-age-column">
                                <span class="user-badge-type user-badge-type--{{ $origenEquipoPresenter->badgeVariant($tipoEquipo) }}">{{ app(\App\Services\Legacy\AntiguedadEquipo::class)->label($fila['fecha_adquisicion'] ?? null, $fila['antiguedad_declarada'] ?? null) }}</span>
                            </td>
                            <td>
                                <x-panel.action-menu
                                    menu-id="usuario-acciones-{{ $fila['id'] }}"
                                    label="Acciones de {{ $nombreFila }}"
                                    :actions="$accionesFila"
                                />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody>
                    <tr>
                        <td colspan="8" class="muted panel-table-empty">No hay computadores para mostrar.</td>
                    </tr>
                </tbody>
            @endforelse
        </table>
    </div>

    @if (is_object($usuariosObjeto) && method_exists($usuariosObjeto, 'links'))
        @php
            $usuariosObjeto->appends(array_filter([
                'q_usuarios' => $busquedaActual,
                'asignacion' => request('asignacion'),
                'editar_usuario_id' => $editarId ?: null,
                'estado_usuario' => $estadoUsuarioFiltro,
            ], static fn ($valor) => $valor !== null && $valor !== ''));
        @endphp
        <x-panel.pagination :paginator="$usuariosObjeto" label="Paginación de computadores" />
    @endif
</section>
