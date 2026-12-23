        <div class="sgi-grid">
            @if($includeElement)
            <label>Elemento<select name="element_id" required><option value="">Seleccione</option>
                @foreach($elements as $element)
                    @if($element->active)<option value="{{ $element->id }}" @selected(old('element_id',$planEdit?->element_id)==$element->id)>#{{ $element->id }} · {{ $element->name }}</option>@endif
                @endforeach
            </select></label>
            @endif
            @if(!($locationActivity ?? false))
            <label data-intervention-type>Mantenimiento / Inspección<select name="intervention" required><option value="">Seleccione</option>
                @if($planEdit && !in_array($planEdit->intervention,$interventions,true))
                <option value="{{ $planEdit->intervention }}" selected>{{ $planEdit->intervention }} (registro anterior)</option>
                @endif
                @foreach($interventions as $intervention)
                @if(($firstDate ?? false) && !in_array($intervention,['Inspección','M Preventivo'],true)) @continue @endif
                <option value="{{ $intervention }}" @selected(old('intervention',$planEdit?->intervention)===$intervention)>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$intervention] ?? $intervention }}</option>
                @endforeach
            </select></label>
            @endif
            <label>Proceso responsable<input name="responsible_process" maxlength="160" value="{{ old('responsible_process',$planEdit?->responsible_process) }}"></label>
            <label>Proveedor / Personal<input name="provider_personnel" maxlength="200" value="{{ old('provider_personnel',$planEdit?->provider_personnel) }}"></label>
            <input type="hidden" name="{{ $quantityField }}" value="{{ $planEdit?->quantity ?? ($includeElement ? 1 : '') }}">
            @if($firstDate ?? false)
            <label>Fecha de referencia<select name="reference_kind" required><option value="purchase">Fecha de compra</option><option value="last_maintenance">Último mantenimiento o inspección</option></select></label>
            <label>Fecha<input type="date" name="anchor" required value="{{ old('anchor') }}"></label>
            @else
            <label>{{ ($editRule['start_is_first'] ?? false) ? 'Primera fecha prevista' : 'Fecha de referencia' }}<input type="date" name="anchor" required @readonly($planDateLocked ?? false) value="{{ old('anchor',$planEdit?->anchor) }}">@if($planDateLocked ?? false)<span class="mini">La fecha está protegida porque el plan tiene actividades registradas.</span>@endif</label>
            @endif
            <input type="hidden" name="until" value="{{ $planEdit?->until }}">
            @php($historicalFrequency=$planEdit && !in_array($editFrequency,['weekly','monthly','bimonthly','quarterly','semiannual','annual','twice_monthly'],true))
            @if($historicalFrequency)
            <label>Frecuencia<span>{{ \App\Services\Sgi\PlanningOptions::label($editRule) }} (configuración conservada)</span></label>
            <input type="hidden" name="frequency" value="preserve">
            @else
            <label>Frecuencia<select name="frequency" required>@foreach($frequencies as $value=>$label)@if(in_array($value,['weekly','monthly','bimonthly','quarterly','semiannual','annual','twice_monthly'],true))<option value="{{ $value }}" @selected(old('frequency',$editFrequency)===$value)>{{ $value==='twice_monthly' ? 'Dos veces al mes' : $label }}</option>@endif @endforeach</select></label>
            @endif
            <input type="hidden" name="{{ $planActiveField }}" value="{{ $planEdit?->active ?? 1 }}">
            <input type="hidden" name="document_policy" value="{{ $planEdit?->document_policy ?? 'optional' }}">
        </div>
