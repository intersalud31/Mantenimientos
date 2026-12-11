<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Cronograma SGI')</title>
    @include('panel.partials.dashboard-modern-styles')
    <style>
        body.sgi .sgi-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px}
        body.sgi .sgi-grid > .card {margin:0 !important}
        body.sgi label {display:grid;gap:6px;font-weight:600;font-size:.9rem}
        body.sgi input:not([type=checkbox]),body.sgi select,body.sgi textarea {width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#0f172a}
        body.sgi .sgi-actions {display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:16px}
        body.sgi .sgi-scroll {overflow-x:auto;max-width:100%}
        body.sgi .sgi-scroll table {width:100%;min-width:620px}
        body.sgi .sgi-message {padding:14px;border:1px solid #93c5fd;border-radius:12px;background:#eff6ff;margin-bottom:16px}
        body.sgi .sgi-error {border-color:#fca5a5;background:#fef2f2}
        body.sgi details {margin-top:18px} body.sgi summary {cursor:pointer;font-weight:600;margin-bottom:12px}
        body.sgi .sgi-row {border-top:1px solid #e2e8f0;padding-top:16px;margin-top:16px}
        @media(max-width:640px){body.sgi .card{padding:16px;border-radius:18px}}
    </style>
</head>
<body class="dashboard-modern sgi">
@include('panel.partials.topbar-saas', ['module'=>'sgi','brand'=>'Mantenimientos SGI',
    'subbrand'=>'Mantenimiento e inspección','pageTitle'=>'Cronograma SGI','showModuleContext'=>false])
<main class="wrap" id="sgi-content">
    <div role="status" aria-live="polite">
        @if(session('success'))<p class="sgi-message">{{ session('success') }}</p>@endif
        @if($errors->any())<div class="sgi-message sgi-error" role="alert"><strong>No se guardó la operación.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    </div>
    @yield('content')
</main>
<script>
// Delegate so replacement fragments do not need scripts or listeners re-inserted.
document.addEventListener('submit', async function (event) {
    const form = event.target;
    if (!form.matches('[data-sgi-form]')) return;
    event.preventDefault();
    if (form.dataset.saving) return;
    form.dataset.saving = '1';
    const data = new FormData(form), y = window.scrollY;
    const buttons = Array.from(form.querySelectorAll('button'));
    buttons.forEach(button => button.disabled = true);
    try {
        const response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}});
        const text = await response.text();
        const page = new DOMParser().parseFromString(text, 'text/html');
        const main = page.querySelector('#sgi-content');
        if (!response.ok || !main) throw new Error('response');
        document.querySelector('#sgi-content').replaceWith(main);
        history.replaceState(null, '', response.url);
        window.scrollTo(0,y);
    } catch (error) {
        const alert = document.createElement('p'); alert.className='sgi-message sgi-error'; alert.setAttribute('role','alert');
        alert.textContent='No se pudo confirmar el resultado. Recargue para verificar antes de repetir la operación.';
        form.prepend(alert);
    } finally {delete form.dataset.saving; buttons.forEach(button => button.disabled = false);}
});
</script>
</body></html>
