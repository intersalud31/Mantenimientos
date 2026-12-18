@extends('sgi.layout')
@section('title',$space->name.' · SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">{{ $space->name }}</h1>@if($space->site)<p class="module-header-subtitle">{{ $space->site }}</p>@endif</div><a class="btn btn-ghost" href="{{ route('sgi.spaces.index') }}">Volver a ubicaciones</a></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar equipos e intervenciones</h2></div>
<x-panel.live-search :action="route('sgi.spaces.show',$space->id)" name="q" label="Buscar" placeholder="Equipo, identificador SGI, código, área o sede" :value="request('q','')" target="#elements" />
@can('sgi.plan')<div class="sgi-actions">
<button class="btn btn-primary" type="button" data-user-create-open data-space-kind="units">+ Añadir equipo/activo</button>
<button class="btn btn-ghost" type="button" data-user-create-open data-space-kind="group">Registrar conjunto</button>
@if($space->id)<button class="btn btn-ghost" type="button" data-user-create-open data-space-kind="intervention">Añadir intervención de la ubicación</button>@endif
</div>@endcan
</section>
<section class="card panel-card" id="elements"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Equipos e intervenciones</h2><p class="muted panel-section-subtitle">{{ $spaceElements->count() }} elementos registrados</p></div></div>
@if(!$space->id)<p class="muted">La ubicación registrada es una referencia histórica, no una ubicación asignada. Abre la ficha para revisar cada vínculo.</p>@endif
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Identificador SGI</th><th>Equipo / Activo</th><th>Código físico</th>@if(!$space->id)<th>Ubicación registrada</th>@endif<th>Cantidad</th><th>Planes</th><th>Acción</th></tr></thead><tbody>
@forelse($spaceElements as $element)<tr><td>SGI-{{ str_pad((string)$element->id,6,'0',STR_PAD_LEFT) }}</td><td>{{ $element->name }}@if($element->mode==='space')<br><span class="mini">Intervención del espacio</span>@endif @if(!$element->active)<br><span class="mini">Inactivo</span>@endif</td><td>{{ $element->code ?: 'Sin código' }}</td>@if(!$space->id)<td>{{ $element->area_process ?: 'Sin área' }}@if($element->location)<br><span class="mini">{{ $element->location }}</span>@endif</td>@endif<td>{{ $element->quantity }}</td><td>{{ $plans->where('element_id',$element->id)->count() }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.element',$element->id) }}{{ $element->mode==='quantity' && $element->active ? '#quantity' : '' }}">{{ !$space->id && $element->active && $element->mode!=='space' ? 'Revisar y asignar' : ($element->mode==='quantity' && $element->active && \Illuminate\Support\Facades\Gate::allows('sgi.plan') ? 'Ajustar cantidad' : 'Ver detalle') }}</a></td></tr>
@empty<tr><td colspan="{{ $space->id ? 6 : 7 }}" class="muted panel-table-empty">No hay registros para esta consulta.</td></tr>@endforelse
</tbody></table></div></section>
@can('sgi.plan')@include('sgi.partials.asset-modal',['spaceContext'=>true])@endcan
@endsection
