@extends('sgi.layout')
@section('title','Espacios SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Espacios</h1></div></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar espacios</h2>@can('sgi.plan')<button type="button" class="btn btn-primary" data-user-create-open>+ Añadir espacio</button>@endcan</div>
<x-panel.live-search :action="route('sgi.spaces.index')" name="q" label="Buscar espacios" placeholder="Sala, oficina o sede" :value="request('q','')" target="#spaces-list" />
</section>
<section class="card panel-card" id="spaces-list"><div class="panel-card-header"><h2 class="panel-section-title">Salas, oficinas y áreas</h2></div>
@if($unlocated > 0)<p class="muted">{{ $unlocated }} registros sin espacio asignado. Su ubicación original se conserva; revísalos individualmente antes de vincularlos.</p>@endif
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Espacio</th><th>Sede</th><th>Registros</th><th>Acción</th></tr></thead><tbody>
@foreach($spaceRows as $row)<tr><td>{{ $row['space']->name }}</td><td>{{ $row['space']->site ?: 'Sin sede registrada' }}</td><td>{{ $row['elements'] }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.show',$row['space']->id) }}">Ver espacio</a></td></tr>@endforeach
<tr><td>Sin espacio asignado</td><td>—</td><td>{{ $unlocated }}</td><td><a class="btn btn-ghost" href="{{ route('sgi.spaces.show',0) }}">Ver equipos</a></td></tr>
</tbody></table></div></section>
@can('sgi.plan')
<div class="user-modal-shell" data-user-create-modal @if(old('name')) aria-hidden="false" @else hidden aria-hidden="true" @endif><div class="user-modal-backdrop" data-user-create-close></div><div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="space-create-title" tabindex="-1">
<div class="user-modal-header"><h2 class="panel-section-title-lg" id="space-create-title">Añadir espacio</h2><button type="button" class="btn btn-ghost" data-user-create-close>Cerrar</button></div>
<form method="post" action="{{ route('sgi.spaces.store') }}" data-sgi-form data-space-create>@csrf<input type="hidden" name="request_id" value="{{ old('request_id',(string)\Illuminate\Support\Str::uuid()) }}">
<div class="sgi-grid"><label>Nombre del espacio<input name="name" maxlength="160" required value="{{ old('name') }}"></label><label>Sede<input name="site" maxlength="200" value="{{ old('site') }}"></label></div><div class="sgi-actions"><button class="btn btn-primary" type="submit">Guardar espacio</button></div>
</form></div></div>
@endcan
@endsection
