@extends('sgi.layout')
@section('title','Ejecutadas')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Ejecutadas</h1><p class="module-header-subtitle">Historial de intervenciones realizadas.</p></div></section>
<section class="card panel-card sgi-asset-search"><div class="panel-card-header"><h2 class="panel-section-title">Buscar equipos y activos</h2></div><x-panel.live-search :action="route('sgi.executed')" name="q" label="Buscar actividades" placeholder="Equipo, código, área o ubicación" :value="request('q','')" target="#sgi-executed-list" /></section>
<section class="card panel-card"><div id="sgi-executed-list"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Historial de intervenciones</h2></div></div><div class="panel-table-shell"><table class="panel-table sgi-execution-table"><thead><tr><th>Equipo / Activo</th><th>Área / Proceso</th><th>Intervención</th><th>Fecha programada</th><th>Fecha de ejecución</th><th>Realizado por</th><th>Observaciones</th><th>Constancia</th><th>Acciones</th></tr></thead><tbody>
@forelse($rows as $row)<tr>
<td>{{ $row->snapshot['element']['name'] }}</td>
<td>{{ $row->snapshot['element']['area_process'] ?? 'Sin registrar' }}</td>
<td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'] }}</td>
<td>{{ \Carbon\Carbon::parse($row->scheduled_on)->format('d/m/Y') }}</td><td>{{ \Carbon\Carbon::parse($row->executed_on)->format('d/m/Y') }}</td><td>{{ $row->performed_by }}</td>
<td><div class="sgi-note-preview">@if(trim($row->observations ?? '')!==''){{ \Illuminate\Support\Str::limit($row->observations,100) }}@else Sin observaciones registradas @endif</div></td>
<td>@if($row->evidence_path)<a class="btn btn-ghost" href="{{ route('sgi.evidence',$row->id) }}">Ver PDF</a>@else PDF no adjunto @endif</td>
<td>
    @if($row->reversed_at)<p>Revertida el {{ $row->reversed_on }} por {{ $row->reversal_actor }}: {{ $row->reversal_reason }}</p>@endif
    <x-panel.action-menu menu-id="sgi-execution-actions-{{ $row->id }}" label="Acciones de la actividad ejecutada"
        :actions="[
            ['label'=>'Ver detalle','href'=>route('sgi.elements.observations',['id'=>$row->snapshot['element']['id'],'execution'=>$row->id]), 'attributes'=>[
                'data-sgi-execution-detail'=>true,
                'data-name'=>$row->snapshot['element']['name'],
                'data-area'=>$row->snapshot['element']['area_process'] ?? 'Sin registrar',
                'data-intervention'=>['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$row->snapshot['plan']['intervention']] ?? $row->snapshot['plan']['intervention'],
                'data-person'=>$row->performed_by,
                'data-scheduled'=>\Carbon\Carbon::parse($row->scheduled_on)->format('d/m/Y'),
                'data-executed'=>\Carbon\Carbon::parse($row->executed_on)->format('d/m/Y'),
                'data-observations'=>$row->observations ?? '',
                'data-evidence'=>$row->evidence_path ? route('sgi.evidence',$row->id) : '',
                'data-reversed'=>(bool)$row->reversed_at,
            ]],
        ]" />
</td></tr>
@empty<tr><td class="muted panel-table-empty" colspan="9">No hay ejecuciones registradas para esta consulta.</td></tr>@endforelse
</tbody></table></div><x-panel.pagination :paginator="$rows" label="Paginación de intervenciones ejecutadas" /></div></section>
<style>
body.sgi .sgi-execution-detail-dialog { box-sizing:border-box; width:min(720px,100%); padding:24px; border-radius:16px; background:#fff; }
body.sgi .sgi-execution-detail-dialog h2 { margin:0 0 20px; font-size:1.35rem; }
body.sgi .sgi-execution-detail-dialog .maintenance-modal-grid { gap:16px; }
body.sgi .sgi-execution-detail-dialog textarea { resize:vertical; }
@media(max-width:520px) {
    body.sgi .sgi-execution-detail-dialog { padding:18px; }
    body.sgi .sgi-execution-detail-dialog .maintenance-modal-grid { grid-template-columns:1fr; }
}
</style>
<div class="modal-panel modal-panel-estatico" data-sgi-execution-modal hidden>
    <div class="modal-panel-backdrop" data-sgi-execution-close></div>
    <div class="modal-panel-dialogo sgi-execution-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="sgi-execution-detail-title">
        <h2 id="sgi-execution-detail-title">Detalle del mantenimiento</h2>
        <div class="maintenance-modal-grid">
            <div class="field"><label for="sgi-modal-name">Equipo / activo</label><input id="sgi-modal-name" data-sgi-detail="name" readonly></div>
            <div class="field"><label for="sgi-modal-area">Área / proceso</label><input id="sgi-modal-area" data-sgi-detail="area" readonly></div>
            <div class="field"><label for="sgi-modal-intervention">Intervención</label><input id="sgi-modal-intervention" data-sgi-detail="intervention" readonly></div>
            <div class="field"><label for="sgi-modal-person">Técnico / responsable</label><input id="sgi-modal-person" data-sgi-detail="person" readonly></div>
            <div class="field"><label for="sgi-modal-scheduled">Fecha programada</label><input id="sgi-modal-scheduled" data-sgi-detail="scheduled" readonly></div>
            <div class="field"><label for="sgi-modal-executed">Fecha de ejecución</label><input id="sgi-modal-executed" data-sgi-detail="executed" readonly></div>
            <div class="field maintenance-modal-full"><label for="sgi-modal-observations">Observaciones</label><textarea id="sgi-modal-observations" rows="4" data-sgi-detail="observations" readonly></textarea></div>
            <div class="field maintenance-modal-full"><label>Constancia PDF</label><a class="btn secondary" data-sgi-detail-evidence hidden>Descargar PDF</a><span class="muted" data-sgi-detail-no-evidence>Sin constancia adjunta.</span></div>
        </div>
        <p class="sgi-message" data-sgi-detail-reversed hidden>Esta ejecución fue revertida.</p>
        <div class="maintenance-modal-actions"><button type="button" class="btn" data-sgi-execution-close>Cerrar</button></div>
    </div>
</div>
<script>
(() => {
    const modal = document.querySelector('[data-sgi-execution-modal]');
    const closeButton = modal.querySelector('button[data-sgi-execution-close]');
    const evidence = modal.querySelector('[data-sgi-detail-evidence]');
    const noEvidence = modal.querySelector('[data-sgi-detail-no-evidence]');
    let trigger = null;
    const close = () => { modal.hidden = true; if (trigger && trigger.isConnected) trigger.focus(); };
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-sgi-execution-detail]');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.button === 0) {
            event.preventDefault();
            trigger = link.closest('[data-panel-action-menu]')?.querySelector('[data-panel-action-menu-trigger]') || link;
            ['name','area','intervention','person','scheduled','executed','observations'].forEach(key => {
                modal.querySelector('[data-sgi-detail="' + key + '"]').value = link.dataset[key] || (key === 'observations' ? 'Sin observaciones registradas' : 'Sin registrar');
            });
            const url = link.dataset.evidence || '';
            evidence.hidden = !url;
            noEvidence.hidden = Boolean(url);
            if (url) evidence.href = url; else evidence.removeAttribute('href');
            modal.querySelector('[data-sgi-detail-reversed]').hidden = !link.hasAttribute('data-reversed');
            modal.hidden = false;
            closeButton.focus();
        } else if (event.target.closest('[data-sgi-execution-close]')) close();
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && !modal.hidden) close(); });
})();
</script>
@endsection
