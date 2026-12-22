@extends('sgi.layout')
@section('title','Ejecutadas')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Ejecutadas</h1><p class="module-header-subtitle">Historial de intervenciones realizadas.</p></div></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar equipos y activos</h2></div><x-panel.live-search :action="route('sgi.executed')" name="q" label="Buscar actividades" placeholder="Equipo, código, área o ubicación" :value="request('q','')" target="#sgi-executed-list" /></section>
<section class="card panel-card"><div id="sgi-executed-list"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Historial de intervenciones</h2><p class="muted panel-section-subtitle">{{ $rows->total() }} resultados · Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</p></div></div><div class="panel-table-shell"><table class="panel-table sgi-execution-table"><thead><tr><th>Equipo / Activo</th><th>Área / Proceso</th><th>Intervención</th><th>Fecha programada</th><th>Fecha de ejecución</th><th>Realizado por</th><th>Observaciones</th><th>Constancia</th><th>Acciones</th></tr></thead><tbody>
@forelse($rows as $row)<tr>
<td>{{ $row->snapshot['element']['name'] }}</td>
<td>{{ $row->snapshot['element']['area_process'] ?? 'Sin registrar' }}</td>
<td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'] }}</td>
<td>{{ \Carbon\Carbon::parse($row->scheduled_on)->format('d/m/Y') }}</td><td>{{ \Carbon\Carbon::parse($row->executed_on)->format('d/m/Y') }}</td><td>{{ $row->performed_by }}</td>
<td><div class="sgi-note-preview">@if(trim($row->observations ?? '')!==''){{ \Illuminate\Support\Str::limit($row->observations,100) }}@else Sin observaciones registradas @endif</div></td>
<td>@if($row->evidence_path)<a class="btn btn-ghost" href="{{ route('sgi.evidence',$row->id) }}">Ver PDF</a>@else PDF no adjunto @endif</td>
<td>
    @if($row->reversed_at)<p>Revertida el {{ $row->reversed_on }} por {{ $row->reversal_actor }}: {{ $row->reversal_reason }}</p>@endif
    <x-panel.action-menu menu-id="sgi-execution-actions-{{ $row->id }}" label="Acciones de la actividad ejecutada"
        :actions="[
            ['label'=>'Ver detalle','href'=>route('sgi.elements.observations',['id'=>$row->snapshot['element']['id'],'execution'=>$row->id])],
            ['label'=>'Historial del activo','href'=>route('sgi.elements.observations',$row->snapshot['element']['id'])],
        ]" />
    @can('sgi.reverse')
    @if(!$row->reversed_at && isset($row->snapshot['cycle_window']))
    <form method="POST" action="{{ route('sgi.reverse',$row->id) }}" onsubmit="return confirm('¿Revertir esta ejecución?');">
        @csrf
        <label>Motivo de reversión <input name="reason" required maxlength="1000"></label>
        <button type="submit" class="btn btn-ghost">Revertir</button>
    </form>
    @endif
    @endcan
</td></tr>
@empty<tr><td class="muted panel-table-empty" colspan="9">No hay ejecuciones registradas para esta consulta.</td></tr>@endforelse
</tbody></table></div>@if($rows->hasPages())<nav class="sgi-actions" aria-label="Páginas de ejecutados">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif</div></section>
@endsection
