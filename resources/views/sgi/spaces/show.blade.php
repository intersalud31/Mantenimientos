@extends('sgi.layout')
@section('title',$space->name.' · SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">{{ $space->name }}</h1>@if($space->site)<p class="module-header-subtitle">{{ $space->site }}</p>@endif</div><a class="btn btn-ghost" href="{{ route('sgi.spaces.index') }}">Volver a ubicaciones</a></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar equipos e intervenciones</h2></div>
<x-panel.live-search :action="route('sgi.spaces.show',$space->id)" name="q" label="Buscar" placeholder="Equipo, identificador SGI, código, área o sede" :value="request('q','')" target="#elements" />
</section>
<div id="elements">
@if(!$space->id)<p class="muted">La ubicación registrada es una referencia histórica, no una ubicación asignada. Abre la ficha para revisar cada vínculo.</p>@endif
<section class="card panel-card"><div class="panel-card-header"><h2 class="panel-section-title">Equipos y activos</h2></div>
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Identificador SGI</th><th>Equipo / Activo</th><th>Código físico</th>@if(!$space->id)<th>Ubicación registrada</th>@endif<th>Cantidad</th><th>Planes</th><th>Acción</th></tr></thead><tbody>
@forelse($spaceElements->filter(fn ($element) => $element->mode !== 'space') as $element)
<tr><td>SGI-{{ str_pad((string)$element->id,6,'0',STR_PAD_LEFT) }}</td><td>{{ $element->name }} @if(!$element->active)<span class="mini">Inactivo</span>@endif</td><td>{{ $element->code ?: 'Sin código' }}</td>
@if(!$space->id)<td>{{ $element->area_process ?: 'Sin área' }} @if($element->location)<br><span class="mini">{{ $element->location }}</span>@endif</td>@endif
<td>{{ $element->quantity }}</td><td>{{ $plans->where('element_id',$element->id)->count() }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.element',$element->id) }}{{ $element->mode==='quantity' && $element->active ? '#quantity' : '' }}">{{ !$space->id && $element->active ? 'Revisar y asignar' : ($element->mode==='quantity' && $element->active && \Illuminate\Support\Facades\Gate::allows('sgi.plan') ? 'Ajustar cantidad' : 'Ver detalle') }}</a></td></tr>
@empty<tr><td colspan="{{ $space->id ? 6 : 7 }}" class="muted panel-table-empty">No hay equipos o activos para esta consulta.</td></tr>@endforelse
</tbody></table></div></section>
<section class="card panel-card"><div class="panel-card-header"><h2 class="panel-section-title">Mantenimientos e inspecciones de la ubicación</h2></div>
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Actividad</th>@if(!$space->id)<th>Lugar de la actividad</th>@endif<th>Plan</th><th>Acción</th></tr></thead><tbody>
@forelse($spaceElements->filter(fn ($element) => $element->mode === 'space') as $element)
@php($planCount=$plans->where('element_id',$element->id)->count())
<tr><td>{{ $element->name }} @if(!$element->active)<span class="mini">Inactivo</span>@endif</td>@if(!$space->id)<td>{{ $element->area_process ?: 'Sin registrar' }} @if($element->location)<br><span class="mini">{{ $element->location }}</span>@endif</td>@endif
<td>{{ $planCount ? $planCount.' '.($planCount===1 ? 'plan' : 'planes') : 'Sin plan' }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.element',$element->id) }}">Ver detalle</a> @if(!$planCount && $element->active) @can('sgi.plan')<a class="btn btn-ghost" href="{{ route('sgi.index',['element_edit'=>$element->id]) }}#element-form">Definir plan</a>@endcan @endif</td></tr>
@empty<tr><td colspan="{{ $space->id ? 3 : 4 }}" class="muted panel-table-empty">No hay actividades de ubicación para esta consulta.</td></tr>@endforelse
</tbody></table></div></section>
</div>
@endsection
