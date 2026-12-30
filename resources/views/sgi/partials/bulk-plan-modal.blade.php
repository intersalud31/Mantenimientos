<style>
body.sgi .sgi-bulk-panel {display:flex;flex-direction:column;max-height:calc(100dvh - 32px);overflow:hidden}
body.sgi .sgi-bulk-panel [hidden] {display:none !important}
body.sgi .sgi-bulk-panel form {display:flex;flex-direction:column;min-height:0;flex:1}
body.sgi .sgi-bulk-header {flex:none}
body.sgi .sgi-bulk-steps {display:flex;gap:20px;padding:10px 0;border-bottom:1px solid #e2e8f0;color:#64748b}
body.sgi .sgi-bulk-steps [aria-current=step] {color:#2455db;font-weight:600}
body.sgi .sgi-bulk-content {overflow-y:auto;min-height:0;padding:16px 2px}
body.sgi .sgi-bulk-content h3 {font-size:1rem;margin:0 0 12px}
body.sgi .sgi-bulk-group {margin:0 0 14px}
body.sgi .sgi-bulk-selection {border:1px solid #dbe4f0;border-radius:10px;overflow:hidden}
body.sgi .sgi-bulk-select-all {display:flex;align-items:center;justify-content:space-between;gap:12px;padding:9px 12px;background:#f8fafc;border-bottom:1px solid #e2e8f0}
body.sgi .sgi-bulk-select-all .sgi-plan-toggle, body.sgi .sgi-bulk-unit .sgi-plan-toggle {margin:0}
body.sgi .sgi-bulk-units {border:1px solid #dbe4f0;border-radius:10px;padding:0 12px}
body.sgi .sgi-bulk-selection .sgi-bulk-units {border:0;border-radius:0}
body.sgi .sgi-bulk-unit, body.sgi .sgi-bulk-date-row {display:flex;align-items:center;gap:12px;padding:7px 0;border-bottom:1px solid #e2e8f0}
body.sgi .sgi-bulk-unit:last-child, body.sgi .sgi-bulk-date-row:last-child {border-bottom:0}
body.sgi .sgi-bulk-unit label, body.sgi .sgi-bulk-date-row span {flex:1;min-width:0}
body.sgi .sgi-bulk-date-row input {width:auto;max-width:55%}
body.sgi .sgi-bulk-section {margin-top:20px}
body.sgi .sgi-bulk-footer {display:flex;justify-content:space-between;gap:12px;border-top:1px solid #e2e8f0;padding-top:14px;flex:none}
body.sgi .sgi-bulk-radio {display:flex;gap:16px;flex-wrap:wrap;margin:10px 0 14px}
body.sgi .sgi-bulk-radio label {display:flex;align-items:center;gap:8px}
body.sgi .sgi-bulk-radio input {width:auto;margin:0}
@media(max-width:480px) {body.sgi .sgi-bulk-date-row {align-items:stretch;flex-direction:column;gap:5px} body.sgi .sgi-bulk-date-row input {width:100%;max-width:none}}
</style>
<div class="user-modal-shell" data-bulk-modal hidden aria-hidden="true">
    <div class="user-modal-backdrop" data-bulk-close></div>
    <div class="user-modal-panel sgi-bulk-panel" role="dialog" aria-modal="true" aria-labelledby="bulk-plan-title" tabindex="-1">
        <div class="sgi-bulk-header">
            <div class="user-modal-header"><h2 id="bulk-plan-title">Asignar plan a equipos</h2><button type="button" class="btn btn-ghost" data-bulk-close>Cerrar</button></div>
            <div class="sgi-bulk-steps" aria-label="Pasos"><span data-bulk-indicator="1" aria-current="step">1. Equipos</span><span data-bulk-indicator="2">2. Plan</span></div>
        </div>
        <form method="post" action="{{ route('sgi.plans.assign') }}" data-sgi-form data-bulk-form>
            @csrf
            <input type="hidden" name="request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="q" data-bulk-query>
            <div class="sgi-bulk-content">
                <section data-bulk-step="1">
                    <div class="sgi-bulk-group"><h3 data-bulk-group></h3><span class="mini" data-bulk-location></span></div>
                    <p class="mini" data-bulk-limit hidden>Selecciona hasta 100 equipos por asignación.</p>
                    <div class="sgi-bulk-selection">
                        <div class="sgi-bulk-select-all"><label class="sgi-plan-toggle"><input type="checkbox" data-bulk-all><span>Seleccionar todos</span></label><span class="mini" data-bulk-count aria-live="polite"></span></div>
                        <div class="sgi-bulk-units" data-bulk-units></div>
                    </div>
                </section>
                <section data-bulk-step="2" hidden>
                    <p class="mini" data-bulk-summary></p>
                    <h3>Datos del plan</h3>
                    <div class="sgi-grid">
                        <label>Mantenimiento / Inspección<select name="intervention" required><option value="">Seleccione</option>@foreach($interventions as $intervention)@if(in_array($intervention,['Inspección','M Preventivo'],true))<option value="{{ $intervention }}">{{ $intervention==='M Preventivo' ? 'Mantenimiento preventivo' : $intervention }}</option>@endif @endforeach</select></label>
                        <label>Proceso responsable<input name="responsible_process" maxlength="160"></label>
                        <label>Proveedor / Personal<input name="provider_personnel" maxlength="200"></label>
                        <label>Frecuencia<select name="frequency" required>@foreach($frequencies as $value=>$label)@if(in_array($value,['weekly','monthly','bimonthly','quarterly','semiannual','annual','twice_monthly'],true))<option value="{{ $value }}" @selected($value==='monthly')>{{ $label }}</option>@endif @endforeach</select></label>
                    </div>
                    <div class="sgi-bulk-section"><h3>Fechas de los equipos</h3>
                        <div class="sgi-bulk-radio"><label><input type="radio" name="date_mode" value="common" checked> La misma fecha para todos</label><label><input type="radio" name="date_mode" value="individual"> Una fecha por equipo</label></div>
                        <div class="sgi-grid"><label>Tipo de fecha de referencia<select name="initial_reference_type" required><option value="">Seleccione</option><option value="purchase">Fecha de compra</option><option value="maintenance">Último mantenimiento o inspección</option></select></label>
                        <label data-bulk-common>Fecha de referencia<input type="date" name="anchor" required></label></div>
                        <div class="sgi-bulk-units" data-bulk-dates hidden></div>
                    </div>
                </section>
            </div>
            <div class="sgi-bulk-footer"><button type="button" class="btn btn-ghost" data-bulk-back>Cancelar</button><button type="button" class="btn btn-primary" data-bulk-next>Continuar</button><button type="submit" class="btn btn-primary" data-bulk-submit hidden>Asignar planes</button></div>
        </form>
    </div>
</div>
<script>
(() => {
    let opener = null;
    function sync(modal) {
        const checks = [...modal.querySelectorAll('[name="element_ids[]"]')];
        const selected = checks.filter(check => check.checked);
        const individual = modal.querySelector('[name="date_mode"]:checked').value === 'individual';
        const anchor = modal.querySelector('[name="anchor"]');
        const all = modal.querySelector('[data-bulk-all]');
        all.checked = selected.length === checks.length && checks.length > 0;
        all.indeterminate = selected.length > 0 && selected.length < checks.length;
        modal.querySelector('[data-bulk-count]').textContent = `${selected.length} de ${checks.length} seleccionados`;
        modal.querySelector('[data-bulk-summary]').textContent = `${selected.length} ${selected.length === 1 ? 'equipo seleccionado' : 'equipos seleccionados'}`;
        modal.querySelector('[data-bulk-next]').disabled = selected.length === 0 || selected.length > 100;
        modal.querySelector('[data-bulk-submit]').disabled = selected.length === 0 || selected.length > 100;
        modal.querySelector('[data-bulk-submit]').textContent = `Asignar ${selected.length} ${selected.length === 1 ? 'plan' : 'planes'}`;
        modal.querySelector('[data-bulk-limit]').hidden = checks.length <= 100;
        modal.querySelector('[data-bulk-common]').hidden = individual;
        anchor.disabled = individual; anchor.required = !individual;
        modal.querySelector('[data-bulk-dates]').hidden = !individual;
        checks.forEach(check => {
            const id = check.value;
            modal.querySelector(`[data-bulk-version="${id}"]`).disabled = !check.checked;
            const row = modal.querySelector(`[data-bulk-date-row="${id}"]`);
            const input = row.querySelector('input');
            row.hidden = !check.checked; input.disabled = !individual || !check.checked; input.required = individual && check.checked;
        });
    }
    function step(modal, number) {
        modal.querySelectorAll('[data-bulk-step]').forEach(el => el.hidden = el.dataset.bulkStep !== String(number));
        modal.querySelectorAll('[data-bulk-indicator]').forEach(el => {if (el.dataset.bulkIndicator === String(number)) el.setAttribute('aria-current','step'); else el.removeAttribute('aria-current');});
        modal.querySelector('[data-bulk-back]').textContent = number === 1 ? 'Cancelar' : 'Volver';
        modal.querySelector('[data-bulk-next]').hidden = number !== 1;
        modal.querySelector('[data-bulk-submit]').hidden = number !== 2;
        modal.querySelector('.sgi-bulk-content').scrollTop = 0;
        modal.dataset.step = number;
    }
    function close(modal) {
        modal.hidden = true; modal.setAttribute('aria-hidden','true'); document.body.classList.remove('modal-open');
        if (opener && opener.isConnected) opener.focus();
    }
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-sgi-bulk-open]');
        if (button) {
            const modal = document.querySelector('[data-bulk-modal]'); const form = modal.querySelector('form');
            form.reset(); form.querySelectorAll('[role="alert"]').forEach(item => item.remove());
            modal.querySelector('[data-bulk-query]').value = new URL(location.href).searchParams.get('q') || '';
            const group = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(button.dataset.group), c => c.charCodeAt(0))));
            modal.querySelector('[data-bulk-group]').textContent = group.name;
            modal.querySelector('[data-bulk-location]').textContent = group.location;
            const list = modal.querySelector('[data-bulk-units]'), dates = modal.querySelector('[data-bulk-dates]'); list.replaceChildren(); dates.replaceChildren();
            group.units.forEach((unit,index) => {
                const row = document.createElement('div'); row.className = 'sgi-bulk-unit';
                const label = document.createElement('label'); label.className='sgi-plan-toggle';
                const check = document.createElement('input'); check.type='checkbox'; check.name='element_ids[]'; check.value=unit.id; check.checked=index<100;
                const text = document.createElement('span'); text.textContent=unit.label+(unit.code ? ' · '+unit.code : '');
                const version=document.createElement('input'); version.type='hidden'; version.name=`versions[${unit.id}]`; version.value=unit.version; version.dataset.bulkVersion=unit.id;
                label.append(check,text); row.append(label,version); list.append(row);
                const dateRow=document.createElement('div'); dateRow.className='sgi-bulk-date-row'; dateRow.dataset.bulkDateRow=unit.id;
                const name=document.createElement('span'); name.textContent=unit.label+(unit.code ? ' · '+unit.code : '');
                const date=document.createElement('input'); date.type='date'; date.name=`unit_dates[${unit.id}]`; date.dataset.bulkDate=''; date.setAttribute('aria-label',`Fecha de referencia de ${unit.label}`);
                dateRow.append(name,date); dates.append(dateRow);
            });
            opener=button; step(modal,1); sync(modal); modal.hidden=false; modal.setAttribute('aria-hidden','false'); document.body.classList.add('modal-open'); modal.querySelector('.user-modal-panel').focus();
        }
        const closeButton=event.target.closest('[data-bulk-close]'); if (closeButton) close(closeButton.closest('[data-bulk-modal]'));
        const back=event.target.closest('[data-bulk-back]'); if (back) {const modal=back.closest('[data-bulk-modal]'); if (modal.dataset.step==='1') close(modal); else step(modal,1);}
        const next=event.target.closest('[data-bulk-next]'); if (next && !next.disabled) step(next.closest('[data-bulk-modal]'),2);
    });
    document.addEventListener('change', event => {
        const modal=event.target.closest('[data-bulk-modal]'); if (!modal) return;
        if (event.target.matches('[data-bulk-all]')) modal.querySelectorAll('[name="element_ids[]"]').forEach((check,index) => check.checked=event.target.checked && index<100);
        if (event.target.matches('[data-bulk-all], [name="element_ids[]"], [name="date_mode"]')) sync(modal);
    });
    document.addEventListener('keydown', event => {const modal=document.querySelector('[data-bulk-modal]:not([hidden])'); if (modal && event.key==='Escape') {event.preventDefault();close(modal);}});
})();
</script>
