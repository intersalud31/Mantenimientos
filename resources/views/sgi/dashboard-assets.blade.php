@extends('sgi.layout')
@section('title', 'Equipos y activos')
@push('styles')
<style>
body.sgi .asset-locations summary{cursor:pointer;color:#1d4ed8;border-radius:4px}
body.sgi .asset-locations summary:focus{outline:2px solid #2563eb;outline-offset:3px}
body.sgi.dashboard-modern .asset-summary-table{min-width:0 !important;table-layout:fixed}
body.sgi .asset-summary-table>thead>tr>th:nth-child(1){width:30%}
body.sgi .asset-summary-table>thead>tr>th:nth-child(2){width:45%}
body.sgi .asset-summary-table>thead>tr>th:nth-child(3){width:25%}
body.sgi .asset-summary-table td,body.sgi .asset-summary-table th{overflow-wrap:anywhere}
body.sgi.dashboard-modern .asset-locations-table{margin-top:10px;width:100%;min-width:0 !important;font-size:.875rem;table-layout:fixed}
body.sgi .asset-locations-table th,body.sgi .asset-locations-table td{padding:7px 10px}
body.sgi .asset-locations-table .asset-site th{background:#f8fafc;color:#475569;text-transform:none;letter-spacing:0}
body.sgi .asset-quantity{text-align:right;white-space:nowrap}
body.sgi .asset-filters form{display:flex;align-items:end;gap:12px;flex-wrap:wrap}
body.sgi .asset-filters .panel-live-search-field{order:0;flex:1 1 260px}
body.sgi .asset-filters .asset-location-filter{order:1;flex:1 1 220px}
@media(max-width:520px){
    body.sgi .asset-summary-table>thead{display:none}
    body.sgi .asset-summary-table>tbody>tr{display:grid;grid-template-columns:minmax(0,1fr) auto;border-bottom:1px solid #e2e8f0}
    body.sgi .asset-summary-table>tbody>tr>td{padding:8px 10px;font-size:.875rem}
    body.sgi .asset-summary-table>tbody>tr>td:nth-child(1){grid-column:1;grid-row:1}
    body.sgi .asset-summary-table>tbody>tr>td:nth-child(2){grid-column:1 / -1;grid-row:2}
    body.sgi .asset-summary-table>tbody>tr>td:nth-child(3){grid-column:2;grid-row:1}
    body.sgi .asset-summary-table>tbody>tr>td:only-child{grid-column:1 / -1}
    body.sgi .asset-summary-table>tbody>tr>td:nth-child(3)::before{content:'Cantidad: ';color:#64748b}
    body.sgi .asset-locations-table th,body.sgi .asset-locations-table td{padding:7px 8px;font-size:.8rem}
}
</style>
@endpush
@section('content')
@php($periodQuery = ['anio'=>$report['year']] + ($report['month'] === null ? ['semestre'=>$report['semester']] : ['mes'=>$report['month']]))
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">Equipos y activos</h1><p class="module-header-subtitle">Unidades físicas activas del inventario actual.</p></div><a class="btn secondary" href="{{ route('sgi.dashboard',$periodQuery) }}">Volver al resumen</a></section>
<section class="card panel-card asset-filters">
    <p><strong>{{ number_format($inventory['total'],0,',','.') }}</strong> unidades físicas activas en total</p>
    <x-panel.live-search :action="route('sgi.dashboard.detail')" name="q" label="Buscar equipo / activo" placeholder="Nombre del equipo o activo" :value="$search" target="#asset-results">
        <x-slot:hidden>
            @foreach($periodQuery as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <input type="hidden" name="tipo" value="activos">
            <label class="panel-filter-field asset-location-filter" for="asset-location"><span>Ubicación</span><select id="asset-location" name="ubicacion" data-panel-filter-live-field><option value="">Todas las ubicaciones</option>@foreach($inventory['locations'] as $key=>$label)<option value="{{ $key }}" @selected((string)$location===(string)$key)>{{ $label }}</option>@endforeach</select></label>
        </x-slot:hidden>
    </x-panel.live-search>
</section>
<section class="card panel-card" id="asset-results"><p role="status">{{ number_format($inventory['filtered'],0,',','.') }} unidades en los resultados · {{ $rows->total() }} tipos</p>
    <div class="panel-table-shell"><table class="panel-table asset-summary-table"><thead><tr><th>Equipo / activo</th><th>Ubicaciones</th><th class="asset-quantity">Cantidad total</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td>{{ $row['name'] }}</td><td><details class="asset-locations"><summary>Ver {{ count($row['locations']) }} {{ count($row['locations'])===1 ? 'ubicación' : 'ubicaciones' }}</summary><table class="panel-table asset-locations-table"><thead><tr><th scope="col">Ubicación</th><th scope="col" class="asset-quantity">Cantidad</th></tr></thead><tbody>@foreach($row['sites'] as $site)<tr class="asset-site"><th colspan="2" scope="rowgroup">{{ $site['name'] }}</th></tr>@foreach($site['locations'] as $place)<tr><td>{{ $place['location'] }}</td><td class="asset-quantity">{{ number_format($place['quantity'],0,',','.') }}</td></tr>@endforeach @endforeach</tbody></table></details></td><td class="asset-quantity">{{ number_format($row['quantity'],0,',','.') }}</td></tr>
    @empty<tr><td colspan="3" class="muted panel-table-empty">No hay equipos o activos que coincidan con los filtros.</td></tr>@endforelse
    </tbody></table></div><x-panel.pagination :paginator="$rows" label="Paginación de tipos de activos" />
</section>
@endsection
