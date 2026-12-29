<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar mantenimiento</title>
    @include('panel.partials.dashboard-modern-styles')
    <style>
        body.dashboard-modern { min-height: 100%; background: #fff; }
        .edit-maintenance { box-sizing: border-box; padding: 24px; }
        .edit-maintenance h1 { margin: 0 0 20px; font-size: 1.35rem; }
        .edit-maintenance .maintenance-modal-grid { gap: 16px; }
        .edit-maintenance textarea { resize: vertical; }
        .edit-maintenance .field-help { margin: 6px 0 0; color: #64748b; font-size: .85rem; line-height: 1.4; }
        .edit-maintenance .edit-error { margin: 0 0 16px; color: #b91c1c; }
        .edit-maintenance .edit-current-pdf { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
        .edit-maintenance .edit-current-pdf span { color: #475569; font-size: .9rem; }
        .edit-maintenance .edit-file-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        @media (max-width: 520px) {
            .edit-maintenance { padding: 18px; }
            body.dashboard-modern .edit-maintenance .maintenance-modal-grid { grid-template-columns: 1fr; }
            .edit-maintenance .maintenance-modal-actions > * { flex: 1; }
        }
    </style>
</head>
<body class="dashboard-modern">
<main class="edit-maintenance">
    <h1>Editar mantenimiento</h1>
    @if ($errors->any()) <div class="edit-error" role="alert">{{ $errors->first() }}</div> @endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('panel.hechos.actualizar', $registro->id) }}">
        @csrf
        @foreach ($contexto as $campo => $valor)
            @if (is_scalar($valor)) <input type="hidden" name="{{ $campo }}" value="{{ $valor }}"> @endif
        @endforeach
        <input type="hidden" name="version" value="{{ hash('sha256', json_encode((array) $registro)) }}">
        <div class="maintenance-modal-grid">
            <div class="field"><label for="edit-fecha-programada">Fecha programada</label><input id="edit-fecha-programada" type="date" name="fecha_programada" value="{{ old('fecha_programada', substr($registro->fecha_programada ?? '',0,10)) }}"></div>
            <div class="field"><label for="edit-fecha-ejecucion">Fecha de ejecución</label><input id="edit-fecha-ejecucion" type="date" required name="fecha_ejecucion" value="{{ old('fecha_ejecucion', substr($registro->fecha_ejecucion ?? '',0,10)) }}"></div>
            <div class="field maintenance-modal-full"><label for="edit-tecnico">Técnico / responsable</label><input id="edit-tecnico" name="tecnico_responsable" maxlength="160" value="{{ old('tecnico_responsable', $registro->tecnico_responsable) }}"></div>
            <div class="field maintenance-modal-full"><label for="edit-observaciones">Observaciones</label><textarea id="edit-observaciones" name="observaciones" rows="4" maxlength="16000">{{ old('observaciones', $registro->observaciones) }}</textarea></div>
            <div class="field maintenance-modal-full">
                <label>Acta actual</label>
                <div class="edit-current-pdf">
                    @if (!empty($registro->evidencia_pdf))
                        <span>Hay un acta adjunta.</span>
                        <a class="btn-link secondary" href="{{ route('panel.evidencia.pdf', $registro->id) }}" target="_blank" rel="noopener noreferrer">Ver PDF actual</a>
                    @else
                        <span>Sin acta adjunta.</span>
                    @endif
                </div>
                <label for="edit-acta">Nueva acta PDF (opcional)</label>
                <div class="maintenance-upload" data-edit-upload>
                    <div class="maintenance-upload-stage">
                        <input id="edit-acta" class="maintenance-upload-input" type="file" name="acta" accept="application/pdf" aria-describedby="edit-acta-help">
                        <label class="maintenance-upload-card" for="edit-acta">
                            <span class="maintenance-upload-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10l-7-7Z M13 3v7h7 M12 18v-6 M9.5 14.5 12 12l2.5 2.5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7"></path></svg></span>
                            <span class="maintenance-upload-copy"><strong>Seleccionar archivo PDF</strong><span>Máximo 5 MB</span></span>
                        </label>
                    </div>
                    <div class="maintenance-upload-footer" data-edit-file-footer hidden>
                        <span class="maintenance-upload-name" data-edit-file-name></span>
                        <div class="edit-file-actions"><a class="btn-link secondary" data-edit-file-preview target="_blank" rel="noopener noreferrer">Ver PDF nuevo</a><button class="btn secondary" type="button" data-edit-file-clear>Quitar selección</button></div>
                    </div>
                </div>
                <p id="edit-acta-help" class="field-help">El archivo actual se conserva si no seleccionas uno nuevo. Las programaciones posteriores no se modifican.</p>
            </div>
        </div>
        <div class="maintenance-modal-actions">
            <a class="btn-link secondary" data-edit-cancel href="{{ route('panel.hechos', $contexto) }}#tabla-realizados">Cancelar</a>
            <button class="btn" type="submit">Guardar cambios</button>
        </div>
    </form>
</main>
<script>
const fileInput = document.getElementById('edit-acta');
const upload = document.querySelector('[data-edit-upload]');
const fileFooter = document.querySelector('[data-edit-file-footer]');
const fileName = document.querySelector('[data-edit-file-name]');
const filePreview = document.querySelector('[data-edit-file-preview]');
let previewUrl = null;
function updateSelectedFile() {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = null;
    const file = fileInput.files[0];
    fileFooter.hidden = !file;
    upload.classList.toggle('maintenance-upload--has-file', Boolean(file));
    fileName.textContent = file ? file.name : '';
    if (file) {
        previewUrl = URL.createObjectURL(file);
        filePreview.href = previewUrl;
    } else {
        filePreview.removeAttribute('href');
    }
}
fileInput.addEventListener('change', updateSelectedFile);
document.querySelector('[data-edit-file-clear]').addEventListener('click', function () {
    fileInput.value = '';
    updateSelectedFile();
    fileInput.focus();
});
window.addEventListener('pagehide', function () { if (previewUrl) URL.revokeObjectURL(previewUrl); });
if (window.parent !== window) {
    const form = document.querySelector('form');
    const cancel = form.querySelector('[data-edit-cancel]');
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
