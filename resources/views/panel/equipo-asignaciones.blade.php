<!doctype html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Historial de asignaciones</title>
@include('panel.partials.dashboard-modern-styles')
@include('panel.partials.hechos-saas-overrides')
@include('panel.partials.usuarios-saas-overrides')
<style>.equipment-return-confirm { display:flex; align-items:center; gap:10px; margin:16px 0; } .equipment-return-confirm input[type="checkbox"] { width:18px; height:18px; min-height:18px; flex:0 0 18px; margin:0; }</style>
</head><body class="dashboard-modern">
@include('panel.partials.topbar-saas',['activeRoute'=>'panel.usuarios','pageTitle'=>'Historial de asignaciones','showModuleContext'=>false])
<main class="wrap">
<section class="module-header"><div class="module-header-copy"><p class="module-header-kicker">Tecnología</p><h1 class="module-header-title">Historial de asignaciones</h1><p class="module-header-subtitle">Activo {{ $equipment->codigo_activo }} · Serial {{ $equipment->serial_equipo }}</p></div><a class="btn btn-ghost" href="{{ route('panel.usuarios',['q_usuarios'=>$equipment->codigo_activo]) }}">Volver al equipo</a></section>
@if(session('panel_message'))<div class="notice" role="status">{{ session('panel_message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="card panel-card"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Quién ha tenido este equipo</h2><p class="muted panel-section-subtitle">El fin de una asignación corresponde a la fecha de entrega al siguiente responsable. Las fechas anteriores desconocidas no se calculan automáticamente.</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Responsable</th><th>Desde</th><th>Hasta / entrega</th><th>Asignación</th></tr></thead><tbody>
@foreach($periods as $period)<tr><td>{{ $period['name'] }}@if($period['email'] ?? null)<br><small class="muted">{{ $period['email'] }}</small>@endif</td><td>{{ $period['from'] ? \Carbon\Carbon::parse($period['from'])->format('d/m/Y') : 'Fecha de inicio no registrada' }}</td><td>{{ $period['until'] ? \Carbon\Carbon::parse($period['until'])->format('d/m/Y') : 'Actual' }}</td><td>{{ ($period['returned'] ?? false) ? 'Disponible' : ($period['until'] ? 'Anterior' : 'Vigente') }}</td></tr>@endforeach
</tbody></table></div></section>
@if($ready)
<section class="card panel-card"><h2 class="panel-section-title">{{ $available ? 'Asignar equipo disponible' : 'Reasignar equipo' }}</h2>
<p class="muted">Responsable actual: {{ $available ? 'Sin responsable' : $equipment->nombre }}. El código, serial, origen y mantenimientos se conservan.</p>
<form method="post" action="{{ route('panel.equipo.reasignar',$equipment->id) }}" data-assignment-form>@csrf
@include('panel.partials.asignacion-precondiciones')
<input type="hidden" name="accion" value="asignar">
<input type="hidden" name="expected_recipient" value="" data-recipient-name>
<div class="user-modal-grid">
<div class="field"><label for="recipient-search">Buscar persona</label><input id="recipient-search" type="search" placeholder="Nombre o correo corporativo" aria-controls="assignment-recipient" autocomplete="off"></div>
<div class="field"><label for="assignment-recipient">Destinatario</label><select id="assignment-recipient" name="destinatario" required><option value="">Seleccione una persona</option><option value="new" @selected(old('destinatario')==='new')>Registrar nueva persona</option>@foreach($people as $person)<option value="{{ $person['key'] }}" data-name="{{ $person['name'] }}" data-email="{{ $person['email'] }}" data-equipment="{{ implode(', ',$person['equipment']) }}" @selected(old('destinatario')===$person['key'])>{{ $person['name'] }}{{ $person['email'] ? ' · '.$person['email'] : ' · completar correo' }}</option>@endforeach</select></div>
<div class="field" data-person-name><label for="assignment-name">Nombre completo</label><input id="assignment-name" name="nombre" maxlength="150" value="{{ old('nombre') }}" autocomplete="name"></div>
<div class="field" data-person-email><label for="assignment-email">Correo corporativo</label><input id="assignment-email" name="correo" type="email" maxlength="254" value="{{ old('correo') }}" autocomplete="email"><small class="muted">No crea una cuenta de acceso a la aplicación.</small></div>
<div class="field"><label for="assignment-area">Área de destino</label><select id="assignment-area" name="area_id" required><option value="">Seleccione un área</option>@foreach($areas as $area)<option value="{{ $area->id }}" @selected((string)old('area_id',$equipment->area_id)===(string)$area->id)>{{ $area->nombre }}</option>@endforeach</select></div>
<div class="field"><label for="assignment-date">Fecha de entrega</label><input id="assignment-date" name="fecha_inicio" type="date" required min="{{ $periods[0]['from'] ?? '' }}" max="{{ now('America/Bogota')->format('Y-m-d') }}" value="{{ old('fecha_inicio',now('America/Bogota')->format('Y-m-d')) }}"></div>
</div>
<p class="muted" data-recipient-equipment role="status" aria-live="polite"></p>
<div class="notice" aria-live="polite"><strong>Resumen de entrega</strong><p>Equipo {{ $equipment->codigo_activo }} · {{ $equipment->serial_equipo }}. Responsable anterior: {{ $available ? 'Sin responsable' : $equipment->nombre }}.</p><p data-assignment-summary>Seleccione el destinatario, el área y la fecha antes de guardar.</p></div>
<div class="field-actions"><button class="btn btn-primary" type="submit" @disabled(!$equipment->estado_usuario)>{{ $available ? 'Asignar equipo' : 'Reasignar equipo' }}</button></div>
@if(!$equipment->estado_usuario)<p class="muted">Active el equipo en Usuarios antes de asignarlo.</p>@endif
</form></section>
@unless($available)
<section class="card panel-card"><h2 class="panel-section-title">Devolver equipo</h2><p class="muted">Cierra la asignación de {{ $equipment->nombre }} y deja el computador disponible, conservando su área e historial.</p>
<form method="post" action="{{ route('panel.equipo.reasignar',$equipment->id) }}">@csrf
@include('panel.partials.asignacion-precondiciones',['returnForm'=>true])
<input type="hidden" name="accion" value="devolver"><div class="field"><label for="return-date">Fecha de devolución</label><input id="return-date" name="fecha_inicio" type="date" required min="{{ $periods[0]['from'] ?? '' }}" max="{{ now('America/Bogota')->format('Y-m-d') }}" value="{{ now('America/Bogota')->format('Y-m-d') }}"></div>
<label class="equipment-return-confirm"><input type="checkbox" name="confirmar_devolucion" value="1" required> Confirmo la devolución del equipo {{ $equipment->codigo_activo }}.</label><div class="field-actions"><button type="submit" class="btn btn-ghost" @disabled(!$equipment->estado_usuario)>Devolver equipo</button></div></form></section>
@endunless
@else
<div class="notice" role="status">La gestión de personas y devoluciones está pendiente de activar mediante la migración autorizada.</div>
@endif
</main>
<script>
(() => {
    const form=document.querySelector('[data-assignment-form]');
    if (!form) return;
    const recipient=form.querySelector('[name="destinatario"]');
    const name=form.querySelector('[name="nombre"]');
    const email=form.querySelector('[name="correo"]');
    const summary=form.querySelector('[data-assignment-summary]');
    function update() {
        const option=recipient.selectedOptions[0];
        form.querySelector('[data-recipient-name]').value=option.dataset.name || '';
        const fresh=recipient.value==='new';
        const missing=!!recipient.value && !option.dataset.email;
        form.querySelector('[data-person-name]').hidden=!fresh; name.disabled=!fresh; name.required=fresh;
        form.querySelector('[data-person-email]').hidden=!missing; email.disabled=!missing; email.required=missing;
        const codes=option.dataset.equipment;
        form.querySelector('[data-recipient-equipment]').textContent=codes ? 'Equipos que ya figuran a su nombre: '+codes+'. Puede recibir más de un computador.' : '';
        const area=form.querySelector('[name="area_id"]');
        const date=form.querySelector('[name="fecha_inicio"]').value;
        const person=fresh ? name.value : option.dataset.name;
        summary.textContent=person ? 'Entregar a '+person+' · '+(option.dataset.email || email.value || 'correo pendiente')+' · Área: '+area.selectedOptions[0].textContent+' · Fecha: '+date : 'Seleccione el destinatario, el área y la fecha antes de guardar.';
    }
    document.querySelector('#recipient-search').addEventListener('input',event => {
        const text=event.target.value.toLocaleLowerCase().trim();
        for (const option of recipient.options) option.hidden=!!option.dataset.name && option.value!==recipient.value && !option.textContent.toLocaleLowerCase().includes(text);
    });
    form.addEventListener('input',update); form.addEventListener('change',update); update();
})();
</script>
</body></html>
