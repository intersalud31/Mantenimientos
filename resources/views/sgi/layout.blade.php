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
        body.sgi input:not([type=checkbox]),body.sgi select,body.sgi textarea {width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#0f172a}
        body.sgi .sgi-actions {display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:16px}
        body.sgi .sgi-scroll {overflow-x:auto;max-width:100%}
        body.sgi .sgi-scroll table {width:100%;min-width:620px}
        body.sgi .sgi-scroll .sgi-schedule {min-width:1150px}
        body.sgi .sgi-schedule th,body.sgi .sgi-schedule td {white-space:normal;overflow-wrap:anywhere;vertical-align:top}
        body.sgi .sgi-schedule th {overflow-wrap:normal}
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
        body.sgi .sgi-asset-search .panel-live-search-field {gap:0}
        body.sgi .sgi-asset-search .panel-live-search-field > span {position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap;border:0}
        @media(max-width:640px){body.sgi .card{padding:16px;border-radius:18px}}
    </style>
</head>
<body class="dashboard-modern sgi">
@include('panel.partials.topbar-saas', ['module'=>'sgi','brand'=>'Mantenimientos SGI',
    'subbrand'=>'Mantenimiento e inspección','pageTitle'=>request()->routeIs('sgi.dashboard') ? 'Dashboard SGI' : (request()->routeIs('sgi.upcoming') ? 'Próximos SGI' : (request()->routeIs('sgi.programmed') ? 'Programados SGI' : (request()->routeIs('sgi.executed') ? 'Ejecutados SGI' : 'Cronograma SGI'))),'showModuleContext'=>false])
<main class="wrap @yield('main-class')" id="sgi-content">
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
    title.textContent=kind==='group' ? 'Registrar conjunto' : (kind==='intervention' ? 'Añadir intervención del espacio' : 'Añadir equipo/activo');
});
document.addEventListener('change', event => {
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
        }
        window.scrollTo(0,y);
    } catch (error) {
        const alert = document.createElement('p'); alert.className='sgi-message sgi-error'; alert.setAttribute('role','alert');
        alert.textContent='No se pudo confirmar el resultado. Recargue para verificar antes de repetir la operación.';
        form.prepend(alert);
    } finally {delete form.dataset.saving; buttons.forEach(button => button.disabled = false);}
});
</script>
</body></html>
