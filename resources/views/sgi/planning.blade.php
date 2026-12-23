@extends('sgi.layout')
@section('hide-success', '1')
@section('content')
<header class="topline"><h1>Cronograma de Mantenimiento-Inspección SGI</h1></header>
<section class="card users-module-shell users-module-shell--head sgi-asset-search">
<div class="users-toolbar"><div><h2 class="panel-section-title">Buscar equipos y activos</h2></div>@can('sgi.plan')<button class="btn btn-primary" type="button" data-schedule-create-open>+ Añadir equipo/activo</button>@endcan</div>
<x-panel.live-search :action="route('sgi.index')" name="q" label="Buscar equipos y activos" placeholder="Equipo, código, área o ubicación" :value="request('q','')" target="#elements" />
</section>
@php
    $r = $editRule;
@endphp
<div id="elements">
<section class="card"><h2>Equipos y activos</h2>
    <div class="sgi-scroll-proxy" data-sgi-scroll-proxy hidden aria-hidden="true"><div></div></div>
    <div class="sgi-scroll" role="region" aria-label="Equipos y activos del cronograma" tabindex="0"><table class="sgi-schedule"><thead><tr><th scope="col" class="table-row-number">N.&#186;</th><th>Equipo/ Activo</th><th>Área / Proceso</th><th>Ubicación / Modalidad</th><th>Cantidad</th><th>Mantenimiento / Inspección</th><th>Proceso responsable</th><th>Proveedor / Personal</th><th>Frecuencia</th><th>Acción</th></tr></thead><tbody>
    @forelse(collect($displayRows)->filter(fn ($display) => $display['row']['element']->mode !== 'space') as $display)
        @php
            $row = $display['row'];
            $element = $row['element'];
            $plan = $row['plan'];
        @endphp
        <tr><td class="table-row-number">{{ $loop->iteration }}</td><td>{{ $element->name }}@if($element->code)<br><span class="mini">{{ $element->code }}</span>@endif @if(!$element->active)<br><span class="mini">(Inactivo)</span>@endif</td>
            <td>{{ $element->area_process ?? 'Sin registrar' }}</td><td>{{ $element->location ?? 'Sin registrar' }}</td><td>{{ $display['quantity'] }}</td>
            <td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$plan?->intervention] ?? $plan?->intervention ?? 'Sin plan' }}</td><td>{{ $plan?->responsible_process ?? 'Sin registrar' }}</td>
            <td>{{ $plan?->provider_personnel ?? 'Sin registrar' }}</td><td>{{ $row['frequency'] }}@if($plan && !$plan->active)<br><span>Plan inactivo</span>@endif</td>
            <td>
                @php
                    $elementActions = [];
                    foreach ($display['members'] as $member) {
                        $memberElement=$member['element']; $memberPlan=$member['plan'];
                        $elementActions[]=['label'=>'Ver detalle','href'=>route('sgi.spaces.element',$memberElement->id)];
                        if (\Illuminate\Support\Facades\Gate::allows('sgi.plan')) {
                            $elementActions[]=['label'=>'Editar','href'=>route('sgi.index',$memberPlan ? ['plan_edit'=>$memberPlan->id] : ['element_edit'=>$memberElement->id]).'#element-form'];
                        }
                    }
                @endphp
                <x-panel.action-menu menu-id="sgi-element-actions-{{ $element->id }}-{{ $loop->index }}" label="Acciones del equipo o activo" :actions="$elementActions" />
            </td></tr>
    @empty<tr><td colspan="10">No hay equipos o activos registrados.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section class="card"><h2>Mantenimientos e inspecciones de ubicaciones</h2>
    <div class="sgi-scroll-proxy" data-sgi-scroll-proxy hidden aria-hidden="true"><div></div></div>
    <div class="sgi-scroll" role="region" aria-label="Intervenciones de ubicaciones" tabindex="0">
        <table class="sgi-schedule"><thead><tr><th scope="col" class="table-row-number">N.&#186;</th><th>Actividad</th><th>Lugar de la actividad</th><th>Ubicación / Modalidad</th><th>Intervención</th><th>Proceso responsable</th><th>Proveedor / Personal</th><th>Frecuencia</th><th>Acción</th></tr></thead><tbody>
        @forelse(collect($displayRows)->filter(fn ($display) => $display['row']['element']->mode === 'space') as $display)
            @php
                $row=$display['row']; $element=$row['element']; $plan=$row['plan'];
                $locationActions=[['label'=>'Ver detalle','href'=>route('sgi.spaces.element',$element->id)]];
                if (\Illuminate\Support\Facades\Gate::allows('sgi.plan')) {
                    $locationActions[]=['label'=>'Editar','href'=>route('sgi.index',$plan ? ['plan_edit'=>$plan->id] : ['element_edit'=>$element->id]).'#element-form'];
                }
            @endphp
            <tr><td class="table-row-number">{{ $loop->iteration }}</td><td>{{ $element->name }} @if(!$element->active)<span class="mini">(Inactivo)</span>@endif</td>
                <td>{{ $element->area_process ?? 'Sin registrar' }}</td><td>{{ $element->location ?? 'Sin registrar' }}</td>
                <td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$plan?->intervention] ?? $plan?->intervention ?? 'Sin plan' }}</td>
                <td>{{ $plan?->responsible_process ?? 'Sin registrar' }}</td><td>{{ $plan?->provider_personnel ?? 'Sin registrar' }}</td><td>{{ $row['frequency'] }} @if($plan && !$plan->active)<span>Plan inactivo</span>@endif</td>
                <td><x-panel.action-menu menu-id="sgi-location-actions-{{ $element->id }}-{{ $loop->index }}" label="Acciones de la actividad" :actions="$locationActions" /></td></tr>
        @empty<tr><td colspan="9">No hay actividades de ubicaciones registradas.</td></tr>@endforelse
        </tbody></table>
    </div>
</section>
</div>
@can('sgi.plan')
@include('sgi.partials.schedule-create-modal')
@include('sgi.partials.asset-modal')
<section class="card" id="plans" @if(!request()->boolean("plans")) hidden @endif><h2>Planes de intervención</h2>
    <p class="mini">Los planes y su frecuencia se muestran en la tabla de equipos y activos. Un activo puede tener varios planes con distinta intervención o frecuencia.</p>
    <details id="plan-form" @if($planEdit || old('intervention')) open @endif><summary>{{ $planEdit ? 'Editar plan #'.$planEdit->id : 'Crear plan' }}</summary>
    <form method="post" action="{{ route('sgi.plans.save') }}" data-sgi-form>@csrf
        <input type="hidden" name="id" value="{{ $planEdit?->id }}"><input type="hidden" name="version" value="{{ $planEdit?->version ?? 0 }}">
        @include('sgi.plan-fields',['includeElement'=>true,'quantityField'=>'quantity','planActiveField'=>'active'])
        <label>Motivo (opcional)<input name="reason" maxlength="1000"></label>
        <p class="mini">La política se conserva para etapas posteriores; aquí no se ejecutan actividades ni se cargan archivos. Los planes confirmados conservan su anclaje y frecuencia.</p>
        <div class="sgi-actions"><button class="btn" type="submit">Guardar plan</button>@if($planEdit)<a href="{{ route('sgi.index') }}#plans">Cancelar edición</a>@endif</div>
    </form></details>
</section>
@endcan
@endsection
