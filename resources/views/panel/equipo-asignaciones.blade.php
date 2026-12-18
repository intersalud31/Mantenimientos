<!doctype html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Historial de asignaciones</title>
@include('panel.partials.dashboard-modern-styles')
@include('panel.partials.hechos-saas-overrides')
@include('panel.partials.usuarios-saas-overrides')
<style>
body.dashboard-modern .wrap.equipment-page { display:flex; flex-direction:column; gap:20px; }
.equipment-page .module-header, .equipment-page .notice, .equipment-page .panel-card { margin:0; }
.equipment-page .panel-card { padding:24px; min-width:0; }
.equipment-page .panel-card-header { margin-bottom:18px; }
.equipment-page .panel-table-shell { overflow-x:auto; }
.equipment-page .panel-table td { vertical-align:top; }
.equipment-page .panel-table small { display:inline-block; margin-top:4px; overflow-wrap:anywhere; }
.equipment-page .panel-table th:not(:first-child) { white-space:nowrap; }
.equipment-action > summary { display:flex; align-items:center; justify-content:space-between; gap:16px; cursor:pointer; list-style:none; }
.equipment-action > summary::-webkit-details-marker { display:none; }
.equipment-action > summary::after { content:'+'; font-size:24px; color:#2563eb; flex-shrink:0; }
.equipment-action[open] > summary::after { content:'−'; }
.equipment-action > summary:focus-visible { outline:2px solid #2563eb; outline-offset:6px; border-radius:6px; }
.equipment-action .panel-section-subtitle { margin:6px 0 0; }
.equipment-action-body { border-top:1px solid #dce5f2; margin-top:20px; padding-top:20px; }
body.dashboard-modern .equipment-page .user-modal-grid { gap:18px; }
body.dashboard-modern .equipment-page .field[hidden] { display:none; }
.equipment-page .field-actions { display:flex; justify-content:flex-end; margin-top:20px; }
.equipment-page [data-recipient-equipment]:empty { display:none; }
.equipment-page .equipment-return-confirm { display:flex; align-items:center; gap:10px; min-height:44px; margin:12px 0 0; font-weight:400; cursor:pointer; }
.equipment-page .equipment-return-confirm input[type="checkbox"] { width:18px; height:18px; min-height:18px; flex:0 0 18px; margin:0; }
.equipment-page [data-existing-recipient] { position:relative; }
.equipment-page .recipient-options { box-sizing:border-box; position:absolute; inset:100% 0 auto; z-index:30; margin-top:6px; padding:6px; max-height:280px; max-height:min(280px,45vh); overflow-y:auto; overscroll-behavior:contain; border:1px solid #dce5f2; border-radius:12px; background:#fff; box-shadow:0 12px 28px rgba(15,23,42,.12); }
.equipment-page .recipient-option { display:flex; flex-direction:column; gap:4px; padding:10px 12px; min-height:44px; box-sizing:border-box; border-radius:8px; cursor:pointer; color:#0f172a; overflow-wrap:anywhere; }
.equipment-page .recipient-option:hover, .equipment-page .recipient-option[data-active] { background:#eff6ff; }
.equipment-page .recipient-option[aria-selected="true"] { background:#e8efff; color:#1d4ed8; }
.equipment-page .recipient-option small { color:#64748b; }
.equipment-page [data-recipient-empty] { padding:10px 12px; margin:0; }
.equipment-return-fields { max-width:420px; }
.equipment-return-info { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px 24px; margin:0 0 12px; }
.equipment-return-info dt { color:#64748b; font-size:13px; margin-bottom:4px; }
.equipment-return-info dd { margin:0; font-weight:600; overflow-wrap:anywhere; }
.equipment-return-message { margin:0 0 18px; }
#equipment-return .field-actions { margin-top:12px; }
@media(max-width:640px) {
 .equipment-page .panel-card { padding:18px; }
 body.dashboard-modern .equipment-page .user-modal-grid { grid-template-columns:minmax(0,1fr); }
 .equipment-page .field-actions .btn { width:100%; }
 .equipment-page .panel-table { min-width:600px; }
 .equipment-return-info { grid-template-columns:minmax(0,1fr); }
}
</style>
</head><body class="dashboard-modern">
@include('panel.partials.topbar-saas',['activeRoute'=>'panel.usuarios','pageTitle'=>'Historial de asignaciones','showModuleContext'=>false])
<main class="wrap equipment-page">
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Historial de asignaciones</h1><p class="module-header-subtitle">Activo {{ $equipment->codigo_activo }} · Serial {{ $equipment->serial_equipo }}</p></div><a class="btn btn-ghost" href="{{ route('panel.usuarios',request()->only('page','area_id','q_usuarios','estado_usuario','asignacion') ?: ['q_usuarios'=>$equipment->codigo_activo]) }}">Volver al equipo</a></section>
@if(session('panel_message'))<div class="notice" role="status">{{ session('panel_message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@include('panel.partials.equipo-navigation')
<section class="card panel-card"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Quién ha tenido este equipo</h2><p class="muted panel-section-subtitle">El fin de una asignación corresponde a la fecha de entrega al siguiente responsable. Las fechas anteriores desconocidas no se calculan automáticamente.</p></div></div>
<div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Responsable</th><th>Desde</th><th>Hasta / entrega</th><th>Asignación</th></tr></thead><tbody>
@foreach($periods as $period)<tr><td>{{ $period['name'] }}@if($period['email'] ?? null)<br><small class="muted">{{ $period['email'] }}</small>@endif</td><td>{{ $period['from'] ? \Carbon\Carbon::parse($period['from'])->format('d/m/Y') : 'Fecha de inicio no registrada' }}</td><td>{{ $period['until'] ? \Carbon\Carbon::parse($period['until'])->format('d/m/Y') : 'Actual' }}</td><td>{{ ($period['returned'] ?? false) ? 'Disponible' : ($period['until'] ? 'Anterior' : 'Vigente') }}</td></tr>@endforeach
</tbody></table></div></section>
@if($ready)
<details class="card panel-card equipment-action" id="equipment-assignment" @if($errors->any() && old('accion') !== 'devolver') open @endif>
<summary><div><h2 class="panel-section-title">{{ $available ? 'Asignar equipo disponible' : 'Reasignar equipo' }}</h2>
</div></summary>
<div class="equipment-action-body">
<form method="post" action="{{ route('panel.equipo.reasignar',['id'=>$equipment->id] + request()->only('page','area_id','q_usuarios','estado_usuario','asignacion')) }}" data-assignment-form>@csrf
@include('panel.partials.asignacion-precondiciones')
<input type="hidden" name="accion" value="asignar">
<input type="hidden" name="expected_recipient" value="" data-recipient-name>
<div class="user-modal-grid">
<div class="field field-wide"><button class="btn btn-ghost" type="button" data-recipient-mode aria-pressed="false">Registrar nueva persona</button></div>
<div class="field field-wide" data-existing-recipient>
<label for="recipient-search">Destinatario</label>
<input id="recipient-search" type="text" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false" aria-controls="assignment-people" placeholder="Busca por nombre o correo corporativo" autocomplete="off" required>
<div class="recipient-options" hidden data-recipient-popup>
<div id="assignment-people" role="listbox" aria-label="Destinatarios"></div>
<p class="muted" data-recipient-empty hidden>No se encontraron personas. Puedes registrar una nueva.</p>
</div>
</div>
<select id="assignment-recipient" name="destinatario" hidden aria-hidden="true" tabindex="-1"><option value="">Seleccione una persona</option><option value="new" @selected(old('destinatario')==='new')>Registrar nueva persona</option>@foreach($people as $person)<option value="{{ $person['key'] }}" data-name="{{ $person['name'] }}" data-email="{{ $person['email'] }}" data-equipment="{{ implode(', ',$person['equipment']) }}" @selected(old('destinatario')===$person['key'])>{{ $person['name'] }}{{ $person['email'] ? ' · '.$person['email'] : '' }}</option>@endforeach</select>
<div class="field" data-person-name><label for="assignment-name">Nombre completo</label><input id="assignment-name" name="nombre" maxlength="150" value="{{ old('nombre') }}" autocomplete="name"></div>
<div class="field" data-person-email><label for="assignment-email">Correo corporativo</label><input id="assignment-email" name="correo" type="email" maxlength="254" value="{{ old('correo') }}" autocomplete="email"></div>
<div class="field"><label for="assignment-area">Área de destino</label><select id="assignment-area" name="area_id" required><option value="">Seleccione un área</option>@foreach($areas as $area)<option value="{{ $area->id }}" @selected((string)old('area_id',$equipment->area_id)===(string)$area->id)>{{ $area->nombre }}</option>@endforeach</select></div>
<div class="field"><label for="assignment-date">Fecha de entrega</label><input id="assignment-date" name="fecha_inicio" type="date" required min="{{ $periods[0]['from'] ?? '' }}" max="{{ now('America/Bogota')->format('Y-m-d') }}" value="{{ old('fecha_inicio',now('America/Bogota')->format('Y-m-d')) }}"></div>
</div>
<p class="muted" data-recipient-equipment role="status" aria-live="polite"></p>
<p class="muted" data-assignment-summary aria-live="polite" hidden></p>

<div class="field-actions"><button class="btn btn-primary" type="submit" @disabled(!$equipment->estado_usuario)>{{ $available ? 'Asignar equipo' : 'Reasignar equipo' }}</button></div>
@if(!$equipment->estado_usuario)<p class="muted">Activa el equipo en Inventario antes de asignarlo.</p>@endif
</form></div></details>
@unless($available)
<details class="card panel-card equipment-action" id="equipment-return" @if($errors->any() && old('accion') === 'devolver') open @endif>
<summary><div><h2 class="panel-section-title">Devolver equipo</h2></div></summary>
<div class="equipment-action-body">
<dl class="equipment-return-info"><div><dt>Código de activo</dt><dd>{{ $equipment->codigo_activo }}</dd></div><div><dt>Responsable actual</dt><dd>{{ $equipment->nombre }}</dd></div></dl>
<p class="muted equipment-return-message">El equipo quedará disponible para una nueva asignación y conservará su historial</p>
<form method="post" action="{{ route('panel.equipo.reasignar',['id'=>$equipment->id] + request()->only('page','area_id','q_usuarios','estado_usuario','asignacion')) }}">@csrf
@include('panel.partials.asignacion-precondiciones',['returnForm'=>true])
<input type="hidden" name="accion" value="devolver"><div class="field equipment-return-fields"><label for="return-date">Fecha de devolución</label><input id="return-date" name="fecha_inicio" type="date" required min="{{ $periods[0]['from'] ?? '' }}" max="{{ now('America/Bogota')->format('Y-m-d') }}" value="{{ old('accion') === 'devolver' ? old('fecha_inicio',now('America/Bogota')->format('Y-m-d')) : now('America/Bogota')->format('Y-m-d') }}"></div>
<label class="equipment-return-confirm"><input type="checkbox" name="confirmar_devolucion" value="1" required><span>Confirmo la devolución del equipo {{ $equipment->codigo_activo }}.</span></label><div class="field-actions"><button type="submit" class="btn btn-ghost" @disabled(!$equipment->estado_usuario)>Devolver equipo</button></div></form></div></details>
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
    const search=form.querySelector('#recipient-search');
    const modeButton=form.querySelector('[data-recipient-mode]');
    const display=option => option.dataset.name ? option.textContent.trim() : '';
    search.value=display(recipient.selectedOptions[0]);
    const popup=form.querySelector('[data-recipient-popup]');
    const list=form.querySelector('#assignment-people');
    const empty=form.querySelector('[data-recipient-empty]');
    const choices=Array.from(recipient.options).filter(option=>option.dataset.name)
        .sort((a,b)=>a.dataset.name.localeCompare(b.dataset.name,'es',{sensitivity:'base'}));
    let matches=[], active=-1;
    const normalize=value=>value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('es').trim();
    function closeOptions() {
        popup.hidden=true; search.setAttribute('aria-expanded','false');
        search.removeAttribute('aria-activedescendant'); active=-1;
    }
    function highlight(index) {
        active=index;
        Array.from(list.children).forEach((item,i)=>item.toggleAttribute('data-active',i===active));
        if (active>=0) {
            const item=list.children[active]; search.setAttribute('aria-activedescendant',item.id);
            item.scrollIntoView({block:'nearest'});
        } else search.removeAttribute('aria-activedescendant');
    }
    function selectOption(option) {
        recipient.value=option.value; search.value=display(option); closeOptions(); update();
    }
    function openOptions() {
        if (search.disabled || recipient.value==='new') { closeOptions(); return; }
        const query=recipient.value && search.value===display(recipient.selectedOptions[0]) ? '' : normalize(search.value);
        matches=choices.filter(option=>normalize(display(option)).includes(query));
        list.replaceChildren();
        matches.forEach((option,index)=>{
            const item=document.createElement('div'); item.className='recipient-option';
            item.id='recipient-option-'+index; item.setAttribute('role','option');
            item.setAttribute('aria-selected',String(recipient.value===option.value));
            const title=document.createElement('strong'); title.textContent=option.dataset.name; item.append(title);
            if (option.dataset.email) { const detail=document.createElement('small');detail.textContent=option.dataset.email;item.append(detail); }
            item.addEventListener('pointerdown',event=>event.preventDefault());
            item.addEventListener('click',()=>selectOption(option)); list.append(item);
        });
        empty.hidden=matches.length>0; popup.hidden=false;
        const field=form.querySelector('[data-existing-recipient]').getBoundingClientRect();
        const below=window.innerHeight-field.bottom-12;
        const above=field.top-12;
        const openAbove=below<160 && above>below;
        popup.style.top=openAbove ? 'auto' : '100%';
        popup.style.bottom=openAbove ? 'calc(100% + 6px)' : 'auto';
        popup.style.maxHeight=Math.max(44,Math.min(280,openAbove ? above-6 : below))+'px';
        search.setAttribute('aria-expanded','true'); highlight(-1);
    }
    search.addEventListener('click',openOptions);
    search.addEventListener('blur',closeOptions);
    search.addEventListener('keydown',event=>{
        if (event.key==='Escape') { if (!popup.hidden) { event.preventDefault(); event.stopPropagation(); } closeOptions(); return; }
        if (event.key==='Tab') { closeOptions(); return; }
        if (event.key==='ArrowDown' || event.key==='ArrowUp') {
            event.preventDefault(); if(popup.hidden) openOptions();
            if(matches.length) highlight(active<0 ? (event.key==='ArrowDown' ? 0 : matches.length-1) : (active+(event.key==='ArrowDown'?1:-1)+matches.length)%matches.length);
        } else if (event.key==='Enter' && !popup.hidden) {
            event.preventDefault(); if(active>=0) selectOption(matches[active]);
        }
    });
    function update() {
        const option=recipient.selectedOptions[0];
        form.querySelector('[data-recipient-name]').value=option.dataset.name || '';
        const fresh=recipient.value==='new';
        const missing=!!recipient.value && !option.dataset.email;
        form.querySelector('[data-existing-recipient]').hidden=fresh;
        search.disabled=fresh; search.required=!fresh;
        modeButton.textContent=fresh ? 'Buscar persona existente' : 'Registrar nueva persona';
        modeButton.setAttribute('aria-pressed',String(fresh));
        search.setCustomValidity(!fresh && search.value && !recipient.value ? 'Selecciona una persona de las sugerencias o registra una nueva.' : '');
        form.querySelector('[data-person-name]').hidden=!fresh; name.disabled=!fresh; name.required=fresh;
        form.querySelector('[data-person-email]').hidden=!missing; email.disabled=!missing; email.required=missing;
        const codes=option.dataset.equipment;
        form.querySelector('[data-recipient-equipment]').textContent=codes ? 'Equipos asignados actualmente: '+codes+'.' : '';
        const area=form.querySelector('[name="area_id"]');
        const date=form.querySelector('[name="fecha_inicio"]').value;
        const person=fresh ? name.value : option.dataset.name;
        summary.hidden=!(person && area.value && date);
        summary.textContent=summary.hidden ? '' : 'Entregar a '+person+' · '+area.selectedOptions[0].textContent+' · '+date.split('-').reverse().join('/');
    }
    search.addEventListener('input',() => {
        const value=search.value.trim().toLocaleLowerCase();
        const option=Array.from(recipient.options).find(option => option.dataset.name && display(option).toLocaleLowerCase()===value);
        recipient.value=option ? option.value : '';
        update(); openOptions();
    });
    modeButton.addEventListener('click',() => {
        recipient.value=recipient.value==='new' ? '' : 'new';
        search.value=''; closeOptions(); update();
        modeButton.focus({preventScroll:true});
    });
    form.addEventListener('input',update); form.addEventListener('change',update); update();
})();
</script>
</body></html>
