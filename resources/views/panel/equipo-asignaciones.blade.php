<!doctype html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Historial de asignaciones</title>
@include('panel.partials.dashboard-modern-styles')
@include('panel.partials.hechos-saas-overrides')
@include('panel.partials.usuarios-saas-overrides')
</head><body class="dashboard-modern">
@include('panel.partials.topbar-saas',['activeRoute'=>'panel.usuarios','pageTitle'=>'Historial de asignaciones','showModuleContext'=>false])
<main class="wrap">
<section class="module-header"><div class="module-header-copy"><p class="module-header-kicker">Tecnología</p><h1 class="module-header-title">Historial de asignaciones</h1><p class="module-header-subtitle">Activo {{ $equipment->codigo_activo }} · Serial {{ $equipment->serial_equipo }}</p></div><a class="btn btn-ghost" href="{{ route('panel.usuarios',['q_usuarios'=>$equipment->codigo_activo]) }}">Volver al equipo</a></section>
@if(session('panel_message'))<div class="notice" role="status">{{ session('panel_message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card panel-card"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Quién ha tenido este equipo</h2><p class="muted panel-section-subtitle">El fin de una asignación corresponde a la fecha de entrega al siguiente responsable. Las fechas anteriores desconocidas no se calculan automáticamente.</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Responsable</th><th>Desde</th><th>Hasta / entrega</th><th>Asignación</th></tr></thead><tbody>
@foreach($periods as $period)<tr><td>{{ $period['name'] }}</td><td>{{ $period['from'] ? \Carbon\Carbon::parse($period['from'])->format('d/m/Y') : 'Fecha de inicio no registrada' }}</td><td>{{ $period['until'] ? \Carbon\Carbon::parse($period['until'])->format('d/m/Y') : 'Actual' }}</td><td>{{ $period['until'] ? 'Anterior' : 'Vigente' }}</td></tr>@endforeach
</tbody></table></div></section>
<section class="card panel-card"><h2 class="panel-section-title">Reasignar equipo</h2><p class="muted">Responsable actual: {{ $equipment->nombre }}. La reasignación conserva el computador y todos sus mantenimientos.</p>
<form method="post" action="{{ route('panel.equipo.reasignar',$equipment->id) }}">@csrf
<input type="hidden" name="last_id" value="{{ $lastId }}"><input type="hidden" name="expected_name" value="{{ $equipment->nombre }}"><input type="hidden" name="request_id" value="{{ old('request_id',(string)\Illuminate\Support\Str::uuid()) }}">
<div class="user-modal-grid"><div class="field"><label for="assignment-name">Nuevo responsable</label><input id="assignment-name" name="nombre" maxlength="150" required value="{{ old('nombre') }}" autocomplete="name"></div><div class="field"><label for="assignment-date">Fecha de entrega</label><input id="assignment-date" name="fecha_inicio" type="date" required max="{{ now('America/Bogota')->format('Y-m-d') }}" value="{{ old('fecha_inicio',now('America/Bogota')->format('Y-m-d')) }}"></div></div>
<div class="field-actions"><button class="btn btn-primary" type="submit" @disabled(!$equipment->estado_usuario)>Reasignar equipo</button></div>
@if(!$equipment->estado_usuario)<p class="muted">Active el equipo en Usuarios antes de reasignarlo.</p>@endif
</form></section></main></body></html>
