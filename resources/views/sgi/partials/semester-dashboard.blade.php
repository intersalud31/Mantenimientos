@php
    $periodQuery = ['anio'=>$report['year']] + ($report['month'] === null ? ['semestre'=>$report['semester']] : ['mes'=>$report['month']]);
    $periodTitle = $report['month'] === null
        ? (($report['semester']===0 ? 'Todo el año' : ($report['semester']===1 ? 'Primer semestre' : 'Segundo semestre')).' de '.$report['year'])
        : ($report['month'] === 0 ? 'Todo el año de '.$report['year'] : ucfirst(\Carbon\Carbon::parse($report['from'])->locale('es')->translatedFormat('F Y')));
    $formatNumber = static fn ($value) => number_format($value, 0, ',', '.');
    $work = [
        ['required','Intervenciones previstas','required','Intervenciones previstas en el período.'],
        ['pending','Por programar','pending','Intervenciones previstas que aún no tienen programación.'],
        ['programmed','Por ejecutar','programmed','Intervenciones previstas, programadas y pendientes de ejecución.'],
    ];
    $segments = [
        ['key'=>'executed','label'=>'Ejecutadas','color'=>'#059669','description'=>'Intervenciones previstas que fueron ejecutadas.'],
        ['key'=>'programmed','label'=>'Por ejecutar','color'=>'#2563eb','description'=>'Intervenciones programadas pendientes de ejecución.'],
        ['key'=>'pending','label'=>'Por programar','color'=>'#d97706','description'=>'Intervenciones previstas sin programación.'],
        ['key'=>'cancelled','label'=>'Canceladas','color'=>'#64748b','description'=>'Intervenciones previstas canceladas.'],
    ];
    $distributionTotal = array_sum(array_map(fn ($segment) => $report['totals'][$segment['key']], $segments));
    $circumference = 2*pi()*84; $offset = 0;
    foreach ($segments as &$segment) {
        $segment['value'] = $report['totals'][$segment['key']];
        $segment['stroke'] = $distributionTotal ? $circumference*$segment['value']/$distributionTotal : 0;
        $segment['offset'] = $offset; $offset += $segment['stroke'];
    }
    unset($segment);
@endphp
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Resumen de intervenciones</h1></div></section>
@if(count($report['reviewPlans']))
<div class="card panel-card" role="status">Hay {{ count($report['reviewPlans']) }} plan(es) con ciclos pendientes de revisión. Los indicadores pueden estar incompletos.</div>
@endif
<section class="card panel-card sgi-overview">
    <div class="sgi-overview-heading">
        <div><h2 class="panel-section-title">{{ $periodTitle }}</h2></div>
        <div class="sgi-period-filter">
            <x-panel.filter-bar :action="route('sgi.dashboard')" grid-class="sgi-period-grid">
                <x-slot:fields>
                    <label class="panel-filter-field" for="anio"><span>Año</span><input id="anio" type="number" name="anio" min="1900" max="2199" value="{{ $report['year'] }}"></label>
                    <label class="panel-filter-field" for="mes"><span>Período</span><select id="mes" name="mes">@if($report['month']===null)<option value="" selected>{{ $report['semester']===0 ? 'Todo el año' : ($report['semester']===1 ? 'Primer semestre' : 'Segundo semestre') }}</option>@endif<option value="0" @selected($report['month']===0)>Todo el año</option>@foreach(range(1,12) as $number)<option value="{{ $number }}" @selected($report['month']===$number)>{{ ucfirst(\Carbon\Carbon::create($report['year'],$number,1)->locale('es')->translatedFormat('F')) }}</option>@endforeach</select></label>
                </x-slot:fields>
                <x-slot:hidden>
                    @if($report['month']===null)
                        <input type="hidden" name="semestre" value="{{ $report['semester'] }}">
                    @endif
                </x-slot:hidden>
                <x-slot:actions><button class="btn secondary" type="submit">Consultar</button></x-slot:actions>
            </x-panel.filter-bar>
        </div>
    </div>

    <a class="reportes-compliance reportes-metric-link sgi-compliance" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'on_time']) }}" aria-label="Ver intervenciones cumplidas a tiempo">
        <div class="sgi-compliance-line"><div><h3 class="panel-section-title">Cumplimiento a tiempo</h3><strong class="sgi-compliance-value">{{ $report['indicators']['compliance_rate'] === null ? 'Sin intervenciones previstas' : $report['indicators']['compliance_rate'].'%' }}</strong></div><span>{{ $formatNumber($report['indicators']['on_time']) }} de {{ $formatNumber($report['indicators']['required']) }} previstas</span></div>
        @if($report['indicators']['compliance_rate'] !== null)<div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $report['indicators']['compliance_rate'] }}" aria-label="Cumplimiento a tiempo"><div class="progress-bar" style="width: {{ $report['indicators']['compliance_rate'] }}%"></div></div>@endif
    </a>

    <h3 class="sgi-section-heading">Trabajo del período</h3>
    <div class="sgi-metric-grid sgi-metric-grid--work">
        @foreach($work as $metric)
        <a class="sgi-metric reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>$metric[2]]) }}" aria-label="{{ $metric[1] }}: {{ $formatNumber($report['totals'][$metric[0]]) }}. {{ $metric[3] }}" title="{{ $metric[3] }}">
            <span>{{ $metric[1] }}</span><strong data-semester-count="{{ $metric[0] }}">{{ $formatNumber($report['totals'][$metric[0]]) }}</strong>
        </a>
        @endforeach
        <a class="sgi-metric sgi-metric--success reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'performed']) }}" aria-label="Ejecutadas en el período: {{ $formatNumber($report['indicators']['performed']) }}. Incluye intervenciones previstas para otros períodos." title="Incluye intervenciones previstas para otros períodos."><span>Ejecutadas en el período</span><strong>{{ $formatNumber($report['indicators']['performed']) }}</strong></a>
    </div>

    <h3 class="sgi-section-heading">Resultados</h3>
    <div class="sgi-metric-grid sgi-metric-grid--work">
        <a class="sgi-metric sgi-metric--primary reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'scheduled']) }}" aria-label="Programación: {{ $report['indicators']['scheduling_rate'] === null ? 'sin previstas' : $report['indicators']['scheduling_rate'].' por ciento' }}. Incluye las intervenciones ya ejecutadas." title="Incluye las intervenciones ya ejecutadas."><span>Programación</span><strong>{{ $report['indicators']['scheduling_rate'] === null ? '—' : $report['indicators']['scheduling_rate'].'%' }}</strong><small>{{ $formatNumber($report['indicators']['scheduled']) }} de {{ $formatNumber($report['indicators']['required']) }} previstas</small></a>
        <a class="sgi-metric sgi-metric--warning reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'late']) }}" aria-label="Ejecutadas con retraso: {{ $formatNumber($report['indicators']['late']) }}. Ejecuciones realizadas en el período después de su fecha límite." title="Ejecuciones realizadas en el período después de su fecha límite."><span>Con retraso</span><strong>{{ $formatNumber($report['indicators']['late']) }}</strong></a>
        @foreach(['executed'=>'Ejecutadas de las previstas','cancelled'=>'Canceladas'] as $type=>$label)
        <a class="sgi-metric reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>$type]) }}"><span>{{ $label }}</span><strong>{{ $formatNumber($report['totals'][$type]) }}</strong></a>
        @endforeach
    </div>

    @if($report['indicators']['undated'])<p class="muted" role="status">Hay {{ $report['indicators']['undated'] }} ejecución(es) histórica(s) sin fecha verificable; no se incluyen en los resultados por fecha.</p>@endif

    <h3 class="sgi-section-heading">Inventario</h3>
    <div class="sgi-metric-grid sgi-metric-grid--two">
        <a class="sgi-metric reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'activos']) }}" aria-label="Equipos y activos: {{ $formatNumber($report['totals']['active_elements']) }} unidades. Incluye cantidades históricas y excluye actividades de ubicaciones." title="Incluye cantidades históricas y excluye actividades de ubicaciones."><span>Equipos y activos (unidades)</span><strong data-semester-count="active_elements">{{ $formatNumber($report['totals']['active_elements']) }}</strong></a>
        <a class="sgi-metric reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'no_exigibles']) }}" aria-label="Activos sin intervención prevista: {{ $formatNumber($report['totals']['not_required']) }}. Activos con plan que no requieren intervención en el período." title="Activos con plan que no requieren intervención en el período."><span>Activos sin intervención prevista</span><strong data-semester-count="not_required">{{ $formatNumber($report['totals']['not_required']) }}</strong></a>
    </div>
</section>

<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Estado de las intervenciones</h2></div></div>
    <div class="reportes-distribution-layout"><div class="reportes-distribution-chart-wrap">
        <svg class="reportes-distribution-chart" viewBox="0 0 220 220" role="img" aria-labelledby="sgi-distribution-title sgi-distribution-desc">
            <title id="sgi-distribution-title">Estado de las intervenciones</title><desc id="sgi-distribution-desc">Cantidades de las intervenciones previstas. @foreach($segments as $segment){{ $segment['label'] }}: {{ $segment['value'] }}. @endforeach</desc>
            <circle class="reportes-distribution-track" cx="110" cy="110" r="84"></circle>
            @foreach($segments as $segment)@if($segment['value']>0)
            <circle class="reportes-distribution-segment" cx="110" cy="110" r="84" stroke="{{ $segment['color'] }}" stroke-dasharray="{{ $segment['stroke'] }} {{ $circumference }}" stroke-dashoffset="-{{ $segment['offset'] }}" transform="rotate(-90 110 110)"></circle>
            @endif @endforeach
            <circle class="reportes-distribution-hole" cx="110" cy="110" r="58"></circle><text class="reportes-distribution-total" x="110" y="108">{{ $formatNumber($distributionTotal) }}</text><text class="reportes-distribution-caption" x="110" y="132">Intervenciones</text>
        </svg>
    </div><div class="reportes-distribution-legend" aria-label="Leyenda del gráfico de distribución">
        @foreach($segments as $segment)<a class="reportes-distribution-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>$segment['key']]) }}"><span class="reportes-distribution-swatch" style="--swatch-color: {{ $segment['color'] }}"></span><span class="reportes-distribution-copy"><strong>{{ $segment['label'] }}</strong><small>{{ $segment['description'] }}</small></span><span class="reportes-distribution-value">{{ $formatNumber($segment['value']) }}</span></a>@endforeach
    </div></div>
</section>

@if(count($report['monthly']) > 1)
<section class="card panel-card"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Detalle por mes</h2><p class="muted panel-section-subtitle">Los porcentajes del período se calculan sobre las cantidades totales.</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Mes</th><th>Previstas</th><th>Programadas</th><th>Cumplidas a tiempo</th><th>Ejecuciones realizadas</th><th>Con retraso</th></tr></thead><tbody>
@foreach($report['monthly'] as $item)<tr><td>{{ ucfirst($item['label']) }}</td><td>{{ $formatNumber($item['required']) }}</td><td>{{ $formatNumber($item['scheduled']) }} ({{ $item['scheduling_rate'] === null ? '—' : $item['scheduling_rate'].'%' }})</td><td>{{ $formatNumber($item['on_time']) }} ({{ $item['compliance_rate'] === null ? '—' : $item['compliance_rate'].'%' }})</td><td>{{ $formatNumber($item['performed']) }}</td><td>{{ $formatNumber($item['late']) }}</td></tr>@endforeach
</tbody></table></div></section>
@endif

<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Intervenciones por atender</h2><p class="muted panel-section-subtitle">Hasta cinco del período seleccionado, ordenadas por fecha límite.</p></div></div>
    <div class="panel-table-shell"><table class="panel-table sgi-priority-table"><colgroup><col style="width:34%"><col style="width:27%"><col style="width:17%"><col style="width:22%"></colgroup><thead><tr><th>Equipo / actividad</th><th>Área / ubicación</th><th>Fecha límite</th><th>Estado</th></tr></thead><tbody>
    @forelse($report['priority'] as $row)
        <tr><td>{{ $row['snapshot']['element']['name'] ?? 'Sin registrar' }}<br><span class="muted">{{ ['M Preventivo'=>'Mantenimiento preventivo'][$row['snapshot']['plan']['intervention'] ?? ''] ?? ($row['snapshot']['plan']['intervention'] ?? 'Intervención') }}
            @if($row['quantity'] > 1) · {{ $row['quantity'] }} unidades @endif</span></td>
            <td>{{ ($row['snapshot']['element']['area_process'] ?? '') ?: (($row['snapshot']['element']['location'] ?? '') ?: 'Sin registrar') }}</td>
            <td><time datetime="{{ $row['end'] }}">{{ \Carbon\Carbon::parse($row['end'])->format('d/m/Y') }}</time></td>
            <td><span class="estado-tabla {{ $row['overdue'] ? 'estado-tabla-alerta' : ($row['type']==='programmed' ? 'estado-tabla-info' : 'estado-tabla-neutral') }}">{{ $row['overdue'] ? 'Vencida · ' : '' }}{{ $row['type']==='programmed' ? 'Programada' : 'Por programar' }}</span></td>
        </tr>
    @empty<tr><td colspan="4" class="muted panel-table-empty">No hay intervenciones pendientes en este período.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Actividad reciente</h2></div></div>
    <div class="panel-table-shell">
    @if($report['recent'])<table class="panel-table reportes-activity-table" aria-label="Actividad reciente del período consultado"><thead><tr><th>Tipo</th><th>Equipo / activo</th><th>Área</th><th>Fecha</th></tr></thead><tbody>
        @foreach($report['recent'] as $movement)<tr><td><span class="estado-tabla {{ $movement['type']==='Ejecutado' ? 'estado-tabla-exito' : 'estado-tabla-info' }} reportes-activity-badge">{{ $movement['type'] }}</span></td><td class="reportes-activity-name">{{ $movement['name'] }}</td><td class="reportes-activity-area">{{ $movement['area'] }}</td><td class="reportes-activity-date">{{ \Carbon\Carbon::parse($movement['date'])->locale('es')->translatedFormat('j M Y') }}</td></tr>@endforeach
    </tbody></table>@else<div class="empty-state reportes-activity-empty" role="status"><span class="empty-state-icon" aria-hidden="true">0</span><div><strong>No hay actividad reciente</strong><p class="muted">No existen movimientos para el período consultado.</p></div></div>@endif
    </div>
</section>
