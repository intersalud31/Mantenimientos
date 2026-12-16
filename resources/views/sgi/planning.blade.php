@extends('sgi.layout')
@section('hide-success', '1')
@section('content')
<header class="topline"><h1>Cronograma de Mantenimiento-Inspección SGI</h1></header>
<section class="card users-module-shell users-module-shell--head sgi-asset-search">
<div class="users-toolbar"><div><h2 class="panel-section-title">Buscar equipos y activos</h2></div><div class="users-toolbar-actions">@can('sgi.plan')<button class="btn btn-primary" type="button" data-user-create-open>+ Añadir equipo/activo</button>@endcan</div></div>
<x-panel.live-search :action="route('sgi.index')" name="q" label="Buscar equipos y activos" placeholder="Equipo, código, área o ubicación" :value="request('q','')" target="#elements" />
</section>
@php
    $r = $editRule;
@endphp
<section class="card" id="elements"><h2>Equipos y activos</h2>
    <div class="sgi-scroll" role="region" aria-label="Equipos y activos del cronograma" tabindex="0"><table class="sgi-schedule"><thead><tr><th scope="col" class="table-row-number">N.&#186;</th><th>Equipo/ Activo</th><th>Área / Proceso</th><th>Ubicación / Modalidad</th><th>Cantidad</th><th>Mantenimiento / Inspección</th><th>Proceso responsable</th><th>Proveedor / Personal</th><th>Frecuencia</th><th>Acción</th></tr></thead><tbody>
    @forelse($scheduleRows as $row)
        @php
            $element = $row['element'];
            $plan = $row['plan'];
        @endphp
        <tr><td class="table-row-number">{{ $loop->iteration }}</td><td>{{ $element->name }}@if($element->code)<br><span class="mini">{{ $element->code }}</span>@endif @if(!$element->active)<br><span class="mini">(Inactivo)</span>@endif</td>
            <td>{{ $element->area_process ?? 'Sin registrar' }}</td><td>{{ $element->location ?? 'Sin registrar' }}</td>
            <td>{{ $plan?->quantity ?? $element->quantity }}@if($plan && $plan->quantity!=$element->quantity)<br><span class="mini">Inventario: {{ $element->quantity }}</span>@endif</td>
            <td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$plan?->intervention] ?? $plan?->intervention ?? 'Sin plan' }}</td><td>{{ $plan?->responsible_process ?? 'Sin registrar' }}</td>
            <td>{{ $plan?->provider_personnel ?? 'Sin registrar' }}</td><td>{{ $row['frequency'] }}@if($plan && !$plan->active)<br><span>Plan inactivo</span>@endif</td>
            <td>
                @php
                    $elementActions = [['label'=>'Ver detalle','href'=>route('sgi.elements.observations',$element->id)]];
                    if (\Illuminate\Support\Facades\Gate::allows('sgi.plan')) {
                        $elementActions[] = ['label'=>'Editar','href'=>route('sgi.index',$plan ? ['plan_edit'=>$plan->id] : ['element_edit'=>$element->id]).'#element-form'];
                    }
                @endphp
                <x-panel.action-menu menu-id="sgi-element-actions-{{ $element->id }}-{{ $loop->index }}" label="Acciones del equipo o activo" :actions="$elementActions" />
            </td></tr>
    @empty<tr><td colspan="10">No hay equipos o activos registrados.</td></tr>@endforelse
    </tbody></table></div>
</section>
@can('sgi.plan')
<div class="user-modal-shell" data-user-create-modal @if($elementEdit || old('mode')) aria-hidden="false" @else hidden aria-hidden="true" @endif>
<div class="user-modal-backdrop" data-user-create-close></div><div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="sgi-asset-title" tabindex="-1"><div class="user-modal-header"><h2 id="sgi-asset-title">{{ $elementEdit ? 'Editar equipo/activo' : 'Añadir equipo/activo' }}</h2><button class="btn btn-ghost" type="button" data-user-create-close>Cerrar</button></div>
    <form method="post" action="{{ route('sgi.schedule.save') }}" data-sgi-form>@csrf
        <input type="hidden" name="id" value="{{ $elementEdit?->id }}"><input type="hidden" name="version" value="{{ $elementEdit?->version ?? 0 }}">
        <input type="hidden" name="plan_id" value="{{ $planEdit?->id }}"><input type="hidden" name="plan_version" value="{{ $planEdit?->version ?? 0 }}">
        <div class="sgi-grid">
            <label>Equipo/ Activo<input name="name" maxlength="160" required value="{{ old('name',$elementEdit?->name) }}"></label>
            <label>Área / Proceso<input name="area_process" maxlength="160" value="{{ old('area_process',$elementEdit?->area_process) }}"></label>
            <label>Ubicación / Modalidad<input name="location" maxlength="200" value="{{ old('location',$elementEdit?->location) }}" placeholder="Sede, espacio o modalidad de atención"></label>
            <label>Código físico (opcional)<input name="code" maxlength="100" value="{{ old('code',$elementEdit?->code) }}"></label>
            <label>Tipo de inventario<select name="mode">@foreach(['individual'=>'Individual','quantity'=>'Agrupación por cantidad','space'=>'Espacio físico'] as $value=>$label)<option value="{{ $value }}" @selected(old('mode',$elementEdit?->mode)===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Cantidad de inventario<input type="number" name="quantity" min="1" max="1000000" required value="{{ old('quantity',$elementEdit?->quantity ?? 1) }}"></label>
            <label>Estado<select name="active"><option value="1" @selected(old('active',$elementEdit?->active ?? 1)==1)>Activo</option><option value="0" @selected(old('active',$elementEdit?->active ?? 1)==0)>Inactivo</option></select></label>
        </div>
        <h3>Mantenimiento / Inspección del activo</h3>
        @include('sgi.plan-fields',['includeElement'=>false,'quantityField'=>'plan_quantity','planActiveField'=>'plan_active'])
        <label>Motivo (opcional)<input name="reason" maxlength="1000" value="{{ old('reason') }}"></label>
        <div class="sgi-actions"><button class="btn btn-primary" type="submit" name="scope" value="row">Guardar equipo/activo</button>@if($elementEdit)<a href="{{ route('sgi.index') }}#elements">Cancelar edición</a>@endif</div>
    </form></div></div>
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
