@extends('sgi.layout')
@section('title','Por programar')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Por programar</h1><p class="module-header-subtitle">Intervenciones pendientes de programación.</p></div></section>
@if(count($reviewPlans))
<section class="card panel-card" role="status"><h2 class="panel-section-title">Planes pendientes de revisión</h2><p>Estos planes conservan sus registros, pero no se proponen nuevas fechas mientras exista información incompleta o por conciliar.</p>
<ul>@foreach($reviewPlans as $review)<li>{{ $review['name'] }}@if($review['code']) · {{ $review['code'] }}@endif · {{ $review['intervention'] }} · Plan {{ $review['plan_id'] }}: {{ $review['status']==='incomplete' ? 'datos incompletos' : 'requiere conciliación' }}. <a href="{{ route('sgi.index',['plan_edit'=>$review['plan_id']]) }}">Ver plan</a></li>@endforeach</ul></section>
@endif
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Buscar equipos y activos</h2></div></div>
<div class="sgi-upcoming-filters">
<x-panel.live-search :action="route('sgi.upcoming')" name="q" label="Buscar actividades" placeholder="Equipo, código de activo, área o ubicación" :value="request('q','')" target="#sgi-upcoming-list"><x-slot:hidden><input type="hidden" name="mes" value="{{ $selectedMonth }}"></x-slot:hidden></x-panel.live-search>
<div data-sgi-month-filter><form method="GET" action="{{ route('sgi.upcoming') }}" class="sgi-upcoming-month"><label class="panel-filter-field" for="sgi-mes"><span class="sgi-month-label">Mes previsto</span><select id="sgi-mes" name="mes"><option value="todos" @selected($selectedMonth==='todos')>Todos</option>@foreach($months as $month)<option value="{{ $month['value'] }}" @selected($month['value']===$selectedMonth)>{{ ucfirst($month['label']) }}</option>@endforeach</select></label><input type="hidden" name="q" value="{{ request('q','') }}"><button class="btn secondary" type="submit">Ver mes</button></form></div>
</div></section>
<section class="card panel-card"><div id="sgi-upcoming-list">@if($overdueCount)<p class="muted">Hay {{ $overdueCount }} intervención(es) vencida(s). Selecciona su mes para revisarlas.</p>@endif
<div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Por programar</h2><p class="muted panel-section-subtitle">{{ $rows->total() }} resultados · Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / Activo</th><th>Área / Proceso</th><th>Intervención</th><th>Fecha prevista</th><th>Cantidad pendiente</th><th>Programación</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row->snapshot['element']['name'] }}<br><span class="mini">SGI-{{ str_pad((string)$row->snapshot['element']['id'],6,'0',STR_PAD_LEFT) }}</span>@if(!empty($row->snapshot['element']['code']))<br>{{ $row->snapshot['element']['code'] }}@endif</td><td>{{ $row->snapshot['element']['area_process'] ?? 'Sin registrar' }}</td><td>{{ ['M Preventivo'=>'Mantenimiento preventivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'] }}</td><td data-sgi-expected-date="{{ $row->scheduled_end }}"><time datetime="{{ $row->scheduled_end }}">{{ \Carbon\Carbon::parse($row->scheduled_end)->format('d/m/Y') }}</time>@if($row->overdue)<br><span class="badge-area">Vencida</span>@endif</td><td>{{ $row->totals['pending'] }}</td><td>@can('sgi.plan')<button type="button" class="btn" data-open-maintenance-modal data-maintenance-target="programar" data-maintenance-id="{{ \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['key'=>$row->occurrence_key,'version'=>$row->current_plan_version ?? $row->snapshot['plan']['version']],JSON_THROW_ON_ERROR)) }}" data-maintenance-suggested-date="{{ $row->scheduled_end }}" data-maintenance-programmed-date="{{ $row->scheduled_end }}">Programar</button>@endcan</td></tr>
@empty<tr><td class="muted panel-table-empty" colspan="6">No hay intervenciones por programar para los filtros seleccionados.</td></tr>@endforelse
</tbody></table></div>
@if($rows->hasPages())<nav class="sgi-actions" aria-label="Páginas de próximos">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif
</div></section>
@can('sgi.plan') @include('sgi.program-modal') @endcan
@endsection
