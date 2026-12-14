@extends('sgi.layout')
@section('title', 'Observaciones del activo SGI')
@section('content')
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
    <p class="muted">{{ $entries->total() }} observaciones · Más recientes primero. Las observaciones de ejecución se consultan desde su registro original.</p>
    @if($execution)<a class="btn btn-ghost" href="{{ route('sgi.elements.observations', $element->id) }}">Ver todo el historial del activo</a>@endif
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
    @if($entries->hasPages())<nav class="sgi-actions" aria-label="Páginas del historial">@if($entries->previousPageUrl())<a href="{{ $entries->previousPageUrl() }}">Anterior</a>@endif @if($entries->nextPageUrl())<a href="{{ $entries->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif
</section>
@endsection
