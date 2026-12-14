@extends('sgi.layout')
@section('title', 'Dashboard SGI')
@section('main-class', 'reportes-stack')
@push('styles')
@include('panel.partials.reportes-styles')
<style>
body.sgi .reportes-stack > [role=status]{display:contents}
body.sgi .sgi-dashboard-filters{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0}
body.sgi .sgi-dashboard-table small{display:block;margin-top:5px}
</style>
@endpush
@section('content')
@include('sgi.partials.semester-dashboard')
<section class="card panel-card" id="sgi-dashboard-plans" aria-labelledby="sgi-plans-title">
    <details @if(request()->hasAny(['estado','q','page'])) open @endif><summary id="sgi-plans-title">Detalle de planes</summary>
    <p class="muted">Historial global de planes activos, independiente del semestre. Sin programación: <span data-plan-count="sin_programar">{{ $totals['sin_programar'] }}</span>. Un plan puede tener pendientes y ejecuciones anteriores a la vez.</p>
    <div class="sgi-dashboard-filters" aria-label="Filtrar planes">
        @foreach(['todos'=>'Todos','sin_programar'=>'Sin programación','programados'=>'Programados','ejecutados'=>'Ejecutados'] as $key=>$label)
        <a class="btn {{ $status===$key ? 'btn-primary' : 'btn-ghost' }}" href="{{ route('sgi.dashboard', ['estado'=>$key, 'anio'=>$report['year'], 'semestre'=>$report['semester']] + request()->only('q')) }}#sgi-dashboard-plans" @if($status===$key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </div>
    <x-panel.live-search :action="route('sgi.dashboard')" name="q" label="Buscar plan" placeholder="Equipo, código, área o ubicación" :value="$search" target="#sgi-dashboard-results">
        <x-slot:hidden><input type="hidden" name="estado" value="{{ $status }}"><input type="hidden" name="anio" value="{{ $report['year'] }}"><input type="hidden" name="semestre" value="{{ $report['semester'] }}"></x-slot:hidden>
    </x-panel.live-search>
    <div id="sgi-dashboard-results">
        <p class="muted">{{ $rows->total() }} planes en esta consulta.</p>
        <div class="sgi-scroll"><table class="panel-table sgi-dashboard-table"><thead><tr><th>Equipo / área</th><th>Intervención / frecuencia</th><th>Por programar</th><th>Programadas</th><th>Ejecutadas</th></tr></thead><tbody>
            @forelse($rows as $row)
            <tr><td><strong>{{ $row['plan']->name }}</strong><small>{{ $row['plan']->area_process ?? 'Sin área registrada' }}</small>@if($row['plan']->code)<small>{{ $row['plan']->code }}</small>@endif</td>
                <td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$row['plan']->intervention] ?? $row['plan']->intervention }}<small>{{ $row['frequency'] }}</small>@if($row['never_scheduled'])<small><span class="sgi-dashboard-badge">Sin programación registrada</span></small>@endif</td>
                <td>{{ $row['upcoming'] }}</td><td>{{ $row['programmed'] }}</td><td>{{ $row['executed'] }}</td></tr>
            @empty<tr><td colspan="5">No hay planes que coincidan con esta consulta.</td></tr>@endforelse
        </tbody></table></div>
        {{ $rows->onEachSide(1)->links() }}
    </div>
</details></section>
@endsection
