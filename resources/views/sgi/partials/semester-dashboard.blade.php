@php
    $periodQuery = ['anio'=>$report['year'], 'semestre'=>$report['semester']];
    $periodTitle = ($report['semester']===1 ? 'Primer semestre' : 'Segundo semestre').' de '.$report['year'];
    $formatNumber = static fn ($value) => number_format($value, 0, ',', '.');
    $metrics = [
        ['active_elements','Equipos / activos','primary','activos','Activos habilitados en el catálogo SGI. Las agrupaciones cuentan como un registro.'],
        ['required','Actividades a gestionar','','todos','Cantidad de intervenciones exigibles con fecha prevista en el periodo.'],
        ['not_required','No exigibles','warning','no_exigibles','Activos con plan activo, sin intervenciones exigibles en el semestre.'],
        ['executed','Ejecutados','success','ejecutados','Cantidad ejecutada de las actividades previstas para el periodo.'],
        ['programmed','Programados','primary','programados','Cantidad programada que todavía está pendiente de ejecución.'],
        ['pending','Pendientes','warning','pendientes','Cantidad pendiente que todavía no tiene programación.'],
    ];
    $segments = [
        ['key'=>'executed','label'=>'Ejecutados','color'=>'#059669','detail'=>'ejecutados','description'=>'Intervenciones completadas del semestre consultado.'],
        ['key'=>'programmed','label'=>'Programados','color'=>'#2563eb','detail'=>'programados','description'=>'Intervenciones agendadas y aún pendientes de ejecución.'],
        ['key'=>'pending','label'=>'Pendientes','color'=>'#d97706','detail'=>'pendientes','description'=>'Intervenciones que todavía no se han programado.'],
        ['key'=>'cancelled','label'=>'Cancelados','color'=>'#64748b','detail'=>'todos','description'=>'Cantidad cancelada, excluida del cumplimiento exigible.'],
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
<section class="module-header" aria-label="Dashboard SGI"><div class="module-header-copy">
    <h1 class="module-header-title">Dashboard SGI</h1>
    <p class="module-header-subtitle">Consulta el cumplimiento del periodo y la actividad operativa registrada para cada semestre.</p>
</div></section>
<div class="reportes-filter-wrap">
    <x-panel.filter-bar :action="route('sgi.dashboard')" title="Periodo de consulta" subtitle="Selecciona el año y semestre para revisar el resumen semestral." grid-class="panel-filter-grid--period" submit-label="Consultar periodo">
        <x-slot:fields>
            <label class="panel-filter-field panel-filter-field--narrow" for="anio"><span>Año</span><input id="anio" type="number" name="anio" min="1900" max="2199" value="{{ $report['year'] }}"></label>
            <label class="panel-filter-field panel-filter-field--narrow" for="semestre"><span>Semestre</span><select id="semestre" name="semestre"><option value="1" @selected($report['semester']===1)>Primer semestre</option><option value="2" @selected($report['semester']===2)>Segundo semestre</option></select></label>
        </x-slot:fields>
        <x-slot:actions><button class="btn secondary" type="submit">Consultar periodo</button></x-slot:actions>
    </x-panel.filter-bar>
</div>
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">{{ $periodTitle }}</h2><p class="muted panel-section-subtitle">{{ \Carbon\Carbon::parse($report['from'])->locale('es')->translatedFormat('j M Y') }} a {{ \Carbon\Carbon::parse($report['until'])->locale('es')->translatedFormat('j M Y') }}</p></div></div>
    <div class="reportes-compliance reportes-compliance--band" aria-label="Cumplimiento del periodo">
        <div class="reportes-compliance-top"><div><h3 class="panel-section-title">Cumplimiento</h3><div class="reportes-compliance-value">{{ $report['compliance'] }}%</div></div></div>
        <div class="reportes-compliance-ratio">{{ $formatNumber($report['totals']['executed']) }} de {{ $formatNumber($report['totals']['required']) }}</div>
        <p class="muted reportes-compliance-note">Cantidad ejecutada respecto a las intervenciones exigibles del semestre, según su fecha prevista. Cada ocurrencia es independiente.</p>
        <div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $report['compliance'] }}" aria-valuetext="{{ $report['compliance'] }} por ciento de cumplimiento"><div class="progress-bar" style="width: {{ $report['compliance'] }}%"></div></div>
    </div>
    <div class="reportes-metrics" aria-label="Indicadores del periodo">
    @foreach($metrics as $metric)
        <a class="reportes-metric reportes-metric-link {{ $metric[2] ? 'reportes-metric--'.$metric[2] : '' }}" href="{{ route('sgi.dashboard', $periodQuery+['detalle'=>$metric[3]]) }}#sgi-period-detail">
            <span>{{ $metric[1] }}</span><strong data-semester-count="{{ $metric[0] }}">{{ $formatNumber($report['totals'][$metric[0]]) }}</strong><p>{{ $metric[4] }}</p>
        </a>
    @endforeach
    </div>
    @if($report['totals']['without_plan'])<p class="muted">{{ $report['totals']['without_plan'] }} activos sin plan activo: pendientes de definir en el <a href="{{ route('sgi.index') }}">cronograma</a>. No se consideran automáticamente no exigibles.</p>@endif
</section>
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Distribución operativa del semestre</h2><p class="muted panel-section-subtitle">Resumen de las intervenciones según su situación durante el semestre seleccionado.</p></div></div>
    <div class="reportes-distribution-layout"><div class="reportes-distribution-chart-wrap">
        <svg class="reportes-distribution-chart" viewBox="0 0 220 220" role="img" aria-labelledby="sgi-distribution-title sgi-distribution-desc">
            <title id="sgi-distribution-title">Distribución del periodo</title><desc id="sgi-distribution-desc">@foreach($segments as $segment){{ $segment['label'] }}: {{ $segment['value'] }}. @endforeach</desc>
            <circle class="reportes-distribution-track" cx="110" cy="110" r="84"></circle>
            @foreach($segments as $segment)@if($segment['value']>0)
            <a href="{{ route('sgi.dashboard',$periodQuery+['detalle'=>$segment['detail']]) }}#sgi-period-detail" aria-label="{{ $segment['label'] }}: {{ $segment['value'] }}"><circle class="reportes-distribution-segment" cx="110" cy="110" r="84" stroke="{{ $segment['color'] }}" stroke-dasharray="{{ $segment['stroke'] }} {{ $circumference }}" stroke-dashoffset="-{{ $segment['offset'] }}" transform="rotate(-90 110 110)"></circle></a>
            @endif @endforeach
            <circle class="reportes-distribution-hole" cx="110" cy="110" r="58"></circle><text class="reportes-distribution-total" x="110" y="108">{{ $formatNumber($distributionTotal) }}</text><text class="reportes-distribution-caption" x="110" y="132">registros</text>
        </svg>
    </div><div class="reportes-distribution-legend" aria-label="Leyenda del gráfico de distribución">
        @foreach($segments as $segment)<a class="reportes-distribution-link" href="{{ route('sgi.dashboard',$periodQuery+['detalle'=>$segment['detail']]) }}#sgi-period-detail"><span class="reportes-distribution-swatch" style="--swatch-color: {{ $segment['color'] }}"></span><span class="reportes-distribution-copy"><strong>{{ $segment['label'] }}</strong><small>{{ $segment['description'] }}</small></span><span class="reportes-distribution-value">{{ $formatNumber($segment['value']) }}</span></a>@endforeach
    </div></div>
</section>
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Actividad reciente</h2><p class="muted panel-section-subtitle">Últimos movimientos registrados para el periodo consultado.</p></div></div>
    <div class="panel-table-shell">
    @if($report['recent'])<table class="panel-table reportes-activity-table" aria-label="Actividad reciente del periodo consultado"><thead><tr><th>Tipo</th><th>Nombre</th><th>Área</th><th>Fecha</th></tr></thead><tbody>
        @foreach($report['recent'] as $movement)<tr><td><span class="estado-tabla {{ $movement['type']==='Ejecutado' ? 'estado-tabla-exito' : 'estado-tabla-info' }} reportes-activity-badge">{{ $movement['type'] }}</span></td><td class="reportes-activity-name">{{ $movement['name'] }}</td><td class="reportes-activity-area">{{ $movement['area'] }}</td><td class="reportes-activity-date">{{ \Carbon\Carbon::parse($movement['date'])->locale('es')->translatedFormat('j M Y') }}</td></tr>@endforeach
    </tbody></table>
    @else<div class="empty-state reportes-activity-empty" role="status"><span class="empty-state-icon" aria-hidden="true">0</span><div><strong>No hay actividad reciente</strong><p class="muted">No existen movimientos para el periodo consultado.</p></div></div>@endif
    </div>
</section>
<section class="card panel-card" id="sgi-period-detail">
    <details @if(request()->has('detalle')) open @endif><summary>Detalle del periodo · {{ $periodTitle }}</summary>
    @if(in_array($detail,['activos','no_exigibles'],true))
        <p class="muted">{{ $detailRows->total() }} activos en esta consulta.</p><div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / activo</th><th>Área / proceso</th><th>Código</th></tr></thead><tbody>
        @forelse($detailRows as $element)<tr><td>{{ $element->name }}</td><td>{{ $element->area_process }}</td><td>{{ $element->code ?: 'Sin código' }}</td></tr>@empty<tr><td colspan="3">No hay activos en esta consulta.</td></tr>@endforelse
        </tbody></table></div>
    @else
        <p class="muted">{{ $detailRows->total() }} ocurrencias en esta consulta. Las cantidades respetan ampliaciones, cancelaciones y reversiones.</p>
        <div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / activo</th><th>Fecha prevista</th><th>Ejecutados</th><th>Programados</th><th>Pendientes</th><th>Cancelados</th></tr></thead><tbody>
        @forelse($detailRows as $row)<tr><td>{{ $row['snapshot']['element']['name'] }}<br><small>{{ $row['snapshot']['element']['area_process'] ?? '' }}</small></td><td>{{ \Carbon\Carbon::parse($row['end'])->format('d/m/Y') }}</td><td>{{ $row['executed'] }}</td><td>{{ $row['programmed'] }}</td><td>{{ $row['pending'] }}</td><td>{{ $row['cancelled'] }}</td></tr>@empty<tr><td colspan="6">No hay actividades previstas en esta consulta.</td></tr>@endforelse
        </tbody></table></div>
    @endif
    {{ $detailRows->onEachSide(1)->links() }}
    </details>
</section>
