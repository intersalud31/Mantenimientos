@extends('sgi.layout')
@section('hide-success', '1')
@push('styles')
<style>
body.sgi .sgi-schedule td.sgi-units-cell {padding:0 16px 12px;white-space:normal}
body.sgi .sgi-units-list {border-left:3px solid #dbeafe;background:#f8fafc;padding:0 12px;margin-left:28px}
body.sgi .sgi-unit-row {display:grid;grid-template-columns:minmax(150px,1.4fr) repeat(3,minmax(130px,1fr)) auto;align-items:center;gap:12px;padding:12px 0;border-top:1px solid #e2e8f0}
body.sgi .sgi-unit-row:first-child {border-top:0}
@media (max-width:700px) {body.sgi .sgi-unit-row {grid-template-columns:repeat(2,minmax(140px,1fr)) auto}}
</style>
@endpush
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
        <tr><td class="table-row-number">{{ $loop->iteration }}</td><td>{{ \App\Support\Sgi\AssetDisplayName::label($element->name, $display['quantity'] > 1) }}@if(count($display['members']) === 1 && $element->code)<br><span class="mini">{{ $element->code }}</span>@endif @if(!$element->active)<br><span class="mini">(Inactivo)</span>@endif</td>
            <td>{{ $element->area_process ?? 'Sin registrar' }}</td><td>{{ $element->location ?? 'Sin registrar' }}</td><td>{{ $display['quantity'] }}</td>
            <td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$plan?->intervention] ?? $plan?->intervention ?? 'Sin plan' }}</td><td>{{ $plan?->responsible_process ?? 'Sin registrar' }}</td>
            <td>{{ $plan?->provider_personnel ?? 'Sin registrar' }}</td><td>{{ $row['frequency'] }}@if($plan && !$plan->active)<br><span>Plan inactivo</span>@endif</td>
            <td>
                @php
                    $multiple=count($display['members']) > 1;
                    $groupKey='sgi-units-'.$element->id.'-'.$loop->index;
                    $context=array_filter(['q'=>request('q')],fn ($value)=>$value!==null && $value!=='');
                    $elementActions=[['label'=>'Ver detalle','href'=>route('sgi.spaces.element',[$element->id]+$context+['from'=>'cronograma'])]];
                    if (\Illuminate\Support\Facades\Gate::allows('sgi.plan')) {
                        $elementActions[]=['label'=>'Editar','href'=>route('sgi.index',$context+($plan ? ['plan_edit'=>$plan->id] : ['element_edit'=>$element->id])).'#element-form'];
                    }
                    if ($element->mode==='individual' && \Illuminate\Support\Facades\Gate::allows('sgi.delete-asset')) {
                        $elementActions[]=['label'=>'Eliminar','type'=>'form','variant'=>'danger','action'=>route('sgi.spaces.remove',$element->id),
                            'fields'=>['version'=>$element->version,'confirm'=>1,'q'=>request('q','')],
                            'confirm'=>'¿Retirar este equipo? Solo se permite si no tiene planes ni historial.'];
                    }
                @endphp
                @if($multiple)
                    @php
                        $groupActions=[['label'=>'Ver equipos','type'=>'button','attributes'=>['data-sgi-units-toggle'=>$groupKey,'aria-expanded'=>'false','aria-controls'=>$groupKey]]];
                        if (!$plan && $element->active && \Illuminate\Support\Facades\Gate::allows('sgi.plan')) {
                            $bulkUnits=collect($display['members'])->values()->map(fn ($member,$index)=>['id'=>$member['element']->id,'version'=>$member['element']->version,'label'=>\App\Support\Sgi\AssetDisplayName::unit($member['element']->name,$index+1),'code'=>$member['element']->code])->all();
                            $bulkData=base64_encode(json_encode(['units'=>$bulkUnits,'name'=>\App\Support\Sgi\AssetDisplayName::label($element->name,true),'location'=>implode(' · ',array_filter([$element->area_process,$element->location]))],JSON_THROW_ON_ERROR));
                            $groupActions[]=['label'=>'Asignar plan','type'=>'button','attributes'=>['data-sgi-bulk-open'=>true,'data-group'=>$bulkData]];
                        }
                    @endphp
                    <x-panel.action-menu menu-id="{{ $groupKey }}-menu" label="Acciones del grupo" :actions="$groupActions" />
                @else
                    <x-panel.action-menu menu-id="sgi-element-actions-{{ $element->id }}-{{ $loop->index }}" label="Acciones del equipo o activo" :actions="$elementActions" />
                @endif
            </td></tr>
            @if($multiple)
            <tr id="{{ $groupKey }}" data-sgi-units-row hidden><td colspan="10" class="sgi-units-cell">
                    <div class="sgi-units-list" aria-label="Equipos de {{ \App\Support\Sgi\AssetDisplayName::label($element->name, true) }}">
                    @foreach($display['members'] as $member)
                        @php
                            $memberElement=$member['element']; $memberPlan=$member['plan'];
                            $dates=$memberPlan ? ($unitDates[$memberPlan->id] ?? null) : null;
                            $unitActions=[['label'=>'Ver detalle','href'=>route('sgi.spaces.element',[$memberElement->id]+$context+['from'=>'cronograma'])]];
                            if (\Illuminate\Support\Facades\Gate::allows('sgi.plan')) {
                                $unitActions[]=['label'=>'Editar','href'=>route('sgi.index',$context+($memberPlan ? ['plan_edit'=>$memberPlan->id] : ['element_edit'=>$memberElement->id])).'#element-form'];
                            }
                            if (\Illuminate\Support\Facades\Gate::allows('sgi.delete-asset')) {
                                $unitActions[]=['label'=>'Eliminar','type'=>'form','variant'=>'danger','action'=>route('sgi.spaces.remove',$memberElement->id),
                                    'fields'=>['version'=>$memberElement->version,'confirm'=>1,'q'=>request('q','')],
                                    'confirm'=>'¿Retirar este equipo? Solo se permite si no tiene planes ni historial.'];
                            }
                        @endphp
                        <div class="sgi-unit-row">
                            <div><span>{{ \App\Support\Sgi\AssetDisplayName::unit($memberElement->name, $loop->iteration) }}</span>@if($memberElement->code)<span class="mini"> · {{ $memberElement->code }}</span>@else<span class="mini"> · Sin código físico</span>@endif</div>
                            <div><span class="mini">Último mantenimiento / inspección</span><br>{{ $dates && $dates['last'] ? \Carbon\Carbon::parse($dates['last'])->format('d/m/Y') : 'Sin registrar' }}</div>
                            <div><span class="mini">Próxima intervención</span><br>
                                @if(!$memberPlan) Sin plan
                                @elseif($dates['status']==='review') Requiere revisión
                                @elseif($dates['status']==='inactive') Plan inactivo
                                @elseif($dates['next']) {{ \Carbon\Carbon::parse($dates['next'])->format('d/m/Y') }}@if($dates['end'] && $dates['end']!==$dates['next']) – {{ \Carbon\Carbon::parse($dates['end'])->format('d/m/Y') }}@endif
                                @else Sin fecha en los próximos 5 años @endif
                            </div>
                            <div><span class="mini">Frecuencia</span><br>{{ $member['frequency'] }}</div>
                            <x-panel.action-menu menu-id="{{ $groupKey }}-action-{{ $loop->index }}" label="Acciones del equipo" :actions="$unitActions" />
                        </div>
                    @endforeach
                </div>
            </td></tr>
            @endif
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
<script>
document.addEventListener('click', function (event) {
    const toggle=event.target.closest('[data-sgi-units-toggle]');
    if (!toggle) return;
    const row=document.getElementById(toggle.dataset.sgiUnitsToggle);
    if (!row) return;
    row.hidden=!row.hidden;
    toggle.setAttribute('aria-expanded',String(!row.hidden));
    toggle.textContent=row.hidden ? 'Ver equipos' : 'Ocultar equipos';
});
</script>
@can('sgi.plan')
@include('sgi.partials.bulk-plan-modal')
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
