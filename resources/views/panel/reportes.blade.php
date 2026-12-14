<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.hechos-saas-overrides')
    @include('panel.partials.reportes-styles')
</head>
<body class="dashboard-modern">
    @include('panel.partials.topbar-saas', [
        'activeRoute' => 'panel.reportes',
        'periodoConsulta' => $periodoConsulta ?? null,
        'brand' => 'Mantenimientos TI',
        'subbrand' => 'Dashboard administrativo',
        'showSearch' => false,
        'showModuleContext' => false,
    ])

    @php
        $anioSeleccionado = (int) (($periodoConsulta['anio'] ?? request('anio')) ?: now()->year);
        $semestreSeleccionado = (int) (($periodoConsulta['semestre'] ?? request('semestre')) ?: ((int) now()->format('n') <= 6 ? 1 : 2));
        $faseNombre = trim((string) ($resumenSemestral['fase_nombre'] ?? ($semestreSeleccionado === 1 ? 'Primer semestre' : 'Segundo semestre')));
        $anioResumen = (int) ($resumenSemestral['anio'] ?? $anioSeleccionado);
        $periodoVisible = trim($faseNombre . ' de ' . $anioResumen);
        $cumplimiento = (int) ($resumenSemestral['indice_cumplimiento'] ?? 0);
        $cumplimientoVisual = max(0, min(100, $cumplimiento));
        $formatearFecha = static function (?string $valor): string {
            $valor = trim((string) $valor);

            if ($valor === '') {
                return 'Sin fecha';
            }

            try {
                return str_replace('.', '', \Illuminate\Support\Carbon::parse($valor)->locale('es')->translatedFormat('j M Y'));
            } catch (\Throwable) {
                return $valor;
            }
        };
        $inicioVisible = $formatearFecha($resumenSemestral['inicio'] ?? '');
        $finVisible = $formatearFecha($resumenSemestral['fin'] ?? '');
        $rangoVisible = $inicioVisible !== 'Sin fecha' && $finVisible !== 'Sin fecha'
            ? $inicioVisible . ' a ' . $finVisible
            : trim($inicioVisible . ' ' . $finVisible);
        $formatearNumero = static function ($valor): string {
            return number_format((int) $valor, 0, ',', '.');
        };
        $tipoActividad = static function (?string $valor): array {
            $valor = trim((string) $valor);
            $clave = mb_strtolower($valor, 'UTF-8');

            return match ($clave) {
                'programado' => ['label' => 'Programado', 'class' => 'estado-tabla-info'],
                'realizado', 'ejecutado' => ['label' => 'Ejecutado', 'class' => 'estado-tabla-exito'],
                default => ['label' => $valor !== '' ? mb_convert_case($valor, MB_CASE_TITLE, 'UTF-8') : 'Actividad', 'class' => 'estado-tabla-neutral'],
            };
        };
        $graficoDistribucion = [
            [
                'label' => 'Ejecutados',
                'value' => (int) ($resumenSemestral['total_realizados'] ?? 0),
                'href' => route('panel.hechos', $periodoQuery),
                'color' => '#059669',
                'description' => 'Mantenimientos completados dentro del semestre consultado.',
            ],
            [
                'label' => 'Programados',
                'value' => (int) ($resumenSemestral['total_programados'] ?? 0),
                'href' => route('panel.programados', $periodoQuery),
                'color' => '#2563eb',
                'description' => 'Mantenimientos ya agendados y aún vigentes.',
            ],
            [
                'label' => 'Pendientes',
                'value' => (int) ($resumenSemestral['total_pendientes'] ?? 0),
                'href' => route('panel.reportes.pendientes', $periodoQuery),
                'color' => '#d97706',
                'description' => 'Mantenimientos aún sin ejecutar durante el periodo.',
            ],
            [
                'label' => 'No exigibles',
                'value' => (int) ($resumenSemestral['total_no_exigibles'] ?? 0),
                'href' => route('panel.reportes.equipos-nuevos', $periodoQuery),
                'color' => '#64748b',
                'description' => 'Usuarios activos cuya exigencia queda fuera del semestre consultado.',
            ],
        ];
        $totalDistribucion = array_sum(array_map(static fn (array $item): int => $item['value'], $graficoDistribucion));
        $radioDistribucion = 84;
        $circunferenciaDistribucion = 2 * pi() * $radioDistribucion;
        $desplazamientoDistribucion = 0.0;
        $resumenDistribucion = [];

        foreach ($graficoDistribucion as $indice => $item) {
            $valor = (int) $item['value'];
            $fraccion = $totalDistribucion > 0 ? $valor / $totalDistribucion : 0;
            $trazo = $circunferenciaDistribucion * $fraccion;
            $graficoDistribucion[$indice]['stroke'] = $trazo;
            $graficoDistribucion[$indice]['offset'] = $desplazamientoDistribucion;
            $desplazamientoDistribucion += $trazo;
            $resumenDistribucion[] = $item['label'] . ' ' . $formatearNumero($valor);
        }

        $descripcionDistribucion = implode(', ', $resumenDistribucion);
    @endphp

    <main class="wrap reportes-stack">
        <section class="module-header" aria-label="Dashboard">
            <div class="module-header-copy">
                <h1 class="module-header-title">Dashboard</h1>
                <p class="module-header-subtitle">Consulta el cumplimiento del periodo y la actividad operativa registrada para cada semestre.</p>
            </div>
        </section>

        <div class="reportes-filter-wrap">
            <x-panel.filter-bar
                action="{{ route('panel.reportes') }}"
                title="Periodo de consulta"
                subtitle="Selecciona el año y semestre para revisar el resumen semestral."
                grid-class="panel-filter-grid--period"
                submit-label="Consultar periodo"
            >
                <x-slot:fields>
                    <label class="panel-filter-field panel-filter-field--narrow" for="anio">
                        <span>Año</span>
                        <input id="anio" type="number" name="anio" min="2000" max="{{ now()->year + 1 }}" value="{{ $anioSeleccionado }}">
                    </label>
                    <label class="panel-filter-field panel-filter-field--narrow" for="semestre">
                        <span>Semestre</span>
                        <select id="semestre" name="semestre">
                            <option value="1" {{ $semestreSeleccionado === 1 ? 'selected' : '' }}>Primer semestre</option>
                            <option value="2" {{ $semestreSeleccionado === 2 ? 'selected' : '' }}>Segundo semestre</option>
                        </select>
                    </label>
                </x-slot:fields>

                <x-slot:actions>
                    <button class="btn secondary" type="submit">Consultar periodo</button>
                </x-slot:actions>
            </x-panel.filter-bar>
        </div>

        <section class="card panel-card">
            <div class="panel-card-header">
                <div class="panel-title-block">
                    <h2 class="panel-section-title">{{ $periodoVisible !== '' ? $periodoVisible : 'Semestre consultado' }}</h2>
                    <p class="muted panel-section-subtitle">{{ $rangoVisible }}</p>
                </div>
            </div>

            <div class="reportes-compliance reportes-compliance--band" aria-label="Cumplimiento del periodo">
                <div class="reportes-compliance-top">
                    <div>
                        <h3 class="panel-section-title">Cumplimiento</h3>
                        <div class="reportes-compliance-value">{{ $cumplimiento }}%</div>
                    </div>
                </div>

                <div class="reportes-compliance-ratio">{{ $resumenSemestral['total_realizados'] ?? 0 }} de {{ $resumenSemestral['total_base_fase'] ?? 0 }}</div>

                <p class="muted reportes-compliance-note">
                    Relación entre mantenimientos ejecutados y los equipos a gestionar considerados para el periodo.
                </p>

                <div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $cumplimientoVisual }}" aria-valuetext="{{ $cumplimiento }} por ciento de cumplimiento">
                    <div class="progress-bar" style="width: {{ $cumplimientoVisual }}%"></div>
                </div>
            </div>

            <div class="reportes-metrics" aria-label="Indicadores del periodo">
                <a
                    class="reportes-metric reportes-metric--primary reportes-metric-link"
                    href="{{ route('panel.usuarios', array_merge($periodoQuery, ['estado_usuario' => 1])) }}"
                    aria-label="Ver detalle de usuarios activos del periodo"
                >
                    <span>Usuarios activos</span>
                    <strong>{{ $formatearNumero($resumenSemestral['total_usuarios'] ?? 0) }}</strong>
                    <p>Usuarios habilitados dentro del periodo consultado.</p>
                </a>
                <a
                    class="reportes-metric reportes-metric-link"
                    href="{{ route('panel.reportes.base-fase', $periodoQuery) }}"
                    aria-label="Ver detalle de equipos a gestionar del periodo"
                >
                    <span>Equipos a gestionar</span>
                    <strong>{{ $formatearNumero($resumenSemestral['total_base_fase'] ?? 0) }}</strong>
                    <p>Equipos activos que requieren seguimiento de mantenimiento durante el periodo.</p>
                </a>
                <a
                    class="reportes-metric reportes-metric--warning reportes-metric-link"
                    href="{{ route('panel.reportes.equipos-nuevos', $periodoQuery) }}"
                    aria-label="Ver detalle de usuarios no exigibles del periodo"
                >
                    <span>No exigibles</span>
                    <strong>{{ $formatearNumero($resumenSemestral['total_no_exigibles'] ?? 0) }}</strong>
                    <p>Usuarios activos cuya exigencia de mantenimiento queda fuera del periodo consultado.</p>
                </a>
                <a
                    class="reportes-metric reportes-metric--success reportes-metric-link"
                    href="{{ route('panel.hechos', $periodoQuery) }}"
                    aria-label="Ver detalle de mantenimientos ejecutados del periodo"
                >
                    <span>Ejecutados</span>
                    <strong>{{ $formatearNumero($resumenSemestral['total_realizados'] ?? 0) }}</strong>
                    <p>Mantenimientos ejecutados durante el periodo.</p>
                </a>
                <a
                    class="reportes-metric reportes-metric--primary reportes-metric-link"
                    href="{{ route('panel.programados', $periodoQuery) }}"
                    aria-label="Ver detalle de mantenimientos programados del periodo"
                >
                    <span>Programados</span>
                    <strong>{{ $formatearNumero($resumenSemestral['total_programados'] ?? 0) }}</strong>
                    <p>Mantenimientos programados que siguen vigentes.</p>
                </a>
                <a
                    class="reportes-metric reportes-metric--warning reportes-metric-link"
                    href="{{ route('panel.reportes.pendientes', $periodoQuery) }}"
                    aria-label="Ver detalle de mantenimientos pendientes del periodo"
                >
                    <span>Pendientes</span>
                    <strong>{{ $formatearNumero($resumenSemestral['total_pendientes'] ?? 0) }}</strong>
                    <p>Mantenimientos aún sin ejecutar en el periodo.</p>
                </a>
            </div>
        </section>

        <section class="card panel-card">
            <div class="panel-card-header">
                <div class="panel-title-block">
                    <h2 class="panel-section-title">Distribución operativa del semestre</h2>
                    <p class="muted panel-section-subtitle">Resumen de los mantenimientos según su situación durante el semestre seleccionado.</p>
                </div>
            </div>

            <div class="reportes-distribution-layout">
                <div class="reportes-distribution-chart-wrap">
                    <svg
                        class="reportes-distribution-chart"
                        viewBox="0 0 220 220"
                        role="img"
                        aria-labelledby="reportes-distribution-title reportes-distribution-desc"
                    >
                        <title id="reportes-distribution-title">Distribución del periodo</title>
                        <desc id="reportes-distribution-desc">{{ $descripcionDistribucion !== '' ? $descripcionDistribucion : 'Sin datos para el periodo consultado.' }}</desc>

                        <circle class="reportes-distribution-track" cx="110" cy="110" r="{{ $radioDistribucion }}"></circle>

                        @if ($totalDistribucion > 0)
                            @foreach ($graficoDistribucion as $segmento)
                                @if (($segmento['value'] ?? 0) > 0)
                                    <a
                                        href="{{ $segmento['href'] }}"
                                        aria-label="Ver {{ mb_strtolower($segmento['label'], 'UTF-8') }} del periodo: {{ $formatearNumero($segmento['value']) }}"
                                    >
                                        <circle
                                            class="reportes-distribution-segment"
                                            cx="110"
                                            cy="110"
                                            r="{{ $radioDistribucion }}"
                                            stroke="{{ $segmento['color'] }}"
                                            stroke-dasharray="{{ $segmento['stroke'] }} {{ $circunferenciaDistribucion }}"
                                            stroke-dashoffset="-{{ $segmento['offset'] }}"
                                            transform="rotate(-90 110 110)"
                                        ></circle>
                                    </a>
                                @endif
                            @endforeach
                        @endif

                        <circle class="reportes-distribution-hole" cx="110" cy="110" r="58"></circle>
                        <text class="reportes-distribution-total" x="110" y="108">{{ $formatearNumero($totalDistribucion) }}</text>
                        <text class="reportes-distribution-caption" x="110" y="132">registros</text>
                    </svg>
                </div>

                <div class="reportes-distribution-legend" aria-label="Leyenda del gráfico de distribución">
                    @foreach ($graficoDistribucion as $segmento)
                        <a
                            class="reportes-distribution-link"
                            href="{{ $segmento['href'] }}"
                            aria-label="Ir al detalle de {{ mb_strtolower($segmento['label'], 'UTF-8') }} con {{ $formatearNumero($segmento['value']) }} registros"
                        >
                            <span class="reportes-distribution-swatch" style="--swatch-color: {{ $segmento['color'] }}"></span>
                            <span class="reportes-distribution-copy">
                                <strong>{{ $segmento['label'] }}</strong>
                                <small>{{ $segmento['description'] }}</small>
                            </span>
                            <span class="reportes-distribution-value">{{ $formatearNumero($segmento['value']) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="card panel-card">
            <div class="panel-card-header">
                <div class="panel-title-block">
                    <h2 class="panel-section-title">Actividad reciente</h2>
                    <p class="muted panel-section-subtitle">Últimos movimientos registrados para el periodo consultado.</p>
                </div>
            </div>

            <div class="panel-table-shell">
                @if (!empty($actividadReciente))
                    <table class="panel-table reportes-activity-table" aria-label="Actividad reciente del periodo consultado">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Nombre</th>
                                <th>Área</th>
                                <th>Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($actividadReciente as $actividad)
                                @php
                                    $tipoConfigurado = $tipoActividad((string) ($actividad['tipo'] ?? ''));
                                @endphp
                                <tr>
                                    <td>
                                        <span class="estado-tabla {{ $tipoConfigurado['class'] }} reportes-activity-badge">
                                            {{ $tipoConfigurado['label'] }}
                                        </span>
                                    </td>
                                    <td class="reportes-activity-name">{{ $actividad['nombre'] ?? 'Sin nombre' }}</td>
                                    <td class="reportes-activity-area">{{ $actividad['area_nombre'] ?? 'Sin área' }}</td>
                                    <td class="reportes-activity-date">{{ $formatearFecha($actividad['fecha'] ?? '') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="empty-state reportes-activity-empty" role="status" aria-live="polite">
                        <span class="empty-state-icon" aria-hidden="true">0</span>
                        <div>
                            <strong>No hay actividad reciente</strong>
                            <p class="muted">No existen movimientos para el periodo consultado.</p>
                        </div>
                    </div>
                @endif
            </div>
        </section>
    </main>
</body>
</html>
