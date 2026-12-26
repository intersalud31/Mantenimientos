<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Cronograma SGI')</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.hechos-saas-overrides')
    @include('panel.partials.usuarios-saas-overrides')
    @stack('styles')
    <style>
        body.sgi .sgi-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px}
        body.sgi fieldset[data-space-plan-fields] {border:0;padding:0;margin:0;min-width:0}
        body.sgi .sgi-plan-toggle {display:inline-flex;align-items:center;gap:10px;width:fit-content;margin-top:18px;cursor:pointer}
        body.sgi .sgi-plan-toggle input {appearance:auto;width:18px;height:18px;min-width:18px;min-height:18px;margin:0;padding:0;flex:none;accent-color:#2563eb}
        body.sgi [hidden] {display:none !important}
        body.sgi .sgi-grid > .card {margin:0 !important}
        body.sgi label {display:grid;gap:6px;font-weight:600;font-size:.9rem}
        body.sgi .sgi-grid > label {align-content:start}
        body.sgi .sgi-name-field {position:relative}
        body.sgi .sgi-name-change {border:0;background:transparent;color:#1d4ed8;padding:5px 0;cursor:pointer;font:inherit;font-size:.85rem}
        body.sgi .sgi-name-options {position:absolute;top:100%;left:0;right:0;z-index:20;max-height:200px;overflow:auto;background:#fff;border:1px solid #d6e2f1;border-radius:12px;box-shadow:0 12px 28px #0f172a20;padding:5px}
        body.sgi .sgi-name-options button {display:block;width:100%;text-align:left;border:0;border-radius:8px;background:transparent;padding:9px 11px;color:#14243c;cursor:pointer}
        body.sgi .sgi-name-options button:hover,body.sgi .sgi-name-options button:focus {background:#edf4ff}
        body.sgi input:not([type=checkbox]),body.sgi select,body.sgi textarea {width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#0f172a}
        body.sgi .sgi-actions {display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:16px}
        body.sgi .sgi-scroll {overflow-x:auto;max-width:100%}
        body.sgi .sgi-scroll-proxy {position:fixed;z-index:35;left:var(--sgi-scroll-left,0);bottom:8px;width:var(--sgi-scroll-width,100%);height:16px;overflow-x:auto;overflow-y:hidden;border:0;border-radius:8px;background:#f1f3f5;box-shadow:none;scrollbar-width:auto;scrollbar-color:#9ca3af #f1f3f5;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch}
        body.sgi .sgi-scroll-proxy[hidden] {display:none}
        body.sgi .sgi-scroll-proxy > div {height:1px}
        body.sgi .sgi-scroll-proxy::-webkit-scrollbar {height:12px}
        body.sgi .sgi-scroll-proxy::-webkit-scrollbar-track {background:#f1f3f5;border-radius:8px}
        body.sgi .sgi-scroll-proxy::-webkit-scrollbar-thumb {background:#9ca3af;border:2px solid #f1f3f5;border-radius:8px}
        body.sgi .sgi-scroll-proxy::-webkit-scrollbar-thumb:hover {background:#6b7280}
        body.sgi .sgi-scroll-proxy:focus-visible {outline:2px solid #9ca3af;outline-offset:2px}
        body.sgi .sgi-scroll table {width:100%;min-width:620px}
        body.sgi .sgi-scroll .sgi-schedule {min-width:1050px}
        body.sgi .sgi-schedule th,body.sgi .sgi-schedule td {white-space:normal;overflow-wrap:normal;word-break:normal;vertical-align:top}
        body.sgi .sgi-schedule td:nth-child(2) {min-width:12rem}
        body.sgi .sgi-schedule td:nth-child(3),body.sgi .sgi-schedule td:nth-child(4) {min-width:10rem}
        body.sgi .sgi-schedule td:nth-child(6),body.sgi .sgi-schedule td:nth-child(7),body.sgi .sgi-schedule td:nth-child(8) {min-width:11rem}
        body.sgi .sgi-schedule td:nth-child(9) {min-width:8rem}
        body.sgi .sgi-schedule th:last-child,body.sgi .sgi-schedule td:last-child {width:90px;min-width:90px;white-space:nowrap;overflow-wrap:normal}
        body.sgi .sgi-schedule td:last-child .btn {white-space:nowrap;word-break:normal;overflow-wrap:normal;min-width:72px;padding:8px 12px;box-sizing:border-box;justify-content:center}
        body.sgi .sgi-message {padding:14px;border:1px solid #93c5fd;border-radius:12px;background:#eff6ff;margin-bottom:16px}
        body.sgi .sgi-error {border-color:#fca5a5;background:#fef2f2}
        body.sgi details {margin-top:18px} body.sgi summary {cursor:pointer;font-weight:600;margin-bottom:12px}
        body.sgi .sgi-row {border-top:1px solid #e2e8f0;padding-top:16px;margin-top:16px}
        body.sgi .sgi-note-text {white-space:pre-wrap;overflow-wrap:anywhere;max-width:80ch}
        body.sgi .sgi-note-preview {max-width:28ch;white-space:normal;overflow-wrap:anywhere}
        body.sgi .sgi-execution-table td:nth-child(7) {min-width:14rem}
        body.sgi .sgi-execution-table td:nth-child(8) {min-width:9rem}
        body.sgi .sgi-execution-table td:last-child {min-width:5rem;white-space:nowrap}
        body.sgi .sgi-asset-search .users-toolbar {align-items:center;margin-bottom:16px}
        body.sgi .sgi-upcoming-filters {display:flex;align-items:end;gap:12px;flex-wrap:wrap}
        body.sgi .sgi-upcoming-filters > .panel-live-search {flex:1 1 300px;min-width:0}
        body.sgi .sgi-upcoming-month {display:flex;align-items:end;gap:8px}
        body.sgi .sgi-upcoming-month .sgi-month-label {position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
        body.sgi .sgi-asset-search .panel-live-search-field {gap:0}
        body.sgi .sgi-asset-search .panel-live-search-field > span {position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap;border:0}
        @media(max-width:640px){body.sgi .card{padding:16px;border-radius:18px}}
    </style>
</head>
<body class="dashboard-modern sgi">
@include('panel.partials.topbar-saas', ['module'=>'sgi','brand'=>'Mantenimientos SGI',
    'subbrand'=>'Mantenimiento e inspección','pageTitle'=>request()->routeIs('sgi.dashboard') ? 'Resumen de intervenciones' : (request()->routeIs('sgi.upcoming') ? 'Por programar' : (request()->routeIs('sgi.programmed') ? 'Programadas' : (request()->routeIs('sgi.executed') ? 'Ejecutadas' : (request()->routeIs('sgi.spaces.*') ? 'Inventario por ubicación' : 'Cronograma')))),'showModuleContext'=>false])
<main class="wrap @yield('main-class')" id="sgi-content">
    @isset($elements)<datalist id="sgi-existing-names">@foreach($elements->where('mode','individual')->pluck('name')->unique()->sort() as $existingName)<option value="{{ $existingName }}">@endforeach</datalist>@endisset
    <div role="status" aria-live="polite">
        @if(!$__env->hasSection('hide-success') && session('success'))<p class="sgi-message">{{ session('success') }}</p>@endif
        @if($errors->any())<div class="sgi-message sgi-error" role="alert"><strong>No se guardó la operación.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    </div>
    @yield('content')
</main>
<script>
window.addEventListener('pageshow', event => {
    if(event.persisted) window.location.reload();
});
document.addEventListener('click', event => {
    const trigger=event.target.closest('[data-space-kind]');
    if (!trigger) return;
    const modal=document.querySelector('[data-user-create-modal]');
    if (!modal) return;
    const form=modal.querySelector('form');const kind=trigger.dataset.spaceKind;
    form.querySelector('[data-space-entry-kind]').value=kind;
    const count=form.querySelector('[name="unit_count"]');
    form.querySelector('[data-space-unit-count]').hidden=kind!=='units';
    if(kind!=='units') count.value='1';
    const group=form.querySelector('[data-space-group-quantity]');group.hidden=kind!=='group';
    group.querySelector('input').disabled=kind!=='group';
    const title=modal.querySelector('#sgi-asset-title');
    title.textContent=kind==='group' ? 'Registrar conjunto' : (kind==='intervention' ? 'Añadir intervención de la ubicación' : 'Añadir equipo/activo');
});
document.addEventListener('change', event => {
    if(event.target.matches('[data-space-entry-kind]')) {
        const form=event.target.form, units=event.target.value==='units';
        const count=form.querySelector('[name="unit_count"]');
        form.querySelector('[data-space-unit-count]').hidden=!units;
        if(!units) count.value='1';
        const code=form.querySelector('[data-space-code]');
        code.hidden=!units; code.querySelector('input').disabled=!units;
        form.querySelector('[data-element-name-label]').textContent=units ? 'Equipo/ Activo' : 'Nombre de la actividad';
        const observations=form.querySelector('[data-location-observations]');
        if(observations) {observations.hidden=units;observations.querySelector('textarea').disabled=units;}
        const toggle=form.querySelector('[data-space-with-plan]');
        if(toggle) { toggle.closest('label').hidden=!units; if(!units) toggle.checked=true; }
        const fields=form.querySelector('[data-space-plan-fields]');
        if(fields) {fields.hidden=units && !toggle.checked;fields.disabled=fields.hidden;}
        const intervention=form.querySelector('[data-intervention-type]');
        if(intervention) {intervention.hidden=!units;intervention.querySelector('select').disabled=!units;}
        form.querySelectorAll('[data-kind-description]').forEach(description=>description.hidden=description.dataset.kindDescription!==event.target.value);
    }
    if (event.target.matches('[data-space-with-plan]')) {
        const fields=event.target.form.querySelector('[data-space-plan-fields]');
        fields.disabled=!event.target.checked;fields.hidden=!event.target.checked;
        const scope=event.target.form.querySelector('[data-sgi-plan-scope]');
        if(scope) scope.value=event.target.checked ? 'row' : 'element';
    }
    if(event.target.matches('[data-space-select]')) {
        const option=event.target.selectedOptions[0];const form=event.target.form;
        for(const [field,key] of [['area_process','name'],['location','site']]) {
            const input=form.querySelector('[name="'+field+'"]');
            if(input && option.value) input.value=option.dataset[key] || '';
            if(input) input.readOnly=!!option.value;
        }
    }
});
document.addEventListener('input', event => {
    const input=event.target;
    if(!input.matches('[data-name-suggestions]')) return;
    const list=input.closest('.sgi-name-field').querySelector('[data-name-options]');
    const needle=input.value.trim().toLocaleLowerCase('es');
    list.replaceChildren();
    if(!needle) {list.hidden=true;input.setAttribute('aria-expanded','false');return;}
    const names=[...document.querySelectorAll('#sgi-existing-names option')].map(option=>option.value);
    names.filter(name=>name.toLocaleLowerCase('es').includes(needle)).slice(0,8).forEach(name=>{
        const button=document.createElement('button');button.type='button';button.textContent=name;
        button.addEventListener('click',()=>{input.value=name;input.readOnly=true;list.hidden=true;input.setAttribute('aria-expanded','false');input.closest('.sgi-name-field').querySelector('[data-name-change]').hidden=false;input.closest('.sgi-name-field').querySelector('[data-name-change]').focus();});list.append(button);
    });
    list.hidden=!list.childElementCount;input.setAttribute('aria-expanded',String(!list.hidden));
});
document.addEventListener('click',event=>{
    const change=event.target.closest('[data-name-change]');
    if(change) {const input=change.closest('.sgi-name-field').querySelector('[data-name-suggestions]');input.readOnly=false;input.value='';change.hidden=true;input.focus();}
    document.querySelectorAll('[data-name-options]').forEach(list=>{if(!list.parentElement.contains(event.target)) {list.hidden=true;list.parentElement.querySelector('[data-name-suggestions]').setAttribute('aria-expanded','false');}});
});
document.addEventListener('submit',event=>{
    if (!event.target.closest('[data-sgi-month-filter]')) return;
    const query=document.querySelector('[data-panel-live-search-input]');
    const field=event.target.querySelector('input[name="q"]');
    if (query && field) field.value=query.value;
});
document.addEventListener('keydown',event=>{if(event.key==='Escape' && event.target.matches('[data-name-suggestions]')) {const list=event.target.closest('.sgi-name-field').querySelector('[data-name-options]');if(!list.hidden){event.stopPropagation();list.hidden=true;event.target.setAttribute('aria-expanded','false');}}});
document.querySelectorAll('[data-space-entry-kind]').forEach(field => field.dispatchEvent(new Event('change', {bubbles:true})));
// Delegate so replacement fragments do not need scripts or listeners re-inserted.
document.addEventListener('submit', async function (event) {
    const form = event.target;
    if (!form.matches('[data-sgi-form]')) return;
    event.preventDefault();
    if (form.dataset.saving) return;
    form.dataset.saving = '1';
    const data = new FormData(form, event.submitter), y = window.scrollY;
    const buttons = Array.from(form.querySelectorAll('button'));
    buttons.forEach(button => button.disabled = true);
    try {
        const response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}});
        const text = await response.text();
        if (!response.ok && response.headers.get('content-type')?.includes('application/json')) {
            const payload=JSON.parse(text);
            const message=document.createElement('p');message.className='sgi-message sgi-error';message.dataset.sgiErrors='1';message.setAttribute('role','alert');
            message.textContent=Object.values(payload.errors ?? {}).flat().join(' ') || 'No fue posible guardar la operación.';
            form.querySelector('[data-sgi-errors]')?.remove();form.prepend(message);return;
        }
        const page = new DOMParser().parseFromString(text, 'text/html');
        const main = page.querySelector('#sgi-content');
        if (!main) throw new Error('response');
        if (!response.ok) {
            const errors=main.querySelector('[role="alert"]');
            form.querySelector('[data-sgi-errors]')?.remove();
            if (!errors) throw new Error('response');
            errors.dataset.sgiErrors='1'; form.prepend(errors); return;
        }
        if (form.hasAttribute('data-space-create')) {
            form.closest('[data-user-create-modal]').querySelector('[data-user-create-close]').click();
            document.querySelector('#sgi-content').replaceWith(main);
            history.replaceState(null,'',response.url);
            document.dispatchEvent(new Event('panel:users-updated'));
        } else if (form.dataset.sgiRefresh) {
            const refreshed=await fetch(window.location.href,{credentials:'same-origin'});
            if (!refreshed.ok) throw new Error('response');
            const updated=new DOMParser().parseFromString(await refreshed.text(),'text/html');
            const target=form.dataset.sgiRefresh;
            document.querySelector(target).replaceWith(updated.querySelector(target));
            buttons.forEach(button=>button.disabled=false);
            form.closest('[data-maintenance-modal]').querySelector('[data-maintenance-modal-close]').click();
            document.dispatchEvent(new Event('panel:users-updated'));
        } else if (form.querySelector('[name="source_space"]')) {
            form.closest('[data-user-create-modal]').querySelector('[data-user-create-close]').click();
            document.querySelector('#sgi-content').replaceWith(main);
            history.replaceState(null,'',response.url);
            document.dispatchEvent(new Event('panel:users-updated'));
        } else if (form.closest('[data-user-create-modal]')) {
            const url=new URL(window.location.href);
            url.searchParams.delete('element_edit'); url.searchParams.delete('plan_edit');
            const refreshed=await fetch(url,{credentials:'same-origin'});
            if (!refreshed.ok) throw new Error('response');
            const updated=new DOMParser().parseFromString(await refreshed.text(),'text/html');
            document.querySelector('#elements').replaceWith(updated.querySelector('#elements'));
            const modal=form.closest('[data-user-create-modal]');
            modal.querySelector('[data-user-create-close]').click();
            history.replaceState(null,'',url);
        } else {
            document.querySelector('#sgi-content').replaceWith(main);
            history.replaceState(null, '', response.url);
            document.dispatchEvent(new Event('panel:users-updated'));
        }
        window.scrollTo(0,y);
    } catch (error) {
        const alert = document.createElement('p'); alert.className='sgi-message sgi-error'; alert.setAttribute('role','alert');
        alert.textContent='No se pudo confirmar el resultado. Recargue para verificar antes de repetir la operación.';
        form.prepend(alert);
    } finally {delete form.dataset.saving; buttons.forEach(button => button.disabled = false);}
});
(() => {
    let frame=0;
    const update=() => {
        cancelAnimationFrame(frame);
        frame=requestAnimationFrame(() => {
            document.querySelectorAll('[data-sgi-scroll-proxy]').forEach(proxy => {
                const content=proxy.nextElementSibling;
                if (!content || !content.matches('.sgi-scroll')) return;
                const rect=content.getBoundingClientRect();
                const visible=content.scrollWidth>content.clientWidth+1 && rect.top<innerHeight-24 && rect.bottom>innerHeight;
                proxy.hidden=!visible;
                if (!visible) return;
                proxy.firstElementChild.style.width=content.scrollWidth+'px';
                proxy.style.setProperty('--sgi-scroll-left',rect.left+'px');
                proxy.style.setProperty('--sgi-scroll-width',rect.width+'px');
                if (Math.abs(proxy.scrollLeft-content.scrollLeft)>1) proxy.scrollLeft=content.scrollLeft;
            });
        });
    };
    document.addEventListener('scroll', event => {
        const target=event.target;
        if (target instanceof Element && target.matches('[data-sgi-scroll-proxy]')) {
            const content=target.nextElementSibling;
            if (content?.matches('.sgi-scroll') && content.scrollLeft!==target.scrollLeft) content.scrollLeft=target.scrollLeft;
        } else if (target instanceof Element && target.matches('.sgi-scroll')) {
            const proxy=target.previousElementSibling;
            if (proxy?.matches('[data-sgi-scroll-proxy]') && proxy.scrollLeft!==target.scrollLeft) proxy.scrollLeft=target.scrollLeft;
        }
    }, true);
    window.addEventListener('scroll',update,{passive:true});
    window.addEventListener('resize',update,{passive:true});
    document.addEventListener('panel:users-updated',update);
    update();
})();
</script>
<script>
const initializeScheduleCreate = () => {
const modal=document.querySelector('[data-schedule-create-modal]'), trigger=document.querySelector('[data-schedule-create-open]');
if(!modal || !trigger || modal.dataset.initialized) return; modal.dataset.initialized="1";
const panel=modal.querySelector('[role="dialog"]'), form=modal.querySelector('form'), kind=form.querySelector('[data-create-kind]'), count=form.querySelector('[name="unit_count"]'), codes=form.querySelector('[data-unit-codes]');
const close=()=>{modal.hidden=true;modal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');trigger.focus();};
trigger.addEventListener('click',()=>{modal.hidden=false;modal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');panel.focus();});
modal.querySelectorAll('[data-schedule-create-close]').forEach(b=>b.addEventListener('click',close));
modal.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();close();}if(e.key==='Tab'){const items=[...panel.querySelectorAll('button,input,select')].filter(x=>!x.disabled && x.type!=='hidden' && x.getClientRects().length);const first=items[0],last=items[items.length-1];if(e.shiftKey && (document.activeElement===first || document.activeElement===panel)){e.preventDefault();last.focus();}else if(!e.shiftKey && document.activeElement===last){e.preventDefault();first.focus();}}});
const values=[];
const update=()=>{codes.querySelectorAll('input').forEach((input,i)=>values[i]=input.value);const units=kind.value==='units';form.querySelector('[data-create-count-label]').hidden=!units;if(!units)count.value='1';codes.replaceChildren();if(units){for(let i=0;i<Math.min(100,Math.max(1,Number(count.value)||1));i++){const label=document.createElement('label');label.textContent='Código de activo '+(i+1)+' (opcional)';const input=document.createElement('input');input.name='unit_codes['+i+']';input.maxLength=100;input.value=values[i]||'';label.append(input);codes.append(label);}}};
const updateType=()=>{update();const location=kind.value==='intervention';const type=form.querySelector('[data-intervention-type]');type.hidden=location;type.querySelector('select').disabled=location;const reference=form.querySelector('[data-reference-type]');reference.hidden=location;reference.querySelector('select').disabled=location;const anchor=form.querySelector('[name="anchor"]');if(location)anchor.removeAttribute('max');else anchor.max=anchor.dataset.referenceToday;form.querySelector('[data-reference-label]').textContent=location?'Primera fecha prevista':'Fecha de compra o último mantenimiento';const details=codes.closest('details');details.hidden=kind.value!=='units';form.querySelector('[name="space_id"]').required=location;};
kind.addEventListener('change',updateType);count.addEventListener('input',updateType);updateType();
}; initializeScheduleCreate(); document.addEventListener('panel:users-updated',initializeScheduleCreate);
</script>

</body></html>
