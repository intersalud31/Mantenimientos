<input type="hidden" name="last_id" value="{{ $lastId }}">
<input type="hidden" name="expected_name" value="{{ $equipment->nombre }}">
<input type="hidden" name="expected_area" value="{{ $equipment->area_id }}">
<input type="hidden" name="request_id" value="{{ empty($returnForm) && old('accion')==='asignar' ? old('request_id',(string)\Illuminate\Support\Str::uuid()) : (string)\Illuminate\Support\Str::uuid() }}">
