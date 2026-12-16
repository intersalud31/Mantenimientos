@php($spaceContext = $spaceContext ?? false)
<div class="user-modal-shell" data-user-create-modal @if($elementEdit || old('mode') || old('entry_kind')) aria-hidden="false" @else hidden aria-hidden="true" @endif>
<div class="user-modal-backdrop" data-user-create-close></div><div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="sgi-asset-title" tabindex="-1"><div class="user-modal-header"><h2 id="sgi-asset-title">{{ $elementEdit ? 'Editar equipo/activo' : 'Añadir equipo/activo' }}</h2><button class="btn btn-ghost" type="button" data-user-create-close>Cerrar</button></div>
    <form method="post" action="{{ route('sgi.schedule.save') }}" data-sgi-form>@csrf
        <input type="hidden" name="id" value="{{ $elementEdit?->id }}"><input type="hidden" name="version" value="{{ $elementEdit?->version ?? 0 }}">
        <input type="hidden" name="plan_id" value="{{ $planEdit?->id }}"><input type="hidden" name="plan_version" value="{{ $planEdit?->version ?? 0 }}">
        @if($spaceContext)
        <input type="hidden" name="source_space" value="{{ $space->id }}"><input type="hidden" name="request_id" value="{{ old('request_id',(string)\Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" name="entry_kind" value="{{ old('entry_kind','units') }}" data-space-entry-kind>
        @endif
        <div class="sgi-grid">
            <label>Equipo/ Activo<input name="name" maxlength="160" required value="{{ old('name',$elementEdit?->name) }}"></label>
            @unless($spaceContext)
            <label>Espacio físico<select name="space_id" @disabled($elementEdit) data-space-select><option value="">Sin espacio asignado</option>@foreach($spaces as $optionSpace)<option value="{{ $optionSpace->id }}" data-name="{{ $optionSpace->name }}" data-site="{{ $optionSpace->site }}" @selected((string)old('space_id',$elementEdit?->space_id)===(string)$optionSpace->id)>{{ $optionSpace->name }}{{ $optionSpace->site ? ' · '.$optionSpace->site : '' }}</option>@endforeach</select>@if($elementEdit)<span class="mini"><a href="{{ route('sgi.spaces.element',$elementEdit->id) }}">Consultar ubicación y traslados</a></span>@endif</label>
            <label>Área / Proceso<input name="area_process" @readonly($elementEdit?->space_id) maxlength="160" value="{{ old('area_process',$elementEdit?->area_process) }}"></label>
            <label>Ubicación / Modalidad<input name="location" @readonly($elementEdit?->space_id) maxlength="200" value="{{ old('location',$elementEdit?->location) }}" placeholder="Sede, espacio o modalidad de atención"></label>
            @endunless
            <label>Código físico (opcional)<input name="code" maxlength="100" value="{{ old('code',$elementEdit?->code) }}"></label>
            @if($spaceContext)
            <label data-space-unit-count>Unidades a registrar<input type="number" name="unit_count" min="1" max="100" required value="{{ old('unit_count',1) }}"></label>
            <label data-space-group-quantity @if(old('entry_kind')!=='group') hidden @endif>Cantidad del conjunto<input type="number" name="quantity" min="1" max="1000000" value="{{ old('quantity',1) }}" @disabled(old('entry_kind')!=='group')></label>
            @else
            <label>Tipo de inventario<select name="mode">@foreach(['individual'=>'Individual','quantity'=>'Agrupación por cantidad','space'=>'Espacio físico'] as $value=>$label)<option value="{{ $value }}" @selected(old('mode',$elementEdit?->mode)===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Cantidad de inventario<input type="number" name="quantity" min="1" max="1000000" required value="{{ old('quantity',$elementEdit?->quantity ?? 1) }}"></label>
            <label>Estado<select name="active"><option value="1" @selected(old('active',$elementEdit?->active ?? 1)==1)>Activo</option><option value="0" @selected(old('active',$elementEdit?->active ?? 1)==0)>Inactivo</option></select></label>
            @endif
        </div>
        @if($spaceContext)
        <label class="sgi-actions"><span><input type="checkbox" name="with_plan" value="1" data-space-with-plan @checked(old('with_plan'))> Definir plan de intervención</span></label>
        <fieldset data-space-plan-fields @disabled(!old('with_plan')) @if(!old('with_plan')) hidden @endif>
        @endif
        <h3>Mantenimiento / Inspección del activo</h3>
        @include('sgi.plan-fields',['includeElement'=>false,'quantityField'=>'plan_quantity','planActiveField'=>'plan_active'])
        @if($spaceContext)</fieldset>@endif
        <label>Motivo (opcional)<input name="reason" maxlength="1000" value="{{ old('reason') }}"></label>
        <div class="sgi-actions"><button class="btn btn-primary" type="submit" name="scope" value="{{ $spaceContext ? 'space' : 'row' }}">Guardar equipo/activo</button>@if($elementEdit)<a href="{{ route('sgi.index') }}#elements">Cancelar edición</a>@endif</div>
    </form></div></div>
