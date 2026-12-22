@php($spaceContext = $spaceContext ?? false)
<div class="user-modal-shell" data-user-create-modal @if($elementEdit || old('mode') || old('entry_kind')) aria-hidden="false" @else hidden aria-hidden="true" @endif>
<div class="user-modal-backdrop" data-user-create-close></div><div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="sgi-asset-title" tabindex="-1"><div class="user-modal-header"><h2 id="sgi-asset-title">{{ $elementEdit ? 'Editar equipo/activo' : 'Añadir equipo/activo' }}</h2><button class="btn btn-ghost" type="button" data-user-create-close>Cerrar</button></div>
    <form method="post" action="{{ route('sgi.schedule.save') }}" data-sgi-form>@csrf
        <input type="hidden" name="scope" value="{{ $spaceContext ? 'space' : (($planEdit || old('with_plan')) ? 'row' : 'element') }}" @unless($spaceContext) data-sgi-plan-scope @endunless>
        <input type="hidden" name="id" value="{{ $elementEdit?->id }}"><input type="hidden" name="version" value="{{ $elementEdit?->version ?? 0 }}">
        <input type="hidden" name="plan_id" value="{{ $planEdit?->id }}"><input type="hidden" name="plan_version" value="{{ $planEdit?->version ?? 0 }}">
        @if($spaceContext)
        <input type="hidden" name="source_space" value="{{ $space->id }}"><input type="hidden" name="request_id" value="{{ old('request_id',(string)\Illuminate\Support\Str::uuid()) }}">
        <label>¿Qué deseas registrar?<select name="entry_kind" data-space-entry-kind>
            <option value="units" @selected(old('entry_kind','units')==='units')>Equipo/activo</option>
            @if($space->id)<option value="intervention" @selected(old('entry_kind')==='intervention')>Mantenimiento de la ubicación</option>@endif
        </select></label>
        <p class="mini" data-kind-description="units">Registra equipos o elementos del inventario de esta ubicación. Ejemplos: Sillas, aires acondicionados, extintores y botiquines.</p>
        @if($space->id)<p class="mini" data-kind-description="intervention" hidden>Registra mantenimientos o inspecciones de las instalaciones de esta ubicación. Ejemplos: Pintura de paredes, reparación de pisos e inspección de techos.</p>@endif
        @endif
        <div class="sgi-grid">
            <div class="sgi-name-field"><label><span data-element-name-label>Equipo/ Activo</span><input name="name" data-name-suggestions autocomplete="off" maxlength="160" required value="{{ old('name',$elementEdit?->name) }}" aria-autocomplete="list" aria-expanded="false"></label><div class="sgi-name-options" data-name-options hidden></div><button type="button" class="sgi-name-change" data-name-change hidden>Cambiar selección</button></div>
            @unless($spaceContext)
            <label>Espacio físico<select name="space_id" @disabled($elementEdit) data-space-select><option value="">Sin espacio asignado</option>@foreach($spaces as $optionSpace)<option value="{{ $optionSpace->id }}" data-name="{{ $optionSpace->name }}" data-site="{{ $optionSpace->site }}" @selected((string)old('space_id',$elementEdit?->space_id)===(string)$optionSpace->id)>{{ $optionSpace->name }}{{ $optionSpace->site ? ' · '.$optionSpace->site : '' }}</option>@endforeach</select>@if($elementEdit)<span class="mini"><a href="{{ route('sgi.spaces.element',$elementEdit->id) }}">Consultar ubicación y traslados</a></span>@endif</label>
            <label>Área / Proceso<input name="area_process" @readonly($elementEdit?->space_id) maxlength="160" value="{{ old('area_process',$elementEdit?->area_process) }}"></label>
            <label>Ubicación / Modalidad<input name="location" @readonly($elementEdit?->space_id) maxlength="200" value="{{ old('location',$elementEdit?->location) }}" placeholder="Sede, espacio o modalidad de atención"></label>
            @endunless
            <label data-space-code>Código físico (opcional)<input name="code" maxlength="100" value="{{ old('code',$elementEdit?->code) }}"></label>
            @if($spaceContext)
            <label data-space-unit-count>Cantidad<input type="number" name="unit_count" min="1" max="100" required value="{{ old('unit_count',1) }}"></label>
            <label data-space-group-quantity @if(old('entry_kind')!=='group') hidden @endif>Cantidad del conjunto<input type="number" name="quantity" min="1" max="1000000" value="{{ old('quantity',1) }}" @disabled(old('entry_kind')!=='group')></label>
            @else
            <p class="mini">Tipo y cantidad del inventario se gestionan desde Espacios.</p>
            <label>Estado<select name="active"><option value="1" @selected(old('active',$elementEdit?->active ?? 1)==1)>Activo</option><option value="0" @selected(old('active',$elementEdit?->active ?? 1)==0)>Inactivo</option></select></label>
            @endif
        </div>
        @if($spaceContext || !$planEdit)
        <label class="sgi-plan-toggle"><input type="checkbox" name="with_plan" value="1" data-space-with-plan @checked(old('with_plan'))><span>Definir plan de intervención</span></label>
        <fieldset data-space-plan-fields @disabled(!old('with_plan')) @if(!old('with_plan')) hidden @endif>
        @endif
        <h3>Mantenimiento / Inspección del activo</h3>
        @include('sgi.plan-fields',['includeElement'=>false,'quantityField'=>'plan_quantity','planActiveField'=>'plan_active'])
        @if($spaceContext || !$planEdit)</fieldset>@endif
        @if($spaceContext)<label data-location-observations hidden>Observaciones<textarea name="location_observations" maxlength="16000" disabled>{{ old('location_observations') }}</textarea></label>@endif
        <label>Motivo (opcional)<input name="reason" maxlength="1000" value="{{ old('reason') }}"></label>
        <div class="sgi-actions"><button class="btn btn-primary" type="submit">Guardar equipo/activo</button>@if($elementEdit)<a href="{{ route('sgi.index') }}#elements">Cancelar edición</a>@endif</div>
    </form></div></div>
