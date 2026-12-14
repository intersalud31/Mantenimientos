            <div class="modal-panel modal-panel-estatico" data-maintenance-modal hidden>
                <div class="modal-panel-backdrop" data-maintenance-modal-close></div>
                <div class="modal-panel-dialogo modal-panel-dialogo-operativo" role="dialog" aria-modal="true" aria-labelledby="marcar-hecho-titulo">
                    <div class="modal-panel-cabecera">
                        <div>
                            <h4 id="marcar-hecho-titulo">Marcar como hecho</h4>
                        </div>
                        <button type="button" class="modal-panel-cerrar" data-maintenance-modal-close aria-label="Cerrar ejecución">Cerrar</button>
                    </div>

                    <form method="POST" action="{{ route('sgi.execute') }}" enctype="multipart/form-data" class="maintenance-modal-form" data-sgi-form data-sgi-refresh="#sgi-programmed-list">
                        @csrf
                        <input type="hidden" name="schedule_id" data-maintenance-id-input>
                        <div class="maintenance-modal-grid">
                            @php
                                $fechaEjecucionInicial = old('fecha_ejecucion', \Illuminate\Support\Carbon::today()->toDateString());
                                $fechaEjecucionEtiqueta = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $fechaEjecucionInicial)->format('d/m/Y');
                            @endphp
                            <div class="field maintenance-date-field" data-maintenance-date-field>
                                <label id="fecha_ejecucion_programado_label">Fecha de ejecución</label>
                                <input
                                    type="hidden"
                                    id="fecha_ejecucion_programado"
                                    name="fecha_ejecucion"
                                    value="{{ $fechaEjecucionInicial }}"
                                    data-maintenance-date-input
                                    data-maintenance-date-max="{{ \Illuminate\Support\Carbon::today()->toDateString() }}"
                                    data-maintenance-date-allow-non-business="1"
                                    data-maintenance-date-holidays='@json($festivosCalendario ?? [])'
                                >
                                <button
                                    type="button"
                                    class="maintenance-date-trigger"
                                    data-maintenance-date-trigger
                                    aria-haspopup="dialog"
                                    aria-expanded="false"
                                    aria-controls="maintenance-date-picker"
                                    aria-labelledby="fecha_ejecucion_programado_label"
                                >
                                    <span class="maintenance-date-trigger-text" data-maintenance-date-display>{{ $fechaEjecucionEtiqueta }}</span>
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
                                <p class="field-help">Puedes registrar la fecha real en la que se realizó el mantenimiento.</p>
                            </div>
                            <div class="field">
                                <label>Fecha programada</label>
                                <input type="text" class="input-fecha-programar tabla-programados-columna-fecha" data-maintenance-programmed-date-display readonly>
                            </div>
                            <div class="field">
                                <label for="tecnico_id_programado">Realizado por</label>
                                <input id="tecnico_id_programado" class="maintenance-modal-select" name="performed_by" maxlength="160" required>
                            </div>
                            <div class="field maintenance-modal-full">
                                <label>Observaciones</label>
                                <textarea name="observaciones" rows="4" maxlength="16000"></textarea>
                            </div>
                            <div class="field maintenance-modal-full">
                                <label>Constancia PDF (opcional)</label>
                                <div class="maintenance-upload" data-maintenance-file-dropzone>
                                    <div class="maintenance-upload-stage">
                                        <input
                                            type="file"
                                            id="constancia_pdf_programado"
                                            name="constancia_pdf"
                                            class="maintenance-upload-input"
                                            accept="application/pdf"
                                            data-maintenance-file-input
                                        >
                                        <label class="maintenance-upload-card" for="constancia_pdf_programado">
                                            <span class="maintenance-upload-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                                    <path d="M6 2h8l4 4v16H6z" fill="currentColor" opacity=".16"></path>
                                                    <path d="M14 2v6h6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"></path>
                                                    <path d="M8 12h8M8 16h8M8 8h3" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"></path>
                                                </svg>
                                            </span>
                                            <span class="maintenance-upload-copy">
                                                <strong>Seleccionar constancia en PDF</strong>
                                                <span>Haz clic o arrastra el archivo aquí</span>
                                                <small>Solo PDF.</small>
                                            </span>
                                        </label>
                                    </div>
                                    <div class="maintenance-upload-footer">
                                        <span class="maintenance-upload-name" data-maintenance-file-name>Sin archivo seleccionado</span>
                                        <button type="button" class="btn btn-ghost maintenance-upload-clear" data-maintenance-file-clear>Quitar</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="maintenance-modal-actions">
                            <button class="btn" type="submit">Marcar como hecho</button>
                        </div>
                    </form>
                </div>
            </div>
