@props(['paginator'=>null, 'total'=>0, 'current'=>1, 'perPage'=>10, 'count'=>null, 'last'=>1, 'previousUrl'=>null, 'nextUrl'=>null, 'label'=>'Paginación'])
@php
    if ($paginator) {
        $total = $paginator->total(); $current = $paginator->currentPage(); $perPage = $paginator->perPage();
        $count = $paginator->count(); $last = $paginator->lastPage();
        $previousUrl = $paginator->previousPageUrl(); $nextUrl = $paginator->nextPageUrl();
    }
    $total = max(0, (int) $total); $current = max(1, (int) $current); $perPage = max(1, (int) $perPage); $last = max(1, (int) $last);
    $count = $count === null ? max(0, min($perPage, $total - (($current - 1) * $perPage))) : max(0, (int) $count);
    $first = $count ? (($current - 1) * $perPage) + 1 : 0; $end = $count ? min($total, $first + $count - 1) : 0;
@endphp
<nav role="navigation" class="panel-pagination" aria-label="{{ $label }}">
    <p class="panel-pagination-summary">@if($count) Mostrando {{ number_format($first,0,',','.') }}–{{ number_format($end,0,',','.') }} de {{ number_format($total,0,',','.') }} registros @elseif($total) Sin registros en esta página · {{ number_format($total,0,',','.') }} en total @else Sin registros @endif</p>
    <div class="panel-pagination-controls">
        @if($previousUrl)<a class="panel-pagination-link" rel="prev" href="{{ $previousUrl }}"><span aria-hidden="true">‹</span> Anterior</a>@else<span class="panel-pagination-link" aria-disabled="true"><span aria-hidden="true">‹</span> Anterior</span>@endif
        <span class="panel-pagination-page">Página {{ $current }} de {{ $last }}</span>
        @if($nextUrl)<a class="panel-pagination-link" rel="next" href="{{ $nextUrl }}">Siguiente <span aria-hidden="true">›</span></a>@else<span class="panel-pagination-link" aria-disabled="true">Siguiente <span aria-hidden="true">›</span></span>@endif
    </div>
</nav>
