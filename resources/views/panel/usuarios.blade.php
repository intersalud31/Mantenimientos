<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inventario de computadores</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.hechos-saas-overrides')
    @include('panel.partials.usuarios-saas-overrides')
</head>
<body class="dashboard-modern">
    @include('panel.partials.topbar-saas', [
        'activeRoute' => 'panel.usuarios',
        'periodoConsulta' => $periodoConsulta ?? null,
        'showModuleContext' => false,
    ])

    @php
        $userAsyncActions = [
            parse_url(route('panel.usuarios.crear'), PHP_URL_PATH),
            parse_url(route('panel.usuarios.actualizar'), PHP_URL_PATH),
            parse_url(route('panel.usuarios.estado'), PHP_URL_PATH),
        ];
    @endphp
    <main class="wrap" data-users-async='@json($userAsyncActions)'>
        <section class="module-header" aria-label="Inventario de computadores">
            <div class="module-header-copy">
                <h1 class="module-header-title">Inventario de computadores</h1>
                <p class="module-header-subtitle">Consulta y administra los computadores, sus responsables, c&oacute;digos de activo, seriales y &aacute;reas de asignaci&oacute;n.</p>
            </div>
        </section>

        @php
            $origenEquipoPresenter = $origenEquipoPresenter ?? app(\App\Services\Legacy\OrigenEquipoPresenter::class);
            $origenEquipoOptions = $origenEquipoOptions ?? $origenEquipoPresenter->options();
            $usuariosObjeto = $usuarios ?? null;

            $usuariosFuente = is_object($usuariosObjeto) && method_exists($usuariosObjeto, 'items')
                ? $usuariosObjeto->items()
                : (is_array($usuariosObjeto) ? $usuariosObjeto : []);

            $sinArea = html_entity_decode('Sin &aacute;rea', ENT_QUOTES, 'UTF-8');
            $usuariosAgrupados = collect($usuariosFuente)
                ->groupBy(function ($fila) use ($sinArea) {
                    $area = trim((string) ($fila['area_nombre'] ?? $sinArea));

                    return $area !== '' ? $area : $sinArea;
                })
                ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);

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
            $busquedaActual = $busqueda ?? '';
            $estadoUsuarioFiltro = isset($estadoUsuarioFiltro) && ($estadoUsuarioFiltro === 0 || $estadoUsuarioFiltro === 1)
                ? (int) $estadoUsuarioFiltro
                : null;
            $placeholderUsuarios = html_entity_decode('Nombre, c&oacute;digo de activo, serial o &aacute;rea', ENT_QUOTES, 'UTF-8');
            $abrirCrearUsuario = old('form_context') === 'crear_usuario';
            $fechaBaseCrear = old('fecha_ultimo_mantenimiento_base', '');
            $tipoEquipoCrear = old('tipo_equipo', 'normal');
            $tipoEquipoEditar = old('tipo_equipo', $usuarioEdicion['tipo_equipo'] ?? 'normal');
            $fechaBaseEditarAlmacenada = trim((string) ($usuarioEdicion['fecha_ultimo_mantenimiento_base'] ?? ''));
            $fechaUltimaResumenEditar = trim((string) ($usuarioEdicion['ultima_fecha_mantenimiento'] ?? ''));
            $fechaMantenimientoEditar = $tipoEquipoEditar === 'normal' && $fechaUltimaResumenEditar !== ''
                ? $fechaUltimaResumenEditar
                : $fechaBaseEditarAlmacenada;
            $fechaBaseEditar = old(
                'fecha_ultimo_mantenimiento_base',
                $fechaMantenimientoEditar
            );
            $etiquetaFechaCrear = $tipoEquipoCrear === 'nuevo'
                ? 'Fecha base del primer mantenimiento'
                : 'Fecha de &uacute;ltimo mantenimiento';
            $etiquetaFechaEditar = $tipoEquipoEditar === 'nuevo'
                ? 'Fecha base del primer mantenimiento'
                : 'Fecha de &uacute;ltimo mantenimiento';
            $formatearFechaControl = static function (?string $valor): string {
                $valor = trim((string) $valor);

                if ($valor === '') {
                    return 'Selecciona una fecha';
                }

                try {
                    return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $valor)->format('d/m/Y');
                } catch (\Throwable) {
                    return $valor;
                }
            };
        @endphp

        @if (session('panel_message'))
            <section class="card">
                <div class="notice">{{ session('panel_message') }}</div>
            </section>
        @endif

        @if (session('panel_error'))
            <section class="card">
                <div class="notice error">{{ session('panel_error') }}</div>
            </section>
        @endif

        <section class="card users-module-shell users-module-shell--head">
            <div class="users-toolbar users-toolbar--integrated">
                <div>
                    <h2 class="panel-section-title">Buscar computadores</h2>
                </div>
                <div class="users-toolbar-actions">
                    <button class="btn btn-primary" type="button" data-user-create-open>+ Registrar computador</button>
                </div>
            </div>

            <x-panel.live-search
                action="{{ route('panel.usuarios') }}"
                name="q_usuarios"
                placeholder="{{ $placeholderUsuarios }}"
                value="{{ $busquedaActual }}"
                target="#usuarios-listado"
                debounce="500"
                loading-label="Buscando..."
            >
                <x-slot:hidden>
                    <label class="panel-filter-field" for="assignment-filter"><span>Asignación</span>
                        <select id="assignment-filter" name="asignacion" data-panel-filter-live-field>
                            <option value="">Todos</option>
                            <option value="asignado" @selected(($asignacionFiltro ?? '')==='asignado')>Asignados</option>
                            <option value="disponible" @selected(($asignacionFiltro ?? '')==='disponible')>Disponibles</option>
                        </select>
                    </label>
                    @if ($estadoUsuarioFiltro !== null)
                        <input type="hidden" name="estado_usuario" value="{{ $estadoUsuarioFiltro }}">
                    @endif
                </x-slot:hidden>
            </x-panel.live-search>
        </section>

        <div class="user-modal-shell" data-user-create-modal @if($abrirCrearUsuario) aria-hidden="false" @else hidden aria-hidden="true" @endif>
            <div class="user-modal-backdrop" data-user-create-close></div>
            <div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="crear-usuario-title" tabindex="-1">
                <div class="user-modal-header">
                    <div>
                        <h2 id="crear-usuario-title" class="panel-section-title-lg">Registrar computador</h2>
                    </div>
                    <button type="button" class="btn btn-ghost" data-user-create-close>Cerrar</button>
                </div>

                <form method="POST" action="{{ route('panel.usuarios.crear') }}">
                    @csrf
                    <input type="hidden" name="filtro_q_usuarios" value="{{ $busquedaActual }}">
                    <input type="hidden" name="return_url" value="{{ request()->fullUrl() }}">
                    <input type="hidden" name="form_context" value="crear_usuario">

                    <div class="user-modal-grid">
                        <label>
                            <span>Responsable actual</span>
                            <input id="nombre" name="nombre" value="{{ old('nombre') }}" @error('nombre') aria-invalid="true" @enderror required>
                            @error('nombre')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        <label>
                            <span>C&oacute;digo de activo</span>
                            <input id="codigo_activo" name="codigo_activo" type="number" min="1" value="{{ old('codigo_activo') }}" @error('codigo_activo') aria-invalid="true" @enderror required>
                            @error('codigo_activo')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        <label>
                            <span>Serial</span>
                            <input id="serial_equipo" name="serial_equipo" value="{{ old('serial_equipo') }}" style="text-transform: uppercase;" autocapitalize="characters" spellcheck="false" @error('serial_equipo') aria-invalid="true" @enderror required>
                            @error('serial_equipo')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        <label>
                            <span>&Aacute;rea</span>
                            <select id="area_id_create" name="area_id" @error('area_id') aria-invalid="true" @enderror>
                                <option value="">Sin &aacute;rea</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area['id'] }}" @selected((int) old('area_id') === (int) $area['id'])>{{ $presentarTexto($area['nombre']) }}</option>
                                @endforeach
                            </select>
                            @error('area_id')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="field-wide">
                            <span>Regla de mantenimiento</span>
                            <select id="tipo_equipo" name="tipo_equipo" data-user-equipo-type-select @error('tipo_equipo') aria-invalid="true" @enderror>
                                @foreach ($origenEquipoOptions as $origenEquipoOption)
                                    <option value="{{ $origenEquipoOption['value'] }}" @selected(old('tipo_equipo', 'normal') === $origenEquipoOption['value'])>{{ $origenEquipoOption['label'] }}</option>
                                @endforeach
                            </select>
                            @error('tipo_equipo')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="field-wide">
                            <span>Fecha de adquisición</span>
                            <input type="date" name="fecha_adquisicion" value="{{ old('fecha_adquisicion') }}" aria-describedby="adquisicion-ayuda" max="{{ now('America/Bogota')->format('Y-m-d') }}">
                            <span id="adquisicion-ayuda" class="muted">Obligatoria para registrar una adquisición posterior. En inventario base puede quedar sin registrar.</span>
                            @error('fecha_adquisicion')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        <div class="field-wide user-maintenance-base-field maintenance-date-field" data-user-last-maintenance-field data-maintenance-date-field aria-hidden="false">
                            <label
                                for="fecha_ultimo_mantenimiento_base_crear"
                                data-user-last-maintenance-label
                                data-label-normal="Fecha de &uacute;ltimo mantenimiento"
                                data-label-nuevo="Fecha base del primer mantenimiento"
                            >{!! $etiquetaFechaCrear !!}</label>
                            <input
                                type="hidden"
                                id="fecha_ultimo_mantenimiento_base_crear"
                                name="fecha_ultimo_mantenimiento_base"
                                value="{{ $fechaBaseCrear }}"
                                data-user-last-maintenance-input
                                data-maintenance-date-input
                                @error('fecha_ultimo_mantenimiento_base') aria-invalid="true" @enderror
                            >
                            <button
                                type="button"
                                class="maintenance-date-trigger"
                                data-maintenance-date-trigger
                                aria-haspopup="dialog"
                                aria-expanded="false"
                                aria-controls="maintenance-date-picker-crear"
                                aria-labelledby="fecha_ultimo_mantenimiento_base_crear"
                            >
                                <span class="maintenance-date-trigger-text" data-maintenance-date-display>{{ $formatearFechaControl($fechaBaseCrear) }}</span>
                                <span class="maintenance-date-trigger-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                        <path d="M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path>
                                    </svg>
                                </span>
                            </button>
                            <div class="maintenance-date-picker" id="maintenance-date-picker-crear" data-maintenance-date-picker hidden>
                                <div class="maintenance-date-picker-header">
                                    <button type="button" class="maintenance-date-picker-nav" data-maintenance-date-prev aria-label="Mes anterior">&lsaquo;</button>
                                    <div class="maintenance-date-picker-title-block">
                                        <div class="maintenance-date-picker-title" data-maintenance-date-month></div>
                                        <label class="maintenance-date-picker-year-label" for="maintenance-date-year-crear">Año</label>
                                        <select id="maintenance-date-year-crear" class="maintenance-date-picker-year" data-maintenance-date-year></select>
                                    </div>
                                    <button type="button" class="maintenance-date-picker-nav" data-maintenance-date-next aria-label="Mes siguiente">&rsaquo;</button>
                                </div>
                                <div class="maintenance-date-picker-weekdays" aria-hidden="true">
                                    <span>L</span>
                                    <span>M</span>
                                    <span>X</span>
                                    <span>J</span>
                                    <span>V</span>
                                    <span>S</span>
                                    <span>D</span>
                                </div>
                                <div class="maintenance-date-picker-grid" data-maintenance-date-grid></div>
                                <div class="maintenance-date-picker-footer">
                                    <button type="button" class="btn btn-ghost maintenance-date-picker-today" data-maintenance-date-today>Hoy</button>
                                    <button type="button" class="btn btn-ghost maintenance-date-picker-close" data-maintenance-date-close>Listo</button>
                                </div>
                            </div>
                            @error('fecha_ultimo_mantenimiento_base')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field-actions">
                            <button class="btn btn-primary" type="submit">Registrar computador</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if ($usuarioEdicion)
            <div
                class="user-modal-shell"
                data-user-edit-modal
                data-modal-close-url="{{ route('panel.usuarios', ['q_usuarios' => $busquedaActual]) }}"
                aria-hidden="false"
            >
                <div class="user-modal-backdrop" data-user-edit-close></div>
                <div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="editar-usuario-title" tabindex="-1">
                    <div class="user-modal-header">
                        <div>
                            <h2 id="editar-usuario-title" class="panel-section-title-lg">Editar registro del computador</h2>
                        </div>
                        <button type="button" class="btn btn-ghost" data-user-edit-close>Cerrar</button>
                    </div>

                    <form method="POST" action="{{ route('panel.usuarios.actualizar') }}">
                        @csrf
                        <input type="hidden" name="usuario_id" value="{{ $usuarioEdicion['id'] }}">
                        <input type="hidden" name="filtro_q_usuarios" value="{{ $busquedaActual }}">
                        <input type="hidden" name="return_url" value="{{ route('panel.usuarios', ['q_usuarios' => $busquedaActual]) }}">
                        <input type="hidden" name="form_context" value="editar_usuario">

                        <div class="user-modal-grid">
                            <label>
                                <span>Responsable actual</span>
                                <input id="editar_nombre" name="nombre" value="{{ $usuarioEdicion['nombre'] }}" readonly required>
                                @error('nombre')<span class="field-error">{{ $message }}</span>@enderror
                            </label>
                            <label>
                                <span>C&oacute;digo de activo</span>
                                <input id="editar_codigo_activo" name="codigo_activo" type="number" min="1" value="{{ old('codigo_activo', $usuarioEdicion['codigo_activo']) }}" @error('codigo_activo') aria-invalid="true" @enderror required>
                                @error('codigo_activo')<span class="field-error">{{ $message }}</span>@enderror
                            </label>
                            <label>
                                <span>Serial</span>
                                <input id="editar_serial_equipo" name="serial_equipo" value="{{ old('serial_equipo', $usuarioEdicion['serial_equipo']) }}" style="text-transform: uppercase;" autocapitalize="characters" spellcheck="false" @error('serial_equipo') aria-invalid="true" @enderror required>
                                @error('serial_equipo')<span class="field-error">{{ $message }}</span>@enderror
                            </label>
                            <label>
                                <span>&Aacute;rea</span>
                                <select id="editar_area_id" name="area_id" @error('area_id') aria-invalid="true" @enderror>
                                    <option value="">Sin &aacute;rea</option>
                                    @foreach ($areas as $area)
                                        <option value="{{ $area['id'] }}" @selected((int) old('area_id', $usuarioEdicion['area_id']) === (int) $area['id'])>
                                            {{ $presentarTexto($area['nombre']) }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('area_id')<span class="field-error">{{ $message }}</span>@enderror
                            </label>
                            <label class="field-wide">
                                <span>Regla de mantenimiento</span>
                                <select id="editar_tipo_equipo" name="tipo_equipo" data-user-equipo-type-select @error('tipo_equipo') aria-invalid="true" @enderror>
                                    @foreach ($origenEquipoOptions as $origenEquipoOption)
                                        <option value="{{ $origenEquipoOption['value'] }}" @selected(old('tipo_equipo', $usuarioEdicion['tipo_equipo']) === $origenEquipoOption['value'])>{{ $origenEquipoOption['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('tipo_equipo')<span class="field-error">{{ $message }}</span>@enderror
                            </label>
                            <label class="field-wide">
                                <span>Fecha de adquisición</span>
                                <input type="date" name="fecha_adquisicion" value="{{ old('fecha_adquisicion', $usuarioEdicion['fecha_adquisicion'] ?? '') }}" max="{{ now('America/Bogota')->format('Y-m-d') }}">
                                <span class="muted">Corregir esta fecha no cambia mantenimientos ni programaciones existentes.</span>
                                @if (($usuarioEdicion['tipo_equipo'] ?? '') === 'nuevo' && !empty($usuarioEdicion['fecha_ultimo_mantenimiento_base']))
                                    <span class="muted">Fecha base histórica conservada: {{ $formatearFechaControl($usuarioEdicion['fecha_ultimo_mantenimiento_base']) }}. Verifica su origen antes de registrarla como adquisición.</span>
                                @endif
                                @error('fecha_adquisicion')<span class="field-error">{{ $message }}</span>@enderror
                            </label>
                            <div class="field-wide user-maintenance-base-field maintenance-date-field" data-user-last-maintenance-field data-maintenance-date-field>
                                <label
                                    for="fecha_ultimo_mantenimiento_base_editar"
                                    data-user-last-maintenance-label
                                    data-label-normal="Fecha de &uacute;ltimo mantenimiento"
                                    data-label-nuevo="Fecha base del primer mantenimiento"
                                >{!! $etiquetaFechaEditar !!}</label>
                                <input
                                    type="hidden"
                                    id="fecha_ultimo_mantenimiento_base_editar"
                                    name="fecha_ultimo_mantenimiento_base"
                                    value="{{ $fechaBaseEditar }}"
                                    data-user-last-maintenance-input
                                    data-maintenance-date-input
                                    @error('fecha_ultimo_mantenimiento_base') aria-invalid="true" @enderror
                                >
                                <button
                                    type="button"
                                    class="maintenance-date-trigger"
                                    data-maintenance-date-trigger
                                    aria-haspopup="dialog"
                                    aria-expanded="false"
                                    aria-controls="maintenance-date-picker-editar"
                                    aria-labelledby="fecha_ultimo_mantenimiento_base_editar"
                                >
                                    <span class="maintenance-date-trigger-text" data-maintenance-date-display>{{ $formatearFechaControl($fechaBaseEditar) }}</span>
                                    <span class="maintenance-date-trigger-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                            <path d="M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path>
                                        </svg>
                                    </span>
                                </button>
                                <div class="maintenance-date-picker" id="maintenance-date-picker-editar" data-maintenance-date-picker hidden>
                                    <div class="maintenance-date-picker-header">
                                        <button type="button" class="maintenance-date-picker-nav" data-maintenance-date-prev aria-label="Mes anterior">&lsaquo;</button>
                                        <div class="maintenance-date-picker-title-block">
                                            <div class="maintenance-date-picker-title" data-maintenance-date-month></div>
                                            <label class="maintenance-date-picker-year-label" for="maintenance-date-year-editar">Año</label>
                                            <select id="maintenance-date-year-editar" class="maintenance-date-picker-year" data-maintenance-date-year></select>
                                        </div>
                                        <button type="button" class="maintenance-date-picker-nav" data-maintenance-date-next aria-label="Mes siguiente">&rsaquo;</button>
                                    </div>
                                    <div class="maintenance-date-picker-weekdays" aria-hidden="true">
                                        <span>L</span>
                                        <span>M</span>
                                        <span>X</span>
                                        <span>J</span>
                                        <span>V</span>
                                        <span>S</span>
                                        <span>D</span>
                                    </div>
                                    <div class="maintenance-date-picker-grid" data-maintenance-date-grid></div>
                                    <div class="maintenance-date-picker-footer">
                                        <button type="button" class="btn btn-ghost maintenance-date-picker-today" data-maintenance-date-today>Hoy</button>
                                        <button type="button" class="btn btn-ghost maintenance-date-picker-close" data-maintenance-date-close>Listo</button>
                                    </div>
                                </div>
                                @error('fecha_ultimo_mantenimiento_base')<span class="field-error">{{ $message }}</span>@enderror
                            </div>
                            <div class="field-actions">
                                <button class="btn btn-primary" type="submit">Guardar cambios</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @include('panel.partials.usuarios-listado')
    </main>
    <script defer src="{{ asset('js/usuarios-async.js') }}?v={{ @filemtime(public_path('js/usuarios-async.js')) ?: time() }}"></script>
</body>
</html>
