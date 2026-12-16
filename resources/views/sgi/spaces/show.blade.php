@extends('sgi.layout')
@section('title',$space->name.' · SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">{{ $space->name }}</h1>@if($space->site)<p class="module-header-subtitle">{{ $space->site }}</p>@endif</div><a class="btn btn-ghost" href="{{ route('sgi.spaces.index') }}">Volver a espacios</a></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar equipos e intervenciones</h2></div>
<x-panel.live-search :action="route('sgi.spaces.show',$space->id)" name="q" label="Buscar" placeholder="Equipo, identificador SGI o código físico" :value="request('q','')" target="#elements" />
@can('sgi.plan')<div class="sgi-actions">
<button class="btn btn-primary" type="button" data-user-create-open data-space-kind="units">+ Añadir equipo/activo</button>
<button class="btn btn-ghost" type="button" data-user-create-open data-space-kind="group">Registrar conjunto</button>
@if($space->id)<button class="btn btn-ghost" type="button" data-user-create-open data-space-kind="intervention">Añadir intervención del espacio</button>@endif
</div>@endcan
</section>
<section class="card panel-card" id="elements"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Equipos e intervenciones</h2><p class="muted panel-section-subtitle">{{ $spaceElements->count() }} registros</p></div></div>
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Identificador SGI</th><th>Equipo / Activo</th><th>Código físico</th><th>Cantidad</th><th>Planes</th><th>Acción</th></tr></thead><tbody>
@forelse($spaceElements as $element)<tr><td>SGI-{{ str_pad((string)$element->id,6,'0',STR_PAD_LEFT) }}</td><td>{{ $element->name }}@if($element->mode==='space')<br><span class="mini">Intervención del espacio</span>@endif @if(!$element->active)<br><span class="mini">Inactivo</span>@endif</td><td>{{ $element->code ?: 'Sin código' }}</td><td>{{ $element->quantity }}</td><td>{{ $plans->where('element_id',$element->id)->count() }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.element',$element->id) }}">Ver detalle</a></td></tr>
@empty<tr><td colspan="6" class="muted panel-table-empty">No hay registros para esta consulta.</td></tr>@endforelse
</tbody></table></div></section>
@can('sgi.plan')@include('sgi.partials.asset-modal',['spaceContext'=>true])@endcan
@endsection
