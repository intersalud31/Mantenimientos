@extends('sgi.layout')
@section('title','Ejecutados SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Ejecutados</h1><p class="module-header-subtitle">Historial de inspecciones y mantenimientos realizados.</p></div></section>
<section class="card panel-card"><h2 class="panel-section-title">Buscar actividades ejecutadas</h2><x-panel.live-search :action="route('sgi.executed')" name="q" label="Buscar actividades" placeholder="Equipo, código, área o ubicación" :value="request('q','')" target="#sgi-executed-list" /></section>
<section class="card panel-card"><div id="sgi-executed-list"><h2 class="panel-section-title">Actividades ejecutadas</h2><p class="muted">Total: {{ $rows->total() }}</p><div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / Activo</th><th>Área / Proceso</th><th>Intervención</th><th>Fecha programada</th><th>Fecha de ejecución</th><th>Realizado por</th><th>Observaciones</th><th>Constancia</th><th>Acciones</th></tr></thead><tbody>
@forelse($rows as $row)<tr>
<td>{{ $row->snapshot['element']['name'] }}</td>
<td>{{ $row->snapshot['element']['area_process'] ?? 'Sin registrar' }}</td>
<td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'] }}</td>
<td>{{ \Carbon\Carbon::parse($row->scheduled_on)->format('d/m/Y') }}</td><td>{{ \Carbon\Carbon::parse($row->executed_on)->format('d/m/Y') }}</td><td>{{ $row->performed_by }}</td>
<td><div class="sgi-note-preview">@if(trim($row->observations ?? '')!==''){{ \Illuminate\Support\Str::limit($row->observations,100) }}@else Sin observaciones @endif</div></td>
<td>@if($row->evidence_path)<a class="btn btn-ghost" href="{{ route('sgi.evidence',$row->id) }}">Ver PDF</a>@else Sin constancia @endif</td>
<td>
    <x-panel.action-menu menu-id="sgi-execution-actions-{{ $row->id }}" label="Acciones de la actividad ejecutada"
        :actions="[
            ['label'=>'Ver detalle','href'=>route('sgi.elements.observations',['id'=>$row->snapshot['element']['id'],'execution'=>$row->id])],
            ['label'=>'Historial del activo','href'=>route('sgi.elements.observations',$row->snapshot['element']['id'])],
        ]" />
</td></tr>
@empty<tr><td colspan="9">No hay actividades ejecutadas.</td></tr>@endforelse
</tbody></table></div>@if($rows->hasPages())<nav class="sgi-actions" aria-label="Páginas de ejecutados">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif</div></section>
@endsection
