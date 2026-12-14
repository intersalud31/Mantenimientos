<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ficha del equipo · Observaciones</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.hechos-saas-overrides')
    @include('panel.partials.usuarios-saas-overrides')
    <style>
    body.dashboard-modern .wrap.equipment-notes-page { display:flex; flex-direction:column; gap:20px; }
    .equipment-notes-page .panel-card { min-width:0; margin:0; padding:24px; }
    .equipment-notes-page .module-header { margin:0; }
    .equipment-overview { display:flex; gap:12px 32px; flex-wrap:wrap; margin-top:14px; color:#42546d; overflow-wrap:anywhere; }
    .equipment-overview span { min-width:0; }
    .equipment-note { border-top:1px solid #dce5f2; padding:20px 0; }
    .equipment-note-meta { display:flex; gap:8px 20px; justify-content:space-between; flex-wrap:wrap; }
    .equipment-note-meta time { color:#64748b; font-size:13px; }
    .equipment-note-content { white-space:pre-wrap; overflow-wrap:anywhere; line-height:1.7; margin:12px 0; }
    body.dashboard-modern .equipment-notes-page textarea { width:100%; box-sizing:border-box; min-height:110px; resize:vertical; border:1px solid #dce5f2; border-radius:12px; padding:12px; font:inherit; }
    .equipment-note-fields { display:grid; gap:16px; }
    .equipment-note-category { max-width:300px; }
    .equipment-note-actions { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-top:16px; }
    .equipment-notes-empty { padding:24px 0; color:#64748b; }
    .equipment-notes-page [hidden] { display:none; }
    @media(max-width:640px) { .equipment-notes-page .panel-card { padding:18px; } .equipment-note-actions .btn { width:100%; } }
    </style>
</head>
<body class="dashboard-modern">
@include('panel.partials.topbar-saas', ['activeRoute'=>'panel.usuarios','pageTitle'=>'Ficha del equipo','showModuleContext'=>false])
<main class="wrap equipment-notes-page">
    <section class="module-header">
        <div class="module-header-copy">
            <h1 class="module-header-title">Ficha del equipo</h1>
            <p class="module-header-subtitle">Activo {{ $equipment->codigo_activo }} · Serial {{ $equipment->serial_equipo }}</p>
            <div class="equipment-overview"><span>Responsable: <strong>{{ $equipment->nombre }}</strong></span><span>Área: {{ $equipment->area_nombre ?? 'Sin área' }}</span><span>{{ $equipment->estado_usuario ? 'Activo' : 'Inactivo' }} en el inventario</span></div>
        </div>
        <a class="btn btn-ghost" href="{{ route('panel.usuarios', request()->only('page','area_id','q_usuarios','estado_usuario') ?: ['q_usuarios'=>$equipment->codigo_activo]) }}">Volver al listado</a>
    </section>
    @include('panel.partials.equipo-navigation')
    <div class="notice" data-note-status role="status" aria-live="polite" @if(!session('panel_message')) hidden @endif>{{ session('panel_message') }}</div>
    <div class="notice error" data-note-errors role="alert" @if(!$errors->any()) hidden @endif>@if($errors->any()){{ implode(' ', $errors->all()) }}@endif</div>
    @if($ready)
    <section class="card panel-card" aria-labelledby="note-create-title">
        <h2 class="panel-section-title" id="note-create-title">Registrar observación</h2>
        <p class="muted">Describe una falla, revisión o novedad. La fecha y el autor se registran automáticamente.</p>
        <form method="post" action="{{ route('panel.equipo.observaciones.crear', ['id'=>$equipment->id] + request()->only('page','area_id','q_usuarios','estado_usuario')) }}" data-equipment-note-form>
            @csrf
            <input type="hidden" name="request_id" value="{{ old('request_id', (string) \Illuminate\Support\Str::uuid()) }}">
            <div class="equipment-note-fields">
                <div class="field equipment-note-category"><label for="note-category">Tipo de observación</label><select id="note-category" name="categoria">@foreach($categories as $value=>$label)<option value="{{ $value }}" @selected(old('categoria','general')===$value)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="note-comment">Comentario</label><textarea id="note-comment" name="comentario" required maxlength="3000" placeholder="Ejemplo: el equipo se apaga después de unos minutos de uso.">{{ old('comentario') }}</textarea></div>
            </div>
            <div class="equipment-note-actions"><small class="muted">Máximo 3000 caracteres. Las entradas se conservan; las aclaraciones se agregan como otra observación.</small><button class="btn btn-primary" type="submit">Guardar observación</button></div>
        </form>
    </section>
    @endif
    <section class="card panel-card" aria-labelledby="note-history-title">
        <h2 class="panel-section-title" id="note-history-title">Historial de observaciones</h2>
        <p class="muted">Una falla registrada no cambia automáticamente el estado ni la programación del equipo.</p>
        @include('panel.partials.equipo-observaciones-listado')
    </section>
</main>
<script>
(() => {
    const form = document.querySelector('[data-equipment-note-form]');
    if (!form || !window.fetch) return;
    const error = document.querySelector('[data-note-errors]');
    const status = document.querySelector('[data-note-status]');
    let busy = false;
    function replaceList(html) {
        const parsed = new DOMParser().parseFromString(html, 'text/html');
        const next = parsed.querySelector('[data-equipment-notes-list]');
        if (!next) throw new Error('No se pudo actualizar el historial. Recarga la ficha para comprobarlo.');
        document.querySelector('[data-equipment-notes-list]').replaceWith(next);
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        form.setAttribute('aria-busy', 'true');
        error.hidden = true; status.hidden = true;
        try {
            const response = await fetch(form.action, { method:'POST', body:new FormData(form), headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'} });
            if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('La sesión pudo haber vencido. Recarga la ficha e inicia sesión nuevamente si es necesario.');
            const data = await response.json();
            if (!response.ok) throw new Error(response.status === 422 ? Object.values(data.errors || {}).flat().join(' ') : 'No fue posible guardar. Comprueba tu sesión y tus permisos antes de reintentar.');
            replaceList(data.html);
            form.reset();
            form.elements.request_id.value = data.request_id;
            const url = new URL(location.href); url.searchParams.delete('notas_page'); history.replaceState(null, '', url);
            status.textContent = data.message; status.hidden = false;
        } catch (exception) {
            error.textContent = exception.message || 'No se pudo guardar. Conservamos tu comentario para que puedas reintentar.';
            error.hidden = false;
        } finally { busy = false; button.disabled = false; form.removeAttribute('aria-busy'); }
    });
    document.addEventListener('click', async event => {
        const link = event.target.closest('[data-equipment-notes-list] a[href]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault(); if (busy) return;
        busy = true; error.hidden = true;
        try {
            const response = await fetch(link.href, {headers:{'Accept':'text/html','X-Requested-With':'XMLHttpRequest'}});
            if (!response.ok || response.redirected) throw new Error('No se pudo consultar el historial. Comprueba tu sesión.');
            replaceList(await response.text()); history.replaceState(null, '', link.href);
        } catch (exception) { error.textContent = exception.message; error.hidden = false; }
        finally { busy = false; }
    });
})();
</script>
</body>
</html>
