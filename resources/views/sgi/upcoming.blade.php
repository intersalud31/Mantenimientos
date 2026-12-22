@extends('sgi.layout')
@section('title','Por programar')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Por programar</h1><p class="module-header-subtitle">Intervenciones pendientes de programación.</p></div></section>
@if(count($reviewPlans))
<section class="card panel-card" role="status"><h2 class="panel-section-title">Planes pendientes de revisión</h2><p>Estos planes conservan sus registros, pero no se proponen nuevas fechas mientras exista información incompleta o por conciliar.</p>
<ul>@foreach($reviewPlans as $review)<li>{{ $review['name'] }}@if($review['code']) · {{ $review['code'] }}@endif · {{ $review['intervention'] }} · Plan {{ $review['plan_id'] }}: {{ $review['status']==='incomplete' ? 'datos incompletos' : 'requiere conciliación' }}. <a href="{{ route('sgi.index',['plan_edit'=>$review['plan_id']]) }}">Ver plan</a></li>@endforeach</ul></section>
@endif
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Buscar equipos y activos</h2><p class="muted panel-section-subtitle">Incluye vencidas y previstas hasta el {{ \Carbon\Carbon::parse($until)->format('d/m/Y') }}.</p></div></div>
<x-panel.live-search :action="route('sgi.upcoming')" name="q" label="Buscar actividades" placeholder="Equipo, código de activo, área o ubicación" :value="request('q','')" target="#sgi-upcoming-list" />
</section>
<section class="card panel-card"><div id="sgi-upcoming-list"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Por programar</h2><p class="muted panel-section-subtitle">{{ $rows->total() }} resultados · Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / Activo</th><th>Área / Proceso</th><th>Intervención</th><th>Fecha prevista</th><th>Cantidad pendiente</th><th>Programación</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row->snapshot['element']['name'] }}@if(!empty($row->snapshot['element']['code']))<br>{{ $row->snapshot['element']['code'] }}@endif</td><td>{{ $row->snapshot['element']['area_process'] ?? 'Sin registrar' }}</td><td>{{ ['M Preventivo'=>'Mantenimiento preventivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'] }}</td><td data-sgi-expected-date="{{ $row->scheduled_end }}"><time datetime="{{ $row->scheduled_end }}">{{ \Carbon\Carbon::parse($row->scheduled_end)->format('d/m/Y') }}</time>@if($row->overdue)<br><span class="badge-area">Vencida</span>@endif</td><td>{{ $row->totals['pending'] }}</td><td>@can('sgi.plan')<button type="button" class="btn" data-open-maintenance-modal data-maintenance-target="programar" data-maintenance-id="{{ \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['key'=>$row->occurrence_key,'version'=>$row->current_plan_version ?? $row->snapshot['plan']['version']],JSON_THROW_ON_ERROR)) }}" data-maintenance-suggested-date="{{ $row->scheduled_end }}" data-maintenance-programmed-date="{{ $row->scheduled_end }}">Programar</button>@endcan</td></tr>
@empty<tr><td class="muted panel-table-empty" colspan="6">No hay inspecciones o mantenimientos preventivos pendientes en este horizonte. Revisa la fecha de inicio y el estado de sus planes.</td></tr>@endforelse
</tbody></table></div>
@if($rows->hasPages())<nav class="sgi-actions" aria-label="Páginas de próximos">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif
</div></section>
@can('sgi.plan') @include('sgi.program-modal') @endcan
@endsection
