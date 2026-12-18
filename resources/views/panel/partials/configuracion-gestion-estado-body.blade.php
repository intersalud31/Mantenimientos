@php
    $busquedaUsuario = trim((string) ($busquedaUsuario ?? ''));
    $estadoDestinoSeleccionado = trim((string) old('estado_destino', $estadoDestino ?? ''));
    $usuarioResueltoNombre = trim((string) ($usuarioResuelto['nombre'] ?? ''));
    $usuarioResueltoCodigo = (int) ($usuarioResuelto['codigo_activo'] ?? 0);
    $usuarioConfirmado = $usuarioResueltoNombre !== '' && $usuarioResueltoCodigo > 0;
    $estadoActual = is_array($reversionAnalisis ?? null) ? ($reversionAnalisis['estado_actual']['valor'] ?? null) : null;
    $estadoActualEtiqueta = is_array($reversionAnalisis ?? null) ? ($reversionAnalisis['estado_actual']['etiqueta'] ?? 'Sin estado') : 'Sin estado';
    $estadoActualEtiqueta=['no_programado'=>'Pendiente por programar','programado'=>'Programado','ejecutado'=>'Realizado'][$estadoActual] ?? $estadoActualEtiqueta;
    $periodoActualEtiqueta = is_array($reversionAnalisis ?? null) ? ($reversionAnalisis['periodo']['etiqueta'] ?? '') : '';
    $destinos = collect($reversionAnalisis['destinos'] ?? [])->filter(fn ($d)=>$d['seleccionable'] ?? false);
    $requiereProgramacion = in_array($estadoDestinoSeleccionado, ['programado', 'ejecutado'], true);
    $requiereEjecucion = $estadoDestinoSeleccionado === 'ejecutado';
    $tecnicosActivos = collect($tecnicos ?? []);
    $configSearchState = (string) ($configSearchState ?? 'initial');
    $configSearchMatches = collect($configSearchMatches ?? []);
    $fechaEjecucionInicial = old('fecha_ejecucion', \Illuminate\Support\Carbon::today()->toDateString());
    $fechaEjecucionEtiqueta = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $fechaEjecucionInicial)->format('d/m/Y');
    $estadoActualClase = match ($estadoActual) {
        'ejecutado' => 'estado-tabla estado-tabla-exito',
        'programado' => 'estado-tabla estado-tabla-info',
        default => 'estado-tabla estado-tabla-alerta',
    };
@endphp

<div id="configuracion-reversion-body" data-config-search-body>
    @if ($configSearchState === 'multiple' && $configSearchMatches->isNotEmpty())
        <div class="config-empty-callout">
            <strong>Selecciona un equipo.</strong>
        </div>

        <div class="state-management-search-results" role="listbox" aria-label="Equipos encontrados">
            @foreach ($configSearchMatches as $coincidencia)
                <button
                    class="state-management-search-option"
                    type="button"
                    role="option"
                    data-config-search-option
                    data-codigo-activo="{{ (int) ($coincidencia['codigo_activo'] ?? 0) }}"
                    data-busqueda-label="{{ $coincidencia['nombre'] ?? '' }}"
                >
                    <span class="state-management-search-option-main">
                        <span class="state-management-search-option-title">{{ $coincidencia['nombre'] ?? 'Usuario' }}</span>
                        <span class="state-management-search-option-meta">Código activo {{ (int) ($coincidencia['codigo_activo'] ?? 0) }}</span>
                    </span>
                    <span class="{{ !empty($coincidencia['activo']) ? 'chip chip--neutral' : 'estado-tabla estado-tabla-neutral' }}">
                        {{ !empty($coincidencia['activo']) ? 'Activo' : 'Inactivo' }}
                    </span>
                </button>
            @endforeach
        </div>
    @elseif ($busquedaUsuario === '' && !$usuarioConfirmado)
        <div class="config-empty-callout">
            <strong>Busca un equipo para comenzar.</strong>
        </div>
    @elseif (!$usuarioConfirmado)
        <div class="config-empty-callout">
            <strong>No se encontraron equipos.</strong>
            <p class="muted">Revisa el nombre o el código activo e inténtalo de nuevo.</p>
        </div>
    @else
        <section class="state-management-shell" aria-label="Gestión de estados">
            <section class="state-management-summary" aria-label="Equipo seleccionado">
                <div class="state-management-summary-main">
                    <p class="state-management-summary-label">Responsable actual</p>
                    <h3>{{ $usuarioResueltoNombre }}</h3>
                    <p class="state-management-summary-intro">Revisa el estado vigente del equipo antes de preparar cualquier transición.</p>
                </div>
                <div class="state-management-summary-meta-list">
                    <div class="state-management-summary-meta">
                        <p class="state-management-summary-label">Código activo</p>
                        <p class="state-management-summary-value">{{ $usuarioResueltoCodigo }}</p>
                        <span class="sr-only">Código activo {{ $usuarioResueltoCodigo }}</span>
                    </div>
                    <div class="state-management-summary-meta">
                        <p class="state-management-summary-label">Periodo vigente</p>
                        <p class="state-management-summary-value">{{ $periodoActualEtiqueta !== '' ? $periodoActualEtiqueta : 'Actual' }}</p>
                    </div>
                            <div class="state-management-summary-meta">
                                <p class="state-management-summary-label">Estado actual</p>
                                <span class="sr-only">Estado actual:</span>
                                <div class="state-management-status">
                                    <span class="{{ $estadoActualClase }}">{{ $estadoActualEtiqueta }}</span>
                                </div>
                    </div>
                </div>
            </section>

            <form method="POST" action="{{ route('panel.configuracion.preview') }}" enctype="multipart/form-data" class="config-revert-form">
                @csrf
                <input type="hidden" name="return_url" value="">
                <input type="hidden" name="busqueda_usuario" value="{{ $busquedaUsuario }}">
                <input type="hidden" name="codigo_activo" value="{{ $usuarioResueltoCodigo }}">

                <fieldset class="state-management-options" aria-label="Estados disponibles">
                    <legend class="panel-fieldset-title">Cambiar estado del mantenimiento</legend>
                    @if($destinos->isEmpty())<p class="muted">Este equipo no tiene cambios de estado disponibles en el periodo vigente.</p>@endif
                    @foreach ($destinos as $destino)
                        @php
                            $valorDestino = (string) ($destino['estado_destino'] ?? '');
                            $esActual = (bool) ($destino['es_estado_actual'] ?? false);
                            $seleccionado = $estadoDestinoSeleccionado === $valorDestino;
                            $optionClasses = 'state-management-option';

                            if ($seleccionado) {
                                $optionClasses .= ' state-management-option--selected';
                            }

                            if ($esActual) {
                                $optionClasses .= ' state-management-option--current';
                            }
                        @endphp
                        <label class="{{ $optionClasses }}">
                            <input
                                class="state-management-radio"
                                type="radio"
                                name="estado_destino"
                                value="{{ $valorDestino }}" required
                                {{ $seleccionado ? 'checked' : '' }}
                                {{ $esActual ? 'disabled' : '' }}
                            >
                            <span class="state-management-content">
                                <span class="state-management-title">{{ ['no_programado'=>'Pendiente por programar','programado'=>'Programado','ejecutado'=>'Realizado'][$valorDestino] ?? 'Estado' }}</span>
                                <span class="state-management-description">{{ match($estadoActual.'->'.$valorDestino) {
                                    'no_programado->programado'=>'Asigna una fecha al mantenimiento pendiente.',
                                    'no_programado->ejecutado'=>'Programa y registra la ejecución; prepara el siguiente ciclo.',
                                    'programado->no_programado'=>'Devuelve el mantenimiento a pendientes por programar.',
                                    'programado->ejecutado'=>'Registra la ejecución y prepara el siguiente ciclo.',
                                    'ejecutado->programado'=>'Revierte la ejecución y elimina solo el pendiente automático relacionado del siguiente ciclo.',
                                    'ejecutado->no_programado'=>'Revierte la ejecución, devuelve el mantenimiento a pendientes y elimina solo el pendiente automático relacionado.',
                                    default=>''
                                } }}</span>
                                @if (!empty($destino['motivo_bloqueo']) && !$seleccionado && $esActual)
                                    <span class="field-error">{{ $destino['motivo_bloqueo'] }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>

                <div class="state-management-fields">
                    @if ($estadoActual === 'no_programado')<div data-state-fields="programacion" @if(!$requiereProgramacion) hidden @endif>
                        <div class="field">
                            <label for="fecha_programada">Fecha programada</label>
                            <input id="fecha_programada" type="date" name="fecha_programada" value="{{ old('fecha_programada') }}" required>
                            @error('fecha_programada')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>@endif

                    <div data-state-fields="ejecucion" @if(!$requiereEjecucion) hidden @endif>
                        <div class="field">
                            <label for="fecha_ejecucion">Fecha de ejecución</label>
                            <input id="fecha_ejecucion" type="date" name="fecha_ejecucion" value="{{ $fechaEjecucionInicial }}" max="{{ \Illuminate\Support\Carbon::today()->toDateString() }}" required>
                            @error('fecha_ejecucion')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="tecnico_id">Realizado por</label>
                            <select id="tecnico_id" name="tecnico_id" required>
                                <option value="">Selecciona una persona</option>
                                @foreach ($tecnicosActivos as $tecnico)
                                    <option value="{{ $tecnico['id'] ?? '' }}" {{ (string) old('tecnico_id') === (string) ($tecnico['id'] ?? '') ? 'selected' : '' }}>
                                        {{ $tecnico['nombre'] ?? 'Persona' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('tecnico_id')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="field maintenance-modal-full">
                            <label for="observaciones">Observaciones</label>
                            <textarea id="observaciones" name="observaciones" rows="3" placeholder="Detalle técnico o contexto adicional">{{ old('observaciones') }}</textarea>
                            @error('observaciones')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="field maintenance-modal-full">
                            <label for="constancia_pdf_directa">Constancia PDF</label>
                            <input id="constancia_pdf_directa" type="file" name="constancia_pdf" accept="application/pdf" required>
                            @error('constancia_pdf')
                                <span class="field-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    <div class="field-actions state-management-actions">
                        <button class="btn btn-primary" type="submit" @disabled($destinos->isEmpty() || $estadoDestinoSeleccionado === '')>Cambiar estado</button>
                    </div>
                </div>
            </form>

        </section>
    @endif
    @if(!$usuarioConfirmado)
        <section class="card panel-card" style="margin-top:16px"><h2 class="panel-section-title">Cambiar estado del mantenimiento</h2><div class="state-management-actions"><button class="btn btn-primary" type="button" disabled>Cambiar estado</button></div></section>
    @endif
</div>
