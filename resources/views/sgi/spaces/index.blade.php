@extends('sgi.layout')
@section('title','Inventario por ubicación')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Inventario por ubicación</h1></div></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar ubicaciones</h2>@can('sgi.plan')<button type="button" class="btn btn-primary" data-user-create-open>+ Añadir ubicación</button>@endcan</div>
<x-panel.live-search :action="route('sgi.spaces.index')" name="q" label="Buscar ubicaciones" placeholder="Nombre de la ubicación o sede" :value="request('q','')" target="#spaces-list" />
</section>
<section class="card panel-card" id="spaces-list"><div class="panel-card-header"><h2 class="panel-section-title">Ubicaciones registradas</h2></div>
@if($unlocated > 0)<p class="muted">{{ $unlocated }} elementos sin ubicación asignada. Su ubicación original se conserva; revísalos individualmente antes de vincularlos.</p>@endif
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Ubicación</th><th>Sede</th><th>Elementos registrados</th><th>Acción</th></tr></thead><tbody>
@foreach($spaceRows as $row)<tr><td>{{ $row['space']->name }}</td><td>{{ $row['space']->site ?: 'Sin sede registrada' }}</td><td>{{ $row['elements'] }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.show',$row['space']->id) }}">Ver inventario</a></td></tr>@endforeach
<tr><td>Sin ubicación asignada</td><td>—</td><td>{{ $unlocated }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.show',0) }}">Ver inventario</a></td></tr>
</tbody></table></div></section>
@can('sgi.plan')
<div class="user-modal-shell" data-user-create-modal @if(old('name')) aria-hidden="false" @else hidden aria-hidden="true" @endif><div class="user-modal-backdrop" data-user-create-close></div><div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="space-create-title" tabindex="-1">
<div class="user-modal-header"><h2 class="panel-section-title-lg" id="space-create-title">Añadir ubicación</h2><button type="button" class="btn btn-ghost" data-user-create-close>Cerrar</button></div>
<form method="post" action="{{ route('sgi.spaces.store') }}" data-sgi-form data-space-create>@csrf<input type="hidden" name="q" value="{{ request('q','') }}"><input type="hidden" name="request_id" value="{{ old('request_id',(string)\Illuminate\Support\Str::uuid()) }}">
<div class="sgi-grid"><label>Nombre de la ubicación<input name="name" maxlength="160" required value="{{ old('name') }}"></label><label>Sede<input name="site" maxlength="200" value="{{ old('site') }}"></label></div><div class="sgi-actions"><button class="btn btn-primary" type="submit">Guardar ubicación</button></div>
</form></div></div>
@endcan
@endsection
