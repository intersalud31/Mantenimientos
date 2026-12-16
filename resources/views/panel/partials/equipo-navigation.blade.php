<style>
.equipment-tabs { display:flex; gap:8px; border-bottom:1px solid #dce5f2; padding-bottom:12px; flex-wrap:wrap; }
.equipment-tabs a { padding:10px 16px; border-radius:10px; color:#42546d; text-decoration:none; font-weight:600; }
.equipment-tabs a[aria-current="page"] { background:#eaf0ff; color:#1d4ed8; }
.equipment-tabs a:focus-visible { outline:2px solid #2563eb; outline-offset:3px; }
</style>
<nav class="equipment-tabs" aria-label="Ficha del equipo">
    <a href="{{ route('panel.equipo.observaciones', ['id'=>$equipment->id] + request()->only('page','area_id','q_usuarios','estado_usuario','asignacion')) }}" @if(request()->routeIs('panel.equipo.observaciones')) aria-current="page" @endif>Observaciones</a>
    <a href="{{ route('panel.equipo.asignaciones', ['id'=>$equipment->id] + request()->only('page','area_id','q_usuarios','estado_usuario','asignacion')) }}" @if(request()->routeIs('panel.equipo.asignaciones')) aria-current="page" @endif>Asignaciones</a>
</nav>
