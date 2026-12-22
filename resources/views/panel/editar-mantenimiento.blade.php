<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar mantenimiento</title>
    @include('panel.partials.dashboard-modern-styles')
</head>
<body class="dashboard-modern">
<main class="card" style="max-width:800px;margin:32px auto;padding:24px">
    <h1>Editar mantenimiento</h1>
    @if ($errors->any()) <div role="alert">{{ $errors->first() }}</div> @endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('panel.hechos.actualizar', $registro->id) }}">
        @csrf
        @foreach ($contexto as $campo => $valor)
            @if (is_scalar($valor)) <input type="hidden" name="{{ $campo }}" value="{{ $valor }}"> @endif
        @endforeach
        <input type="hidden" name="version" value="{{ hash('sha256', json_encode((array) $registro)) }}">
        <p><label>Fecha programada <input type="date" name="fecha_programada" value="{{ old('fecha_programada', substr($registro->fecha_programada ?? '',0,10)) }}"></label></p>
        <p><label>Fecha de ejecucion <input type="date" required name="fecha_ejecucion" value="{{ old('fecha_ejecucion', substr($registro->fecha_ejecucion ?? '',0,10)) }}"></label></p>
        <p><label>Tecnico / responsable <input name="tecnico_responsable" maxlength="160" value="{{ old('tecnico_responsable', $registro->tecnico_responsable) }}"></label></p>
        <p><label>Observaciones <textarea name="observaciones" rows="6" maxlength="16000">{{ old('observaciones', $registro->observaciones) }}</textarea></label></p>
        <p><label>Acta PDF (opcional) <input type="file" name="acta" accept="application/pdf"></label></p>
        <p>Si no adjuntas un archivo, se conserva el actual. Las programaciones posteriores no se modifican.</p>
        <button type="submit">Guardar cambios</button>
        <a href="{{ route('panel.hechos', $contexto) }}#tabla-realizados">Cancelar</a>
    </form>
</main>
<script>
if (window.parent !== window) {
    const form = document.querySelector('form');
    const cancel = form.querySelector('a');
    cancel.addEventListener('click', function (event) { event.preventDefault(); window.parent.document.getElementById('editar-mantenimiento-dialogo').close(); });
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            const response = await fetch(form.action, {method:'POST', body:new FormData(form), headers:{'Accept':'application/json'}, credentials:'same-origin'});
            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                throw new Error(data.message || 'No se pudo guardar. Revisa los datos e intenta de nuevo.');
            }
            window.parent.postMessage('mantenimiento-actualizado', location.origin);
        } catch (error) { alert(error.message); }
        finally { button.disabled = false; }
    });
}
</script>
</body>
</html>
