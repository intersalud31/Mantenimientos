<!doctype html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Activación de equipos</title>
@include('panel.partials.dashboard-modern-styles')
@include('panel.partials.hechos-saas-overrides')
@include('panel.partials.usuarios-saas-overrides')
<style>
.equipment-admin-confirm { display:flex; align-items:center; flex-wrap:wrap; gap:12px; }
.equipment-admin-confirm label { display:flex; align-items:center; gap:8px; margin:0; }
body.dashboard-modern .equipment-admin-confirm input[type=checkbox] { width:18px; height:18px; min-height:18px; }
</style>
</head><body class="dashboard-modern">
@include('panel.partials.topbar-saas',['activeRoute'=>'panel.configuracion.equipos','showModuleContext'=>false])
<main class="wrap">
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Activación de equipos</h1><p class="module-header-subtitle">Activar o desactivar no cambia el responsable ni la disponibilidad del equipo.</p></div></section>
@if(session('panel_message'))<div class="notice" role="status">{{ session('panel_message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ implode(' ', $errors->all()) }}</div>@endif
<section class="card panel-card">
<x-panel.live-search :action="route('panel.configuracion.equipos')" name="q" label="Buscar equipos" placeholder="Responsable, código de activo, serial o área" :value="$busqueda" target="#equipment-admin-results">
<x-slot:hidden><label class="panel-filter-field" for="equipment-admin-state"><span>Estado del inventario</span><select id="equipment-admin-state" name="estado_usuario" data-panel-filter-live-field><option value="">Todos</option><option value="1" @selected($estadoFiltro===1)>Activos</option><option value="0" @selected($estadoFiltro===0)>Inactivos</option></select></label></x-slot:hidden>
</x-panel.live-search>
</section>
<section class="card panel-card" id="equipment-admin-results">
<div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Equipos</h2><p class="muted panel-section-subtitle">{{ count($equipos) }} {{ count($equipos)===1 ? 'equipo' : 'equipos' }}</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Responsable</th><th>Código de activo</th><th>Serial</th><th>Área</th><th>Estado</th><th>Acción administrativa</th></tr></thead><tbody>
@forelse($equipos as $equipo)
<tr><td>{{ $equipo['disponible'] ? 'Sin asignar' : $equipo['nombre'] }}</td><td>{{ $equipo['codigo_activo'] }}</td><td>{{ $equipo['serial_equipo'] }}</td><td>{{ $equipo['area_nombre'] }}</td><td>{{ $equipo['estado_usuario'] ? 'Activo' : 'Inactivo' }}</td><td>
@can('manage-equipment-state')
<form class="equipment-admin-confirm" method="post" action="{{ route('panel.usuarios.estado') }}">@csrf
<input type="hidden" name="usuario_id" value="{{ $equipo['id'] }}"><input type="hidden" name="nuevo_estado" value="{{ $equipo['estado_usuario'] ? 0 : 1 }}"><input type="hidden" name="estado_esperado" value="{{ $equipo['estado_usuario'] }}">
<input type="hidden" name="q" value="{{ $busqueda }}"><input type="hidden" name="estado_usuario" value="{{ $estadoFiltro }}">
<label><input type="checkbox" name="confirmar_estado" value="1" required><span>Confirmar {{ $equipo['estado_usuario'] ? 'desactivación' : 'activación' }} del {{ $equipo['codigo_activo'] }}</span></label>
<button type="submit" class="btn btn-ghost">{{ $equipo['estado_usuario'] ? 'Desactivar equipo' : 'Activar equipo' }}</button>
</form>
@endcan
</td></tr>
@empty<tr><td colspan="6" class="muted panel-table-empty">No hay equipos para esta consulta.</td></tr>@endforelse
</tbody></table></div>
</section></main></body></html>
