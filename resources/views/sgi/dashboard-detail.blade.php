@extends('sgi.layout')
@section('title', $title)
@section('content')
@php
    $periodQuery = ['anio'=>$report['year']] + ($report['month'] === null ? ['semestre'=>$report['semester']] : ['mes'=>$report['month']]);
@endphp
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">{{ $title }}</h1><p class="module-header-subtitle">Detalle del {{ \Carbon\Carbon::parse($report['from'])->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($report['until'])->format('d/m/Y') }}</p></div></section>
@if(count($report['reviewPlans']))<section class="card panel-card" role="status">Hay planes con ciclos pendientes de revisión; la información del periodo puede estar incompleta.</section>@endif
<section class="card panel-card">
    <div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">{{ $title }}</h2><p class="muted panel-section-subtitle">{{ $totalQuantity }} unidades contabilizadas · {{ $rows->total() }} registros</p></div><a class="btn secondary" href="{{ route('sgi.dashboard',$periodQuery) }}">Volver al resumen</a></div>
    <div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / activo</th><th>Área / proceso</th><th>Intervención</th><th>Fecha prevista</th><th>Fecha programada</th><th>Fecha de ejecución</th><th>Cantidad contabilizada</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td>{{ $row['snapshot']['element']['name'] ?? 'Sin registrar' }}@if(!empty($row['snapshot']['element']['id']))<br><span class="mini">SGI-{{ str_pad((string)$row['snapshot']['element']['id'],6,'0',STR_PAD_LEFT) }}</span>@endif @if(!empty($row['snapshot']['element']['code']))<br>{{ $row['snapshot']['element']['code'] }}@endif</td><td>{{ $row['snapshot']['element']['area_process'] ?? 'Sin registrar' }}</td><td>{{ $row['snapshot']['plan']['intervention'] ?? '—' }}</td><td>{{ $row['end'] ? \Carbon\Carbon::parse($row['end'])->format('d/m/Y') : '—' }}</td><td>{{ $row['scheduled_on'] ? \Carbon\Carbon::parse($row['scheduled_on'])->format('d/m/Y') : '—' }}</td><td>{{ $row['executed_on'] ? \Carbon\Carbon::parse($row['executed_on'])->format('d/m/Y') : '—' }}</td><td>{{ $row['quantity'] }}</td></tr>
    @empty<tr><td class="muted panel-table-empty" colspan="7">No hay registros para este indicador y periodo.</td></tr>@endforelse
    </tbody></table></div>
    @if($rows->hasPages())<nav class="sgi-actions" aria-label="Páginas del detalle">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>@endif
</section>
@endsection
