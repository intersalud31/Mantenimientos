@php
    $title = $title ?? '';
    $subtitle = $subtitle ?? '';
    $meta = $meta ?? [];
    $normalizeHeading = static fn ($text) => mb_strtolower(trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'UTF-8');
@endphp

<div class="page-header-compact">
    @if ($title !== '')
        <h1 class="page-header-title">{{ $title }}</h1>
    @endif
    @if ($subtitle !== '' && $normalizeHeading($subtitle) !== $normalizeHeading($title))
        <p class="page-header-subtitle">{{ $subtitle }}</p>
    @endif

    @if (!empty($meta))
        <div class="page-header-meta">
            @foreach ($meta as $item)
                <span class="chip chip--neutral">{{ $item }}</span>
            @endforeach
        </div>
    @endif
</div>
