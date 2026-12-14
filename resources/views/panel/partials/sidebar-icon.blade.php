@php
    $paths = [
        'tools'=>'M14 6a5 5 0 0 0-6 6L3 17a2 2 0 0 0 4 4l5-5a5 5 0 0 0 6-6l-3 3-4-4 3-3Z',
        'laptop'=>'M4 4h16v12H4z M2 20h20 M8 16v4 M16 16v4',
        'shield'=>'M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6l-8-3Z M8 12l3 3 5-6',
        'DB'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'US'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4',
        'OP'=>'M9 5h6 M9 3v4 M5 5H3v16h18V5h-2 M7 12l2 2 3-4 M14 13h4 M7 18h11',
        'CF'=>'M4 6h16 M4 12h16 M4 18h16 M8 3v6 M16 9v6 M10 15v6',
        'TA'=>'M5 21v-3a5 5 0 0 1 10 0v3 M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 11l2 2 3-4',
        'GE'=>'M4 6h16 M4 12h16 M4 18h16 M8 3v6 M16 9v6 M10 15v6',
        'CR'=>'M4 5h16v16H4z M8 3v4 M16 3v4 M4 10h16 M8 14h2 M14 14h2 M8 18h2',
        'PX'=>'M12 3a9 9 0 1 0 9 9 M12 7v5l3 2 M16 3h5v5 M21 3l-5 5',
        'PG'=>'M4 5h16v16H4z M8 3v4 M16 3v4 M4 10h16 M8 15l3 3 5-5',
        'HE'=>'M21 11v1a9 9 0 1 1-5-8 M8 11l4 4 9-10',
    ];
@endphp
<svg class="app-sidebar-symbol" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="{{ $paths[$name] ?? $paths['CR'] }}" /></svg>
