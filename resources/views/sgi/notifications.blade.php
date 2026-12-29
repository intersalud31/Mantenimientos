@extends('sgi.layout')
@section('title', $title)
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">{{ $title }}</h1></div><a class="btn btn-ghost" href="{{ route('sgi.dashboard') }}">Volver al resumen</a></section>
<section class="card panel-card"><div class="panel-table-shell"><table class="panel-table"><thead><tr><th>Equipo / actividad</th><th>Ubicación</th><th>Intervención</th><th>{{ $category==='today' ? 'Fecha programada' : 'Fecha prevista' }}</th><th>Acción</th></tr></thead><tbody>
@forelse($rows as $row)
    @if($category==='review')
        <tr><td>{{ $row['name'] }}@if($row['code']) · {{ $row['code'] }}@endif</td><td>—</td><td>{{ $row['intervention'] }}</td><td>Requiere revisión</td><td>@can('sgi.plan')<a class="btn btn-ghost" href="{{ route('sgi.index',['plan_edit'=>$row['plan_id']]) }}">Ver plan</a>@else<a class="btn btn-ghost" href="{{ route('sgi.upcoming') }}">Ver pendientes</a>@endcan</td></tr>
    @else
        @php
            $element=$row['snapshot']['element']; $plan=$row['snapshot']['plan'];
            $date=$category==='today' ? $row['scheduled'] : $row['expected'];
        @endphp
        <tr><td>{{ $element['name'] }}@if(!empty($element['code'])) · {{ $element['code'] }}@endif</td><td>{{ $element['area_process'] ?? 'Sin registrar' }}</td><td>{{ ['M Preventivo'=>'Mantenimiento preventivo'][$plan['intervention']] ?? $plan['intervention'] }}</td><td>{{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}@if($row['review'])<br><span class="mini">Requiere revisión</span>@endif</td><td><a class="btn btn-ghost" href="{{ route($row['scheduled'] ? 'sgi.programmed' : 'sgi.upcoming',['q'=>$element['name']]+($row['scheduled'] ? [] : ['mes'=>'todos'])) }}">{{ $row['scheduled'] ? 'Ver programadas' : 'Ver por programar' }}</a></td></tr>
    @endif
@empty<tr><td colspan="5" class="muted panel-table-empty">No hay intervenciones en esta categoría.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
