<div data-equipment-notes-list>
@if($ready)
    @forelse($notes as $note)
        <article class="equipment-note">
            <div class="equipment-note-meta">
                <strong>{{ $categories[$note->categoria] ?? 'Observación general' }}</strong>
                <time datetime="{{ \Carbon\Carbon::parse($note->created_at, config('app.timezone'))->toIso8601String() }}">{{ \Carbon\Carbon::parse($note->created_at, config('app.timezone'))->timezone('America/Bogota')->locale('es')->translatedFormat('j \d\e F \d\e Y, H:i') }}</time>
            </div>
            <p class="equipment-note-content">{{ $note->comentario }}</p>
            <small class="muted">Registrado por {{ $note->autor_nombre }}</small>
        </article>
    @empty
        <p class="equipment-notes-empty">Este equipo todavía no tiene observaciones. Puedes registrar su primera novedad.</p>
    @endforelse
    <x-panel.pagination :paginator="$notes" label="Paginación de observaciones" />
@else
    <p class="muted">La bitácora está pendiente de activar mediante su migración autorizada.</p>
@endif
</div>
