<div class="user-modal-shell" data-schedule-create-modal hidden aria-hidden="true">
<div class="user-modal-backdrop" data-schedule-create-close></div>
<div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="schedule-create-title" tabindex="-1">
<div class="user-modal-header"><h2 id="schedule-create-title">Añadir equipo/activo</h2><button type="button" class="btn btn-ghost" data-schedule-create-close>Cerrar</button></div>
<form method="post" action="{{ route('sgi.schedule.save') }}" data-sgi-form>
@csrf
<input type="hidden" name="scope" value="schedule-create"><input type="hidden" name="request_id" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<div class="sgi-grid">
<input type="hidden" name="entry_kind" value="units" data-create-kind>
<label>Equipo / activo<input name="name" required maxlength="160"></label>
<label>Ubicación registrada<select name="space_id" data-space-select><option value="">Sin ubicación asignada</option>@foreach($spaces as $optionSpace)<option value="{{ $optionSpace->id }}" data-name="{{ $optionSpace->name }}" data-site="{{ $optionSpace->site }}">{{ $optionSpace->name }}{{ $optionSpace->site ? ' · '.$optionSpace->site : '' }}</option>@endforeach</select></label>
<label>Área / proceso<input name="area_process" maxlength="160"></label>
<label>Ubicación / modalidad<input name="location" maxlength="200"></label>
<label data-create-count-label>Cantidad de equipos<input type="number" name="unit_count" value="1" min="1" max="100" required></label>
<label data-create-group hidden>Cantidad del conjunto<input type="number" name="quantity" min="1" max="1000000" value="1" disabled></label>
</div>
<details><summary>Códigos de activo (opcionales)</summary><p class="mini">Puedes dejarlos vacíos y asignarlos posteriormente. Cada equipo tendrá su identificador SGI.</p><div class="sgi-grid" data-unit-codes></div></details>
@include('sgi.plan-fields',['includeElement'=>false,'quantityField'=>'plan_quantity','planActiveField'=>'plan_active','firstDate'=>true])
<div class="sgi-actions"><button type="submit" class="btn btn-primary">Guardar equipo/activo</button></div>
</form></div></div>
