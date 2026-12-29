@extends('sgi.layout')
@section('title', 'Observaciones del activo SGI')
@section('content')
@if($execution)
@php
    $snapshotElement = $executionDetail->snapshot['element'];
    $snapshotPlan = $executionDetail->snapshot['plan'];
    $intervention = $snapshotPlan['intervention'] ?? 'Sin registrar';
    $intervention = ['M Preventivo'=>'Mantenimiento preventivo', 'M Correctivo'=>'Mantenimiento correctivo'][$intervention] ?? $intervention;
@endphp
<section class="module-header">
    <div class="module-header-copy"><h1 class="module-header-title">Detalle del mantenimiento</h1></div>
    <a class="btn secondary" href="{{ route('sgi.executed') }}">Volver a ejecutadas</a>
</section>
<section class="card panel-card">
    <div class="maintenance-modal-grid">
        <div class="field"><label for="sgi-detail-name">Equipo / activo</label><input id="sgi-detail-name" value="{{ $snapshotElement['name'] ?? 'Sin registrar' }}" readonly></div>
        <div class="field"><label for="sgi-detail-area">Área / proceso</label><input id="sgi-detail-area" value="{{ ($snapshotElement['area_process'] ?? null) ?: 'Sin registrar' }}" readonly></div>
        <div class="field"><label for="sgi-detail-intervention">Intervención</label><input id="sgi-detail-intervention" value="{{ $intervention }}" readonly></div>
        <div class="field"><label for="sgi-detail-person">Técnico / responsable</label><input id="sgi-detail-person" value="{{ $executionDetail->performed_by ?: 'Sin registrar' }}" readonly></div>
        <div class="field"><label for="sgi-detail-scheduled">Fecha programada</label><input id="sgi-detail-scheduled" value="{{ \Carbon\Carbon::parse($executionDetail->scheduled_on)->format('d/m/Y') }}" readonly></div>
        <div class="field"><label for="sgi-detail-executed">Fecha de ejecución</label><input id="sgi-detail-executed" value="{{ \Carbon\Carbon::parse($executionDetail->executed_on)->format('d/m/Y') }}" readonly></div>
        <div class="field maintenance-modal-full"><label for="sgi-detail-observations">Observaciones</label><textarea id="sgi-detail-observations" rows="4" readonly>{{ trim($executionDetail->observations ?? '') !== '' ? $executionDetail->observations : 'Sin observaciones registradas' }}</textarea></div>
        <div class="field maintenance-modal-full">
            <label>Constancia PDF</label>
            @if($executionDetail->evidence_path)
                <a class="btn secondary" href="{{ route('sgi.evidence', $executionDetail->id) }}">Descargar PDF</a>
            @else
                <p class="muted">Sin constancia adjunta.</p>
            @endif
        </div>
    </div>
    @if($executionDetail->reversed_at)<p class="sgi-message">Esta ejecución fue revertida.</p>@endif
</section>
@else
<section class="module-header">
    <div class="module-header-copy"><h1 class="module-header-title">Observaciones e historial</h1>
        <p class="module-header-subtitle">{{ $element->name }} · {{ $element->area_process ?: 'Sin área' }}@if($element->code) · {{ $element->code }}@endif</p>
    </div>
    <a class="btn btn-ghost" href="{{ route('sgi.index') }}#elements">Volver al cronograma</a>
</section>
@if(!$element->active)<p class="sgi-message">Activo inactivo. Su historial se conserva y puede seguir consultándose.</p>@endif
@if(!$ready)<p class="sgi-message" role="status">Los comentarios generales están pendientes de activar. Las observaciones de ejecuciones existentes siguen disponibles.</p>@endif
@if($ready && !$execution)
@can('sgi.execute')
<section class="card panel-card">
    <details @if(old('body')) open @endif><summary>Añadir observación</summary>
        <p class="muted">Se guardará con tu usuario y la fecha actual. Las entradas anteriores no se reemplazan; registra las aclaraciones como una nueva observación.</p>
        <form method="post" action="{{ route('sgi.elements.observations.store', $element->id) }}" data-sgi-form>
            @csrf
            <input type="hidden" name="request_id" value="{{ old('request_id', (string) \Illuminate\Support\Str::uuid()) }}">
            <label>Tipo<select name="category">@foreach($categories as $value=>$label)<option value="{{ $value }}" @selected(old('category')===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Observación<textarea name="body" rows="5" maxlength="16000" required>{{ old('body') }}</textarea></label>
            <p class="muted">Máximo 16.000 caracteres. Una observación no cambia el estado del activo ni cumple actividades.</p>
            <div class="sgi-actions"><button class="btn btn-primary" type="submit">Guardar observación</button></div>
        </form>
    </details>
</section>
@endcan
@endif
<section class="card panel-card">
    <h2 class="panel-section-title">{{ $execution ? 'Observación de la ejecución' : 'Historial del activo' }}</h2>
    <p class="muted">Más recientes primero. Las observaciones de ejecución se consultan desde su registro original.</p>
    @forelse($entries as $entry)
    <article class="sgi-row" id="{{ $entry->kind }}-{{ $entry->id }}">
        <h3 class="panel-section-title">{{ $entry->kind==='execution' ? 'Observación de ejecución' : $categories[$entry->category] }}</h3>
        <p class="muted">Registrada el <time datetime="{{ \Carbon\Carbon::parse($entry->created_at)->toIso8601String() }}">{{ \Carbon\Carbon::parse($entry->created_at)->timezone('America/Bogota')->format('d/m/Y H:i') }}</time> · {{ $entry->registered_by }}</p>
        @if($entry->kind==='execution')<p class="muted">Fecha de ejecución: {{ \Carbon\Carbon::parse($entry->executed_on)->format('d/m/Y') }} · Realizado por: {{ $entry->performed_by }}</p>@endif
        @if(mb_strlen($entry->body)>300 && !$execution)
            <p class="sgi-note-text">{{ \Illuminate\Support\Str::limit($entry->body, 300) }}</p>
            <details><summary>Leer observación completa</summary><p class="sgi-note-text">{{ $entry->body }}</p></details>
        @else<p class="sgi-note-text">{{ $entry->body }}</p>@endif
        @if($entry->evidence_path)<a class="btn btn-ghost" href="{{ route('sgi.evidence', $entry->id) }}">Ver constancia PDF</a>@endif
    </article>
    @empty<p class="muted">Este activo todavía no tiene observaciones registradas.</p>@endforelse
    <x-panel.pagination :paginator="$entries" label="Paginación del historial" />
</section>
@endif
@endsection
