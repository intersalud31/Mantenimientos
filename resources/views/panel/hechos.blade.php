<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo ?? 'Mantenimientos realizados' }}</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.hechos-saas-overrides')
    @include('panel.partials.ti-texto-normal')
    <style>
        body.dashboard-modern .maintenance-detail-dialog { box-sizing: border-box; width: min(720px, 100%); padding: 24px; border-radius: 16px; background: #fff; }
        body.dashboard-modern .maintenance-detail-dialog h2 { margin: 0 0 20px; font-size: 1.35rem; }
        body.dashboard-modern .maintenance-detail-dialog .maintenance-modal-grid { gap: 16px; }
        body.dashboard-modern .maintenance-detail-dialog textarea { resize: vertical; }
        body.dashboard-modern .maintenance-detail-file { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        body.dashboard-modern .maintenance-detail-file[hidden] { display: none; }
        body.dashboard-modern .maintenance-detail-file-name { color: #475569; font-size: .9rem; overflow-wrap: anywhere; }
        body.dashboard-modern .maintenance-detail-file-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        @media (max-width: 520px) {
            body.dashboard-modern .maintenance-detail-dialog { padding: 18px; }
            body.dashboard-modern .maintenance-detail-dialog .maintenance-modal-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="dashboard-modern">
@php
    $itemsRealizados = $items ?? [];
    $colspanVacio = 7;
    $periodoConsulta = $periodoConsulta ?? null;
    $periodoQuery = [];
    if (is_array($periodoConsulta)) {
        $periodoQuery = array_filter([
            'anio' => $periodoConsulta['anio'] ?? null,
            'semestre' => $periodoConsulta['semestre'] ?? null,
        ], static fn ($valor) => $valor !== null && $valor !== '');
    }
    $formatearFecha = static function (?string $fecha): string {
        $fecha = trim((string) $fecha);

        if ($fecha === '') {
            return '-';
        }

        try {
            return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $fecha)->format('d/m/Y');
        } catch (\Throwable $e) {
            return $fecha;
        }
    };
    $normalizarTexto = static function (?string $valor): string {
        $valor = trim((string) $valor);

        return $valor !== '' ? $valor : 'No registrado';
    };
@endphp
    @include('panel.partials.topbar-saas', [
        'activeRoute' => 'panel.hechos',
        'periodoConsulta' => $periodoConsulta ?? null,
        'brand' => 'Mantenimientos TI',
        'subbrand' => 'Dashboard administrativo',
        'showModuleContext' => false,
    ])
<main class="wrap">
    <section class="module-header" aria-label="Mantenimientos realizados">
        <div class="module-header-copy">
            <h1 class="module-header-title">Mantenimientos realizados</h1>
            <p class="module-header-subtitle">Historial de mantenimientos realizados durante el periodo seleccionado.</p>
        </div>
    </section>

    <section class="card panel-card">
        <div class="users-module-shell users-module-shell--head">
            <div class="users-toolbar users-toolbar--integrated">
                <div>
                    <h2 class="panel-section-title">Buscar mantenimientos</h2>
                    <p class="muted panel-section-subtitle">Busca por usuario, área o código de activo.</p>
                </div>
            </div>

            <x-panel.live-search
                action="{{ route('panel.hechos') }}"
                name="q_realizados"
                label="Buscar mantenimientos"
                placeholder="Usuario, área o código de activo"
                value="{{ $busqueda ?? '' }}"
                target="#tabla-realizados"
                debounce="500"
                loading-label="Buscando..."
                page-name="realizados_pagina"
                page-value="1"
            >
                <x-slot:hidden>
                    @foreach ($periodoQuery as $clave => $valor)
                        <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
                    @endforeach
                    <input type="hidden" name="realizados_por_pagina" value="{{ $porPagina ?? 10 }}">
                </x-slot:hidden>
            </x-panel.live-search>
        </div>

        @if (session('panel_message'))
            <div class="notice">{{ session('panel_message') }}</div>
        @endif

        @if (session('panel_error'))
            <div class="notice error">{{ session('panel_error') }}</div>
        @endif
    </section>

    <section class="card panel-card">
        <div id="tabla-realizados">
            <div class="panel-card-header">
                <div class="panel-title-block">
                    <h2 class="panel-section-title">Mantenimientos realizados</h2>
                </div>
            </div>

            <div class="panel-table-shell">
                <table class="panel-table ti-tabla-mantenimientos">
                    <thead>
                        <tr>
                            <th>ÁREA / EQUIPO</th>
                            <th>USUARIO</th>
                            <th>ACTIVO</th>
                            <th>FECHA PROGRAMADA</th>
                            <th>FECHA DE EJECUCIÓN</th>
                            <th>TÉCNICO / RESPONSABLE</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($itemsRealizados as $item)
                        @php
                            $rutaEvidencia = trim((string) ($item['evidencia_pdf'] ?? ''));
                            $urlEvidencia = route('panel.evidencia.pdf', [
                                'mantenimientoId' => $item['mantenimiento_id'] ?? 0,
                                'download' => 0,
                                'return_url' => request()->fullUrl() . '#tabla-realizados',
                            ]);
                            $urlDescarga = route('panel.evidencia.pdf', [
                                'mantenimientoId' => $item['mantenimiento_id'] ?? 0,
                                'download' => 1,
                                'return_url' => request()->fullUrl() . '#tabla-realizados',
                            ]);
                            $evidenciaDisponible = (bool) ($item['evidencia_disponible'] ?? false);
                            $nombreArchivoPdf = trim((string) ($item['evidencia_nombre'] ?? ''));
                            $observacionesFila = $normalizarTexto($item['observaciones'] ?? '');
                            $tecnicoFila = $normalizarTexto($item['tecnico_responsable'] ?? '');
                            $fechaProgramada = $formatearFecha((string) ($item['proxima_fecha_programada'] ?? ''));
                            $fechaEjecucion = $formatearFecha((string) ($item['fecha_ejecucion'] ?? ''));
                            $accionesFila = [
                                ['type'=>'link', 'label'=>'Editar mantenimiento', 'href'=>route('panel.hechos.editar', array_merge(['id'=>$item['mantenimiento_id']], request()->only(['q_realizados','realizados_por_pagina','anio','semestre','realizados_pagina'])))],
                                [
                                    'type' => 'button',
                                    'label' => 'Ver detalle',
                                    'attributes' => [
                                        'data-open-detalle-realizado' => true,
                                        'data-detalle-usuario' => $item['nombre'] ?? '',
                                        'data-detalle-area' => $item['area_nombre'] ?? 'SIN ÁREA',
                                        'data-detalle-activo' => $item['codigo_activo'] ?? '',
                                        'data-detalle-fecha-programada' => $fechaProgramada,
                                        'data-detalle-fecha-ejecucion' => $fechaEjecucion,
                                        'data-detalle-tecnico' => $tecnicoFila,
                                        'data-detalle-observaciones' => $observacionesFila !== '' ? $observacionesFila : 'No registrado',
                                        'data-detalle-evidencia-url' => $urlEvidencia,
                                        'data-detalle-evidencia-nombre' => $nombreArchivoPdf !== '' ? $nombreArchivoPdf : 'Sin constancia adjunta',
                                    ],
                                ],
                            ];

                        @endphp
                        <tr>
                            <td data-label="ÁREA / EQUIPO">
                                <span class="texto-principal-tabla ti-texto-normal">{{ \App\Support\TextoVisible::nombreOArea($item['area_nombre'] ?? 'SIN ÁREA', true) }}</span>
                            </td>
                            <td data-label="USUARIO">
                                <span class="texto-principal-tabla ti-texto-normal">{{ \App\Support\TextoVisible::nombreOArea($item['nombre'] ?? '') }}</span>
                                <span class="estado-tabla estado-tabla-exito">Ejecutado</span>
                            </td>
                            <td data-label="ACTIVO">
                                <span class="codigo-activo">{{ $item['codigo_activo'] ?? '-' }}</span>
                            </td>
                            <td data-label="FECHA PROGRAMADA">
                                @if ($fechaProgramada !== '-')
                                    <div>{{ $fechaProgramada }}</div>
                                @else
                                    <div>—</div>
                                @endif
                            </td>
                            <td data-label="FECHA DE EJECUCIÓN">
                                <div>{{ $fechaEjecucion }}</div>
                            </td>
                            <td data-label="TÉCNICO / RESPONSABLE">
                                <span class="texto-principal-tabla">{{ $tecnicoFila }}</span>
                            </td>
                            <td data-label="ACCIONES">
                                <x-panel.action-menu
                                    menu-id="mantenimiento-acciones-{{ $item['mantenimiento_id'] ?? $loop->index }}"
                                    label="Acciones del mantenimiento realizado"
                                    :actions="$accionesFila"
                                />
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $colspanVacio }}" class="panel-table-empty">
                                <div class="estado-vacio">
                                    <span class="estado-vacio-icono">⋆</span>
                                    <div>
                                        <strong>Aún no hay mantenimientos realizados</strong>
                                        <p class="muted">Los mantenimientos marcados como hechos aparecerán aquí automáticamente para trazabilidad y reporte.</p>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @php
                $paginaActual = (int) ($pagina ?? 1);
                $totalPaginasActual = (int) ($totalPaginas ?? 1);
                $porPaginaActual = (int) ($porPagina ?? 10);
                $baseParams = [
                    'q_realizados' => $busqueda ?? '',
                    'realizados_por_pagina' => $porPaginaActual,
                ];
                foreach ($periodoQuery as $clave => $valor) {
                    $baseParams[$clave] = $valor;
                }
            @endphp
            <x-panel.pagination :total="$total ?? 0" :current="$paginaActual" :per-page="$porPaginaActual" :count="count($itemsRealizados)" :last="$totalPaginasActual"
                :previous-url="$paginaActual > 1 ? route('panel.hechos', $baseParams + ['realizados_pagina' => $paginaActual - 1]).'#tabla-realizados' : null"
                :next-url="$paginaActual < $totalPaginasActual ? route('panel.hechos', $baseParams + ['realizados_pagina' => $paginaActual + 1]).'#tabla-realizados' : null"
                label="Paginación de mantenimientos realizados" />
        </div>
    </section>
    <div class="modal-panel modal-panel-estatico" data-detalle-realizado-modal hidden>
        <div class="modal-panel-backdrop" data-close-detalle-realizado></div>
        <div class="modal-panel-dialogo maintenance-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="detalle-realizado-titulo">
            <h2 id="detalle-realizado-titulo">Detalle del mantenimiento</h2>
            <div class="maintenance-modal-grid">
                <div class="field"><label for="detalle-usuario">Usuario</label><input id="detalle-usuario" type="text" data-detalle-modal-usuario readonly></div>
                <div class="field"><label for="detalle-area">Área / equipo</label><input id="detalle-area" type="text" data-detalle-modal-area readonly></div>
                <div class="field"><label for="detalle-activo">Activo</label><input id="detalle-activo" type="text" data-detalle-modal-activo readonly></div>
                <div class="field"><label for="detalle-tecnico">Técnico / responsable</label><input id="detalle-tecnico" type="text" data-detalle-modal-tecnico readonly></div>
                <div class="field"><label for="detalle-programada">Fecha programada</label><input id="detalle-programada" type="text" data-detalle-modal-fecha-programada readonly></div>
                <div class="field"><label for="detalle-ejecucion">Fecha de ejecución</label><input id="detalle-ejecucion" type="text" data-detalle-modal-fecha-ejecucion readonly></div>
                <div class="field maintenance-modal-full"><label for="detalle-observaciones">Observaciones</label><textarea id="detalle-observaciones" rows="4" data-detalle-modal-observaciones readonly></textarea></div>
                <div class="field maintenance-modal-full">
                    <label>Acta PDF</label>
                    <div class="maintenance-detail-file" data-detalle-evidencia-card hidden>
                        <span class="maintenance-detail-file-name" data-detalle-modal-evidencia-nombre></span>
                        <div class="maintenance-detail-file-actions">
                            <a class="btn-link secondary" data-detalle-modal-evidencia-ver href="#" target="_blank" rel="noopener noreferrer">Ver PDF</a>
                            <a class="btn-link secondary" data-detalle-modal-evidencia-descargar href="#">Descargar</a>
                        </div>
                    </div>
                    <div class="maintenance-detail-file-name" data-detalle-evidencia-vacio>Sin acta adjunta.</div>
                </div>
            </div>
            <div class="maintenance-modal-actions">
                <button type="button" class="btn" data-close-detalle-realizado>Cerrar</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.querySelector('[data-detalle-realizado-modal]');
        if (!modal) {
            return;
        }

        const modalUsuario = modal.querySelector('[data-detalle-modal-usuario]');
        const modalArea = modal.querySelector('[data-detalle-modal-area]');
        const modalActivo = modal.querySelector('[data-detalle-modal-activo]');
        const modalTecnico = modal.querySelector('[data-detalle-modal-tecnico]');
        const modalFechaProgramada = modal.querySelector('[data-detalle-modal-fecha-programada]');
        const modalFechaEjecucion = modal.querySelector('[data-detalle-modal-fecha-ejecucion]');
        const modalObservaciones = modal.querySelector('[data-detalle-modal-observaciones]');
        const modalEvidenciaCard = modal.querySelector('[data-detalle-evidencia-card]');
        const modalEvidenciaVacio = modal.querySelector('[data-detalle-evidencia-vacio]');
        const modalEvidenciaNombre = modal.querySelector('[data-detalle-modal-evidencia-nombre]');
        const modalEvidenciaVer = modal.querySelector('[data-detalle-modal-evidencia-ver]');
        const modalEvidenciaDescargar = modal.querySelector('[data-detalle-modal-evidencia-descargar]');

        const normalizarTextoVisible = (valor, { titleCase = false } = {}) => {
            const limpio = String(valor || '').trim();
            if (limpio === '') {
                return limpio;
            }

            if (!titleCase) {
                return limpio;
            }

            const soloLetras = limpio.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '');
            const pareceMayuscula = soloLetras !== '' && soloLetras === soloLetras.toUpperCase();
            const esAcronimo = /^[A-ZÁÉÍÓÚÜÑ0-9]{1,4}$/.test(limpio);

            if (!pareceMayuscula || esAcronimo) {
                return limpio;
            }

            return limpio
                .toLowerCase()
                .replace(/\b([a-záéíóúüñ])/g, (match) => match.toUpperCase());
        };

        const abrirModal = (evento) => {
            const boton = evento.currentTarget;
            const evidenciaUrl = boton.dataset.detalleEvidenciaUrl || '';
            const evidenciaNombre = boton.dataset.detalleEvidenciaNombre || 'Sin constancia adjunta';

            modalUsuario.value = normalizarTextoVisible(boton.dataset.detalleUsuario || 'Sin seleccionar');
            modalArea.value = normalizarTextoVisible(boton.dataset.detalleArea || 'Sin seleccionar', { titleCase: true });
            modalActivo.value = boton.dataset.detalleActivo || 'Sin seleccionar';
            modalTecnico.value = normalizarTextoVisible(boton.dataset.detalleTecnico || 'No registrado', { titleCase: true });
            modalFechaProgramada.value = boton.dataset.detalleFechaProgramada || '';
            modalFechaEjecucion.value = boton.dataset.detalleFechaEjecucion || '';
            modalObservaciones.value = normalizarTextoVisible(boton.dataset.detalleObservaciones || 'No registrado');
            modalEvidenciaNombre.textContent = evidenciaNombre;

            if (evidenciaUrl) {
                modalEvidenciaCard.hidden = false;
                modalEvidenciaVacio.hidden = true;
                modalEvidenciaVer.href = evidenciaUrl;
                modalEvidenciaDescargar.href = evidenciaUrl.replace('download=0', 'download=1');
                modalEvidenciaDescargar.setAttribute('download', evidenciaNombre);
            } else {
                modalEvidenciaCard.hidden = true;
                modalEvidenciaVacio.hidden = false;
                modalEvidenciaVer.href = '#';
                modalEvidenciaDescargar.href = '#';
                modalEvidenciaDescargar.removeAttribute('download');
            }

            modal.hidden = false;
        };

        const cerrarModal = () => {
            modal.hidden = true;
        };

        document.querySelectorAll('[data-open-detalle-realizado]').forEach((boton) => {
            boton.addEventListener('click', abrirModal);
        });

        modal.querySelectorAll('[data-close-detalle-realizado]').forEach((boton) => {
            boton.addEventListener('click', cerrarModal);
        });

        document.addEventListener('keydown', (evento) => {
            if (evento.key === 'Escape' && !modal.hidden) {
                cerrarModal();
            }
        });
    });
    </script>
<dialog id="editar-mantenimiento-dialogo" style="box-sizing:border-box;width:min(720px,95vw);height:min(680px,90vh);padding:0;overflow:hidden;border:1px solid #d9e3f2;border-radius:16px">
    <iframe title="Editar mantenimiento" style="display:block;width:100%;height:100%;border:0"></iframe>
</dialog>
<script>
document.addEventListener('click', function (event) {
    const link = event.target.closest('a[href*="/panel/hechos/"][href*="/editar"]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const dialog = document.getElementById('editar-mantenimiento-dialogo');
    if (!dialog.showModal) return;
    event.preventDefault();
    dialog.querySelector('iframe').src = link.href;
    dialog.showModal();
});
window.addEventListener('message', async function (event) {
    if (event.origin !== location.origin || event.data !== 'mantenimiento-actualizado') return;
    const dialog = document.getElementById('editar-mantenimiento-dialogo');
    if (event.source !== dialog.querySelector('iframe').contentWindow) return;
    dialog.close();
    try {
        const response = await fetch(location.href, {credentials:'same-origin'});
        if (!response.ok) throw new Error();
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updated = page.querySelector('#tabla-realizados');
        if (!updated) throw new Error();
        document.querySelector('#tabla-realizados').innerHTML = updated.innerHTML;
    } catch (_) {
        alert('El cambio se guardo. Actualiza la pagina para ver los datos nuevos.');
    }
});
</script>
</body>
</html>
