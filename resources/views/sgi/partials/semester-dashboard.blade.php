@php
    $periodQuery = ['anio'=>$report['year']] + ($report['month'] === null ? ['semestre'=>$report['semester']] : ['mes'=>$report['month']]);
    $periodTitle = $report['month'] === null
        ? (($report['semester']===0 ? 'Todo el año' : ($report['semester']===1 ? 'Primer semestre' : 'Segundo semestre')).' de '.$report['year'])
        : ($report['month'] === 0 ? 'Todo el año de '.$report['year'] : ucfirst(\Carbon\Carbon::parse($report['from'])->locale('es')->translatedFormat('F Y')));
    $formatNumber = static fn ($value) => number_format($value, 0, ',', '.');
    $metrics = [
        ['active_elements','Unidades físicas activas','primary','activos','Equipos y unidades de conjuntos activos; excluye actividades de ubicaciones.'],
        ['required','Intervenciones a realizar','','required','Intervenciones previstas para el periodo.'],
        ['not_required','Activos no exigibles','warning','no_exigibles','Activos con plan vigente que no requieren intervención durante el periodo.'],
        ['programmed','Programados','primary','programmed','Intervenciones con fecha asignada y pendientes de ejecución.'],
        ['pending','Pendientes','warning','pending','Intervenciones aún sin programar.'],
    ];
    $segments = [
        ['key'=>'executed','label'=>'Ejecutadas de las previstas','color'=>'#059669','detail'=>'executed','description'=>'Intervenciones previstas para el periodo que se ejecutaron, incluso con retraso.'],
        ['key'=>'programmed','label'=>'Programados','color'=>'#2563eb','detail'=>'programmed','description'=>$metrics[3][4]],
        ['key'=>'pending','label'=>'Pendientes','color'=>'#d97706','detail'=>'pending','description'=>$metrics[4][4]],
        ['key'=>'cancelled','label'=>'Cancelados','color'=>'#64748b','detail'=>'cancelled','description'=>'Cantidad cancelada de las intervenciones previstas para el periodo.'],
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
<section class="module-header" aria-label="Resumen de intervenciones"><div class="module-header-copy">
    <h1 class="module-header-title">Resumen de intervenciones</h1>
    <p class="module-header-subtitle">Seguimiento de las intervenciones SGI</p>
</div></section>
@if(count($report['reviewPlans']))
<div class="card panel-card" role="status">Hay {{ count($report['reviewPlans']) }} plan(es) con ciclos pendientes de revisión. Las proyecciones y los indicadores del periodo pueden estar incompletos; los registros históricos se conservan.</div>
@endif
<div class="reportes-filter-wrap">
    <x-panel.filter-bar :action="route('sgi.dashboard')" title="Periodo" grid-class="panel-filter-grid--period" submit-label="Consultar">
        <x-slot:fields>
            <label class="panel-filter-field panel-filter-field--narrow" for="anio"><span>Año</span><input id="anio" type="number" name="anio" min="1900" max="2199" value="{{ $report['year'] }}"></label>
            <label class="panel-filter-field panel-filter-field--narrow" for="mes"><span>Periodo</span><select id="mes" name="mes"><option value="0" @selected($report['month']===0)>Todo el año</option>@foreach(range(1,12) as $number)<option value="{{ $number }}" @selected($report['month']===$number)>{{ ucfirst(\Carbon\Carbon::create($report['year'],$number,1)->locale('es')->translatedFormat('F')) }}</option>@endforeach</select></label>
        </x-slot:fields>
        <x-slot:actions><button class="btn secondary" type="submit">Consultar</button></x-slot:actions>
    </x-panel.filter-bar>
</div>
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">{{ $periodTitle }}</h2><p class="muted panel-section-subtitle">{{ \Carbon\Carbon::parse($report['from'])->locale('es')->translatedFormat('j \d\e F') }} al {{ \Carbon\Carbon::parse($report['until'])->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</p></div></div>
    <a class="reportes-compliance reportes-compliance--band reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'on_time']) }}" aria-label="Ver detalle del cumplimiento a tiempo">
        <div class="reportes-compliance-top"><div><h3 class="panel-section-title">Cumplimiento a tiempo</h3><div class="reportes-compliance-value">{{ $report['indicators']['compliance_rate'] === null ? 'Sin intervenciones previstas' : $report['indicators']['compliance_rate'].'%' }}</div></div></div>
        <div class="reportes-compliance-ratio">{{ $formatNumber($report['indicators']['on_time']) }} de {{ $formatNumber($report['indicators']['required']) }} intervenciones previstas ejecutadas hasta su fecha límite.</div>
        @if($report['indicators']['compliance_rate'] !== null)<div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $report['indicators']['compliance_rate'] }}"><div class="progress-bar" style="width: {{ $report['indicators']['compliance_rate'] }}%"></div></div>@endif
    </a>
    <div class="reportes-metrics" aria-label="Indicadores mensuales y anuales">
        <a class="reportes-metric reportes-metric--primary reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'scheduled']) }}"><span>Programación</span><strong>{{ $report['indicators']['scheduling_rate'] === null ? '—' : $report['indicators']['scheduling_rate'].'%' }}</strong><p>{{ $formatNumber($report['indicators']['scheduled']) }} de {{ $formatNumber($report['indicators']['required']) }} intervenciones previstas tienen programación, incluidas las ya ejecutadas.</p></a>
        <a class="reportes-metric reportes-metric--success reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'performed']) }}"><span>Ejecuciones realizadas</span><strong>{{ $formatNumber($report['indicators']['performed']) }}</strong><p>Ejecutadas en el periodo consultado, aunque correspondan a otro mes.</p></a>
        <a class="reportes-metric reportes-metric--warning reportes-metric-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>'late']) }}"><span>Ejecutadas con retraso</span><strong>{{ $formatNumber($report['indicators']['late']) }}</strong><p>De las ejecuciones realizadas en el periodo, las que superaron su fecha límite.</p></a>
    </div>
    @if($report['indicators']['undated'])<p class="muted" role="status">Hay {{ $report['indicators']['undated'] }} ejecución(es) histórica(s) sin fecha verificable. No se incluyen en el cumplimiento a tiempo ni en las ejecuciones por fecha.</p>@endif
    <div class="reportes-metrics" aria-label="Indicadores del periodo">
    @foreach($metrics as $metric)
        <a class="reportes-metric reportes-metric-link {{ $metric[2] ? 'reportes-metric--'.$metric[2] : '' }}" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>$metric[3]]) }}">
            <span>{{ $metric[1] }}</span><strong data-semester-count="{{ $metric[0] }}">{{ $formatNumber($report['totals'][$metric[0]]) }}</strong><p>{{ $metric[4] }}</p>
        </a>
    @endforeach
    </div>
</section>
@if(count($report['monthly']) > 1)
<section class="card panel-card"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Detalle por mes</h2><p class="muted panel-section-subtitle">Los porcentajes anuales se calculan sumando las cantidades, no promediando porcentajes.</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Mes</th><th>Previstas</th><th>Programadas</th><th>Cumplidas a tiempo</th><th>Ejecuciones realizadas</th><th>Con retraso</th></tr></thead><tbody>
@foreach($report['monthly'] as $item)<tr><td>{{ ucfirst($item['label']) }}</td><td>{{ $formatNumber($item['required']) }}</td><td>{{ $formatNumber($item['scheduled']) }} ({{ $item['scheduling_rate'] === null ? '—' : $item['scheduling_rate'].'%' }})</td><td>{{ $formatNumber($item['on_time']) }} ({{ $item['compliance_rate'] === null ? '—' : $item['compliance_rate'].'%' }})</td><td>{{ $formatNumber($item['performed']) }}</td><td>{{ $formatNumber($item['late']) }}</td></tr>@endforeach
</tbody></table></div></section>
@endif
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Estado de las intervenciones</h2></div></div>
    <div class="reportes-distribution-layout"><div class="reportes-distribution-chart-wrap">
        <svg class="reportes-distribution-chart" viewBox="0 0 220 220" role="img" aria-labelledby="sgi-distribution-title sgi-distribution-desc">
            <title id="sgi-distribution-title">Estado de las intervenciones</title><desc id="sgi-distribution-desc">Cantidades de intervención, incluidas las ejecuciones parciales. @foreach($segments as $segment){{ $segment['label'] }}: {{ $segment['value'] }}. @endforeach</desc>
            <circle class="reportes-distribution-track" cx="110" cy="110" r="84"></circle>
            @foreach($segments as $segment)@if($segment['value']>0)
            <circle class="reportes-distribution-segment" cx="110" cy="110" r="84" stroke="{{ $segment['color'] }}" stroke-dasharray="{{ $segment['stroke'] }} {{ $circumference }}" stroke-dashoffset="-{{ $segment['offset'] }}" transform="rotate(-90 110 110)"></circle>
            @endif @endforeach
            <circle class="reportes-distribution-hole" cx="110" cy="110" r="58"></circle><text class="reportes-distribution-total" x="110" y="108">{{ $formatNumber($distributionTotal) }}</text><text class="reportes-distribution-caption" x="110" y="132">Intervenciones</text>
        </svg>
    </div><div class="reportes-distribution-legend" aria-label="Leyenda del gráfico de distribución">
        @foreach($segments as $segment)<a class="reportes-distribution-link" href="{{ route('sgi.dashboard.detail',$periodQuery+['tipo'=>$segment['detail']]) }}"><span class="reportes-distribution-swatch" style="--swatch-color: {{ $segment['color'] }}"></span><span class="reportes-distribution-copy"><strong>{{ $segment['label'] }}</strong><small>{{ $segment['description'] }}</small></span><span class="reportes-distribution-value">{{ $formatNumber($segment['value']) }}</span></a>@endforeach
    </div></div>
</section>
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Actividad reciente</h2><p class="muted panel-section-subtitle">Últimas programaciones y ejecuciones registradas durante el periodo</p></div></div>
    <div class="panel-table-shell">
    @if($report['recent'])<table class="panel-table reportes-activity-table" aria-label="Actividad reciente del periodo consultado"><thead><tr><th>Tipo</th><th>Equipo / activo</th><th>Área</th><th>Fecha</th></tr></thead><tbody>
        @foreach($report['recent'] as $movement)<tr><td><span class="estado-tabla {{ $movement['type']==='Ejecutado' ? 'estado-tabla-exito' : 'estado-tabla-info' }} reportes-activity-badge">{{ $movement['type'] }}</span></td><td class="reportes-activity-name">{{ $movement['name'] }}</td><td class="reportes-activity-area">{{ $movement['area'] }}</td><td class="reportes-activity-date">{{ \Carbon\Carbon::parse($movement['date'])->locale('es')->translatedFormat('j M Y') }}</td></tr>@endforeach
    </tbody></table>
    @else<div class="empty-state reportes-activity-empty" role="status"><span class="empty-state-icon" aria-hidden="true">0</span><div><strong>No hay actividad reciente</strong><p class="muted">No existen movimientos para el periodo consultado.</p></div></div>@endif
    </div>
</section>
