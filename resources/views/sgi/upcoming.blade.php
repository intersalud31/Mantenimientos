@extends('sgi.layout')
@section('title','Próximos SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><p class="module-header-kicker">Operación</p><h1 class="module-header-title">Próximos</h1><p class="module-header-subtitle">Inspecciones y mantenimientos preventivos pendientes.</p></div></section>
<section class="card panel-card"><div class="users-module-shell users-module-shell--head"><div class="users-toolbar users-toolbar--integrated"><div><p class="section-kicker">Gestión</p><h2 class="panel-section-title">Buscar actividades</h2><p class="muted panel-section-subtitle">Vencidas y previstas hasta el {{ \Carbon\Carbon::parse($until)->format('d/m/Y') }}.</p></div></div>
<x-panel.live-search :action="route('sgi.upcoming')" name="q" label="Buscar actividades" placeholder="Equipo, código de activo, área o ubicación" :value="request('q','')" target="#sgi-upcoming-list" />
</div></section>
<section class="card panel-card"><div id="sgi-upcoming-list"><div class="panel-card-header"><div class="panel-title-block"><p class="section-kicker">Listado</p><h2 class="panel-section-title">Actividades pendientes de programación</h2><p class="muted panel-section-subtitle">Total: {{ $rows->total() }} · Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / Activo</th><th>Área / Proceso</th><th>Intervención</th><th>Fecha o periodo previsto</th><th>Cantidad pendiente</th><th>Programación</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row->snapshot['element']['name'] }}@if(!empty($row->snapshot['element']['code']))<br>{{ $row->snapshot['element']['code'] }}@endif</td><td>{{ $row->snapshot['element']['area_process'] ?? 'Sin registrar' }}</td><td>{{ ['M Preventivo'=>'Mantenimiento preventivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'] }}</td><td>{{ \Carbon\Carbon::parse($row->scheduled_start)->format('d/m/Y') }}@if($row->scheduled_start!==$row->scheduled_end) — {{ \Carbon\Carbon::parse($row->scheduled_end)->format('d/m/Y') }}@endif @if($row->overdue)<br><span class="badge-area">Vencida</span>@endif</td><td>{{ $row->totals['pending'] }}</td><td>@can('sgi.plan')<button type="button" class="btn" data-open-maintenance-modal data-maintenance-target="programar" data-maintenance-id="{{ \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['key'=>$row->occurrence_key,'version'=>$row->current_plan_version ?? $row->snapshot['plan']['version']],JSON_THROW_ON_ERROR)) }}" data-maintenance-suggested-date="{{ $row->scheduled_start }}" data-maintenance-programmed-date="{{ $row->scheduled_start }}">Programar</button>@endcan</td></tr>
@empty<tr><td colspan="6">No hay inspecciones o mantenimientos preventivos pendientes en este horizonte. Revisa la fecha de inicio y el estado de sus planes.</td></tr>@endforelse
</tbody></table></div>
@if($rows->hasPages())<nav class="sgi-actions" aria-label="Páginas de próximos">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif
</div></section>
@can('sgi.plan') @include('sgi.program-modal') @endcan
@endsection
