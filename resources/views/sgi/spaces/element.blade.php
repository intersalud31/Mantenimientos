@extends('sgi.layout')
@section('title','Ficha del activo SGI')
@section('content')
<section class="module-header"><div class="module-header-copy"><h1 class="module-header-title">{{ $element->name }}</h1><p class="module-header-subtitle">@if($element->code){{ $element->code }} · @endif{{ $spaces->firstWhere('id',$element->space_id)?->name ?? 'Sin ubicación asignada' }}</p></div>@if(($scheduleContext['from'] ?? null)==='cronograma')<a class="btn btn-ghost" href="{{ route('sgi.index',array_filter(['q'=>$scheduleContext['q'] ?? null])) }}#elements">Volver al cronograma</a>@else<a class="btn btn-ghost" href="{{ route('sgi.spaces.show',$element->space_id ?? 0) }}">Volver a la ubicación</a>@endif</section>
@if($element->mode==='quantity')
<section class="card panel-card" role="status"><strong>Conjunto histórico pendiente de individualización</strong>
<p>Este registro conserva {{ $element->quantity }} unidades y sus planes históricos. Para nuevos equipos, crea un registro individual desde Cronograma. La individualización de este conjunto requiere revisión de su historial.</p></section>
@endif
<section class="card panel-card"><div class="panel-card-header"><h2 class="panel-section-title">Planes de intervención</h2></div><div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Intervención</th><th>Frecuencia</th><th>Inicio</th><th>Cantidad</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@forelse($plans->where('element_id',$element->id) as $plan)@php($retired=$retirements->firstWhere('subject',(string)$plan->id))<tr><td>{{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$plan->intervention] ?? $plan->intervention }}</td><td>{{ \App\Services\Sgi\PlanningOptions::label(json_decode($plan->rule,true)) }}</td><td>{{ \Carbon\Carbon::parse($plan->anchor)->format('d/m/Y') }}</td><td>{{ $plan->quantity }}</td><td>{{ $retired ? 'Retirado' : ($plan->active ? 'Activo' : 'Inactivo') }}</td><td>
@can('sgi.plan') @can('sgi.cancel') @if(!$retired)
<button type="button" class="btn secondary" data-retire-plan data-action="{{ route('sgi.plans.retire',['id'=>$element->id,'plan'=>$plan->id]) }}" data-version="{{ $plan->version }}" data-name="{{ $plan->intervention }}">Retirar plan</button>
@endif @endcan @endcan
</td></tr>@empty<tr><td colspan="6" class="muted">Sin plan definido.</td></tr>@endforelse
</tbody></table></div></section>
@can('sgi.plan') @can('sgi.cancel')
<div class="user-modal-shell" data-retire-modal hidden aria-hidden="true">
    <div class="user-modal-backdrop" data-retire-close></div>
    <div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="retire-plan-title" tabindex="-1">
        <div class="user-modal-header"><h2 id="retire-plan-title" class="panel-section-title-lg">Retirar plan</h2><button type="button" class="btn btn-ghost" data-retire-close>Cerrar</button></div>
        <p>Se retirará <strong data-retire-name></strong> y se cancelarán sus programaciones pendientes. Se conservarán las ejecuciones y constancias.</p>
        <form method="post" data-retire-form>@csrf
            <input type="hidden" name="version" data-retire-version>
            <input type="hidden" name="from" value="{{ $scheduleContext['from'] ?? '' }}"><input type="hidden" name="q" value="{{ $scheduleContext['q'] ?? '' }}">
            <label>Motivo del retiro<textarea name="reason" required maxlength="1000" rows="3"></textarea></label>
            <label class="sgi-plan-toggle"><input type="checkbox" name="confirm" value="1" required><span>Confirmo el retiro y la cancelación de las programaciones pendientes</span></label>
            <div class="sgi-actions"><button class="btn secondary" type="button" data-retire-close>Cancelar</button><button class="btn btn-primary" type="submit">Retirar plan</button></div>
        </form>
    </div>
</div>
<script>
(() => {
    const modal=document.querySelector('[data-retire-modal]'), form=modal.querySelector('[data-retire-form]'); let trigger=null;
    const close=()=>{modal.hidden=true;modal.setAttribute('aria-hidden','true');if(trigger?.isConnected)trigger.focus();};
    document.addEventListener('click',event=>{const button=event.target.closest('[data-retire-plan]');
        if(button){trigger=button;form.reset();form.action=button.dataset.action;form.querySelector('[data-retire-version]').value=button.dataset.version;
            modal.querySelector('[data-retire-name]').textContent=button.dataset.name;modal.hidden=false;modal.setAttribute('aria-hidden','false');modal.querySelector('textarea').focus();}
        else if(event.target.closest('[data-retire-close]'))close();});
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!modal.hidden)close();});
})();
</script>
@endcan @endcan
@if($schedules->isNotEmpty() || count($pending)>0)
<section class="card panel-card"><div class="panel-card-header"><div class="panel-title-block"><h2 class="panel-section-title">Actividades pendientes</h2></div></div>
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Actividad</th><th>Fecha</th><th>Ubicación registrada</th><th>Acceso</th></tr></thead><tbody>
@foreach($schedules as $schedule)@php($snapshot=json_decode($schedule->snapshot,true))<tr><td>Programada</td><td>{{ \Carbon\Carbon::parse($schedule->scheduled_on)->format('d/m/Y') }}</td><td>{{ $snapshot['element']['area_process'] ?? 'Sin registrar' }}</td><td><a href="{{ route('sgi.programmed',['q'=>$element->name]) }}">Ver programados</a></td></tr>@endforeach
@foreach($pending as $activity)@php($snapshot=json_decode($activity->snapshot,true))<tr><td>Confirmada con saldo pendiente</td><td>{{ \Carbon\Carbon::parse($activity->scheduled_end)->format('d/m/Y') }}</td><td>{{ $snapshot['element']['area_process'] ?? 'Sin registrar' }}</td><td><a href="{{ route('sgi.upcoming',['q'=>$element->name]) }}">Ver próximos</a></td></tr>@endforeach
@if($schedules->isEmpty() && count($pending)===0)<tr><td colspan="4" class="muted">No hay programaciones ni actividades confirmadas pendientes.</td></tr>@endif
</tbody></table></div></section>
@endif
@can('sgi.plan')@if($element->active && $element->mode!=='space')
<section class="card panel-card"><details @if(old('moved_on')) open @endif><summary>Trasladar {{ $element->mode==='quantity' ? 'conjunto completo' : 'equipo/activo' }}</summary>
<form method="post" action="{{ route('sgi.spaces.move',$element->id) }}" data-sgi-form>@csrf
<input type="hidden" name="request_id" value="{{ old('request_id',(string)\Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="version" value="{{ $element->version }}">
<div class="sgi-grid"><label>Ubicación de destino<select name="space_id" required><option value="0">Sin ubicación asignada</option>@foreach($spaces as $destination)@if($destination->active && $destination->id!==$element->space_id)<option value="{{ $destination->id }}" @selected(old('space_id')==$destination->id)>{{ $destination->name }}{{ $destination->site ? ' · '.$destination->site : '' }}</option>@endif @endforeach</select></label>
<label>Fecha del traslado<input type="date" name="moved_on" required max="{{ now('America/Bogota')->format('Y-m-d') }}" value="{{ old('moved_on',now('America/Bogota')->format('Y-m-d')) }}"></label></div>
<label>Motivo<input name="reason" required maxlength="1000" value="{{ old('reason') }}"></label>
<div class="sgi-actions"><button type="submit" class="btn btn-primary">Registrar traslado</button></div>
</form></details></section>
@endif @endcan
<section class="card panel-card"><h2 class="panel-section-title">Observaciones e historial</h2>
@foreach($retirements as $retirement)<article class="sgi-row"><strong>Plan retirado: {{ ['M Preventivo'=>'Mantenimiento preventivo','M Correctivo'=>'Mantenimiento correctivo'][$retirement->intervention] ?? $retirement->intervention }}</strong><p class="muted">{{ \Carbon\Carbon::parse($retirement->created_at)->timezone('America/Bogota')->format('d/m/Y H:i') }} · {{ $retirement->actor_name ?? $retirement->actor_reference }}</p><p class="sgi-note-text">{{ $retirement->reason }}</p>
@php($cancelled=$planCancellations->get((int)$retirement->subject,collect()))
@if($cancelled->isNotEmpty())<details><summary>Programaciones canceladas ({{ $cancelled->count() }})</summary>@foreach($cancelled as $item)<p>{{ \Carbon\Carbon::parse($item->scheduled_on)->format('d/m/Y') }} · {{ $item->actor_name ?? $item->actor_reference }} · {{ $item->reason }}</p>@endforeach</details>@endif
</article>@endforeach
@if($notesReady) @can('sgi.execute')
<form method="post" action="{{ route('sgi.elements.observations.store',$element->id) }}" data-sgi-form>@csrf
<input type="hidden" name="request_id" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><input type="hidden" name="from_detail" value="1">
<label>Tipo<select name="category">@foreach($categories as $key=>$category)<option value="{{ $key }}">{{ $category }}</option>@endforeach</select></label>
<label>Observación<textarea name="body" required maxlength="16000"></textarea></label><div class="sgi-actions"><button class="btn btn-primary">Guardar observación</button></div></form>
@endcan @endif
@forelse($entries as $entry)<article class="sgi-row"><strong>{{ $entry->kind==='execution' ? 'Observación de ejecución' : ($categories[$entry->category] ?? 'Observación') }}</strong><p class="muted">{{ \Carbon\Carbon::parse($entry->created_at)->timezone('America/Bogota')->format('d/m/Y H:i') }} · {{ $entry->registered_by }}</p><p class="sgi-note-text">{{ $entry->body }}</p>@if($entry->evidence_path)<a href="{{ route('sgi.evidence',$entry->id) }}">Ver constancia PDF</a>@endif</article>@empty<p class="muted">Sin observaciones registradas.</p>@endforelse
<x-panel.pagination :paginator="$entries" label="Paginación de observaciones" />
@if($element->mode!=='space')<div class="panel-card-header"><h3 class="panel-section-title">Historial de traslados</h3></div>
<div class="sgi-scroll"><table class="panel-table"><thead><tr><th>Fecha</th><th>Origen</th><th>Destino</th><th>Motivo</th><th>Registrado por</th></tr></thead><tbody>
@forelse($movements as $movement)<tr><td>{{ \Carbon\Carbon::parse($movement->moved_on)->format('d/m/Y') }}</td><td>{{ $movement->from_name ?? 'Sin ubicación asignada' }}</td><td>{{ $movement->to_name ?? 'Sin ubicación asignada' }}</td><td>{{ $movement->reason }}</td><td>{{ $movement->actor_name ?? $movement->actor_reference }}</td></tr>@empty<tr><td colspan="5" class="muted">Sin traslados registrados. No se infieren movimientos anteriores.</td></tr>@endforelse
</tbody></table></div>@endif</section>
@endsection
