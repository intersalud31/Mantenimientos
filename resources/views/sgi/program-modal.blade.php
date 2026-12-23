            <div class="modal-panel modal-panel-estatico" data-maintenance-modal hidden>
                <div class="modal-panel-backdrop" data-maintenance-modal-close></div>
                <div class="modal-panel-dialogo modal-panel-dialogo-operativo" role="dialog" aria-modal="true" aria-labelledby="programar-mantenimiento-titulo">
                    <div class="modal-panel-cabecera">
                        <div>
                            <h4 id="programar-mantenimiento-titulo">Programar mantenimiento</h4>
                        </div>
                        <button type="button" class="modal-panel-cerrar" data-maintenance-modal-close aria-label="Cerrar programación">Cerrar</button>
                    </div>

                    <form method="POST" action="{{ route('sgi.program') }}" class="maintenance-modal-form" data-sgi-form data-sgi-refresh="#sgi-upcoming-list">
                        @csrf
                        <input type="hidden" name="occurrence_token" data-maintenance-id-input>
                        <input type="hidden" name="mes" value="{{ $selectedMonth }}">
                        <input type="hidden" name="q" value="{{ request('q','') }}">
                        <div class="maintenance-modal-grid">
                            @php
                                $fechaProgramadaInicial = old('fecha_programada', \Illuminate\Support\Carbon::today()->toDateString());
                                $fechaProgramadaEtiqueta = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $fechaProgramadaInicial)->format('d/m/Y');
                            @endphp
                            <div class="field maintenance-date-field maintenance-modal-full" data-maintenance-date-field>
                                <label id="fecha_programada_proximos_label">Fecha programada</label>
                                <input
                                    type="hidden"
                                    id="fecha_programada_proximos"
                                    name="fecha_programada"
                                    value="{{ $fechaProgramadaInicial }}"
                                    data-maintenance-date-input
                                    data-maintenance-date-holidays='@json($festivosCalendario ?? [])'
                                    data-maintenance-date-preserve="{{ old('fecha_programada') !== null ? '1' : '0' }}"
                                >
                                <button
                                    type="button"
                                    class="maintenance-date-trigger"
                                    data-maintenance-date-trigger
                                    aria-haspopup="dialog"
                                    aria-expanded="false"
                                    aria-controls="maintenance-date-picker"
                                    aria-labelledby="fecha_programada_proximos_label"
                                >
                                    <span class="maintenance-date-trigger-text" data-maintenance-date-display>{{ $fechaProgramadaEtiqueta }}</span>
                                    <span class="maintenance-date-trigger-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                            <path d="M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path>
                                        </svg>
                                    </span>
                                </button>

                                <div class="maintenance-date-picker" id="maintenance-date-picker" data-maintenance-date-picker hidden>
                                    <div class="maintenance-date-picker-header">
                                        <button type="button" class="maintenance-date-picker-nav" data-maintenance-date-prev aria-label="Mes anterior">&lsaquo;</button>
                                        <div class="maintenance-date-picker-title-block">
                                            <div class="maintenance-date-picker-title" data-maintenance-date-month></div>
                                            <label class="maintenance-date-picker-year-label" for="maintenance-date-year">Año</label>
                                            <select id="maintenance-date-year" class="maintenance-date-picker-year" data-maintenance-date-year></select>
                                        </div>
                                        <button type="button" class="maintenance-date-picker-nav" data-maintenance-date-next aria-label="Mes siguiente">&rsaquo;</button>
                                    </div>

                                    <div class="maintenance-date-picker-weekdays" aria-hidden="true">
                                        <span>Lun</span>
                                        <span>Mar</span>
                                        <span>Mié</span>
                                        <span>Jue</span>
                                        <span>Vie</span>
                                        <span>Sáb</span>
                                        <span>Dom</span>
                                    </div>

                                    <div class="maintenance-date-picker-grid" data-maintenance-date-grid></div>

                                    <div class="maintenance-date-picker-footer">
                                        <button type="button" class="btn btn-ghost maintenance-date-picker-today" data-maintenance-date-today>Hoy</button>
                                        <button type="button" class="btn btn-ghost maintenance-date-picker-close" data-maintenance-date-close>Listo</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="maintenance-modal-actions">
                            <button class="btn" type="submit">Programar</button>
                        </div>
                    </form>
                </div>
            </div>
