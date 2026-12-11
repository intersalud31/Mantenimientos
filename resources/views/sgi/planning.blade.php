@extends('sgi.layout')
@section('content')
<header class="topline"><div><p class="section-kicker">Planificación independiente de TI</p><h1>Cronograma SGI</h1><p class="muted">Elementos → planes → propuesta revisada → actividades confirmadas.</p></div><span class="badge-area">{{ $year }}</span></header>
<section class="card" aria-labelledby="activities-title">
    <h2 id="activities-title">Actividades confirmadas</h2>
    <form method="get" action="{{ route('sgi.index') }}" class="sgi-grid">
        <label>Año<input type="number" name="year" value="{{ $year }}" min="1900" max="2199" required></label>
        <label>Mes<select name="month"><option value="">Todos</option>@foreach(range(1,12) as $m)<option value="{{ $m }}" @selected((int)request('month')===$m)>{{ $m }}</option>@endforeach</select></label>
        <label>Plan<select name="plan"><option value="">Todos</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected((int)request('plan')===$plan->id)>#{{ $plan->id }} · {{ $plan->intervention }}</option>@endforeach</select></label>
        <div class="sgi-actions"><button class="btn" type="submit">Consultar</button><a href="{{ route('sgi.index') }}">Limpiar filtros</a></div>
    </form>
    <p class="mini">{{ $activities->total() }} actividades · La consulta no genera ni modifica programación.</p>
    <div class="sgi-grid">
        @forelse($activities as $activity)
        <article class="card"><span class="badge-area">#{{ $activity->id }}</span><h3>{{ $activity->snapshot['element']['name'] }}</h3>
            <p>{{ $activity->snapshot['plan']['intervention'] }}</p><p><strong>{{ $activity->scheduled_start }} → {{ $activity->scheduled_end }}</strong></p>
            <p class="mini">Original: {{ $activity->starts_on }} → {{ $activity->ends_on }} · {{ $activity->precision }}</p>
            <p>Responsable: {{ $activity->snapshot['plan']['responsible'] }}</p>
            <p>Original {{ $activity->totals['original'] }} · Autorizado {{ $activity->totals['authorized'] }}<br>Ejecutado {{ $activity->totals['executed'] }} · Cancelado {{ $activity->totals['cancelled'] }} · Pendiente {{ $activity->totals['pending'] }}</p>
        </article>
        @empty<p class="muted">No hay actividades confirmadas para esta consulta.</p>@endforelse
    </div>
    <nav class="sgi-actions" aria-label="Páginas de actividades">@if($activities->previousPageUrl())<a href="{{ $activities->previousPageUrl() }}">Anterior</a>@endif<span>Página {{ $activities->currentPage() }}</span>@if($activities->nextPageUrl())<a href="{{ $activities->nextPageUrl() }}">Siguiente</a>@endif</nav>
</section>
@can('sgi.plan')
<section class="card"><h2>Preparar programación anual</h2><p class="mini">Se omiten ocurrencias ya confirmadas. La propuesta no crea actividades hasta su confirmación.</p>
    <form method="post" action="{{ route('sgi.propose') }}" data-sgi-form class="sgi-grid">@csrf
        <label>Año a programar<input name="year" type="number" min="1900" max="2199" value="{{ $year }}" required></label>
        <div class="sgi-actions"><button class="btn" type="submit">Generar propuesta</button></div>
    </form>
    <details id="proposal-list"><summary>Propuestas recientes</summary>@forelse($proposals as $proposal)<p><a href="{{ route('sgi.proposal',$proposal->id) }}">{{ $proposal->year }} · {{ $proposal->status }} · {{ $proposal->id }}</a></p>@empty<p>Sin propuestas.</p>@endforelse</details>
</section>
<section class="card" id="elements"><h2>Elementos</h2><p class="mini">El código físico es opcional. Los registros desactivados se conservan.</p>
    <div class="sgi-scroll"><table><thead><tr><th>ID / elemento</th><th>Modalidad</th><th>Cantidad</th><th>Estado</th><th>Acción</th></tr></thead><tbody>
    @foreach($elements as $element)<tr><td>#{{ $element->id }} · {{ $element->name }}<br>{{ $element->code }}</td><td>{{ $element->mode }}</td><td>{{ $element->quantity }}</td><td>{{ $element->active ? 'Activo' : 'Inactivo' }}</td><td><a href="{{ route('sgi.index',['element_edit'=>$element->id]) }}#element-form">Editar</a></td></tr>@endforeach
    </tbody></table></div>
    <details id="element-form" @if($elementEdit || old('mode')) open @endif><summary>{{ $elementEdit ? 'Editar elemento #'.$elementEdit->id : 'Crear elemento' }}</summary>
    <form method="post" action="{{ route('sgi.elements.save') }}" data-sgi-form>@csrf
        <input type="hidden" name="id" value="{{ $elementEdit?->id }}"><input type="hidden" name="version" value="{{ $elementEdit?->version ?? 0 }}">
        <div class="sgi-grid">
            <label>Nombre<input name="name" maxlength="160" required value="{{ old('name',$elementEdit?->name) }}"></label>
            <label>Código físico (opcional)<input name="code" maxlength="100" value="{{ old('code',$elementEdit?->code) }}"></label>
            <label>Modalidad<select name="mode">@foreach(['individual'=>'Individual','quantity'=>'Agrupación por cantidad','space'=>'Espacio físico'] as $value=>$label)<option value="{{ $value }}" @selected(old('mode',$elementEdit?->mode)===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Cantidad de inventario<input type="number" name="quantity" min="1" max="1000000" required value="{{ old('quantity',$elementEdit?->quantity ?? 1) }}"></label>
            <label>Estado<select name="active"><option value="1" @selected(old('active',$elementEdit?->active ?? 1)==1)>Activo</option><option value="0" @selected(old('active',$elementEdit?->active ?? 1)==0)>Inactivo</option></select></label>
            <label>Motivo<input name="reason" required maxlength="1000"></label>
        </div><div class="sgi-actions"><button class="btn" type="submit">Guardar elemento</button>@if($elementEdit)<a href="{{ route('sgi.index') }}#elements">Cancelar edición</a>@endif</div>
    </form></details>
</section>
<section class="card" id="plans"><h2>Planes de intervención</h2>
    <div class="sgi-scroll"><table><thead><tr><th>Plan</th><th>Elemento</th><th>Responsable</th><th>Alcance</th><th>Estado</th><th>Acción</th></tr></thead><tbody>
    @foreach($plans as $plan)<tr><td>#{{ $plan->id }} · {{ $plan->intervention }}</td><td>#{{ $plan->element_id }}</td><td>{{ $plan->responsible }}</td><td>{{ $plan->quantity }}</td><td>{{ $plan->active ? 'Activo' : 'Inactivo' }}</td><td><a href="{{ route('sgi.index',['plan_edit'=>$plan->id]) }}#plan-form">Editar</a></td></tr>@endforeach
    </tbody></table></div>
    @php($r = $planEdit ? json_decode($planEdit->rule,true) : [])
    <details id="plan-form" @if($planEdit || old('intervention')) open @endif><summary>{{ $planEdit ? 'Editar plan #'.$planEdit->id : 'Crear plan' }}</summary>
    <form method="post" action="{{ route('sgi.plans.save') }}" data-sgi-form>@csrf
        <input type="hidden" name="id" value="{{ $planEdit?->id }}"><input type="hidden" name="version" value="{{ $planEdit?->version ?? 0 }}">
        <div class="sgi-grid">
            <label>Elemento<select name="element_id" required><option value="">Seleccione</option>
                @foreach($elements as $element)
                    @if($element->active)<option value="{{ $element->id }}" @selected(old('element_id',$planEdit?->element_id)==$element->id)>#{{ $element->id }} · {{ $element->name }}</option>@endif
                @endforeach
            </select></label>
            <label>Intervención<input name="intervention" maxlength="120" required value="{{ old('intervention',$planEdit?->intervention) }}" placeholder="Ej. Inspección de botiquín"></label>
            <label>Responsable interno de seguimiento<input name="responsible" maxlength="160" required value="{{ old('responsible',$planEdit?->responsible) }}"></label>
            <label>Cantidad por ocurrencia<input type="number" name="quantity" min="1" max="1000000" required value="{{ old('quantity',$planEdit?->quantity ?? 1) }}"></label>
            <label>Fecha de anclaje<input type="date" name="anchor" required value="{{ old('anchor',$planEdit?->anchor) }}"></label>
            <label>Finalización (opcional)<input type="date" name="until" value="{{ old('until',$planEdit?->until) }}"></label>
            <label>Frecuencia<select name="frequency">@foreach(['monthly'=>'Mensual','quarterly'=>'Trimestral','semiannual'=>'Semestral','annual'=>'Anual','twice_monthly'=>'Dos veces al mes (1–15 / 16–fin)','interval'=>'Intervalo personalizado','calendar'=>'Meses / periodos específicos','dates'=>'Fechas exactas'] as $value=>$label)<option value="{{ $value }}" @selected(old('frequency',$planEdit ? ($r['mode']==='interval' ? 'interval' : $r['mode']) : 'monthly')===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Estado<select name="active"><option value="1" @selected(old('active',$planEdit?->active ?? 1)==1)>Activo</option><option value="0" @selected(old('active',$planEdit?->active ?? 1)==0)>Inactivo</option></select></label>
            <label>Política documental futura<select name="document_policy">@foreach(['optional'=>'Opcional','per_execution'=>'Por ejecución','closure'=>'Al cierre'] as $value=>$label)<option value="{{ $value }}" @selected(old('document_policy',$planEdit?->document_policy)===$value)>{{ $label }}</option>@endforeach</select></label>
        </div>
        <details @if($planEdit) open @endif><summary>Configuración personalizada (según frecuencia)</summary><div class="sgi-grid">
            <label>Intervalo: cada<input type="number" name="every" min="1" max="1200" value="{{ old('every',$r['every'] ?? 1) }}"></label>
            <label>Unidad<select name="unit">@foreach(['days'=>'Días','weeks'=>'Semanas','months'=>'Meses','years'=>'Años'] as $value=>$label)<option value="{{ $value }}" @selected(old('unit',$r['unit'] ?? 'months')===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Meses: números separados por coma<input name="months" maxlength="40" value="{{ old('months',implode(',',$r['months'] ?? range(1,12))) }}"></label>
            <label>Periodos: inicio-fin, separados por coma<input name="slots" maxlength="200" value="{{ old('slots',implode(',',array_map(fn($s)=>implode('-',$s),$r['slots'] ?? [[1,31]]))) }}" placeholder="1-15,16-31"></label>
            <label>Fechas exactas: YYYY-MM-DD<textarea name="dates" rows="3" maxlength="32000">{{ old('dates',implode(',',$r['dates'] ?? [])) }}</textarea></label>
        </div></details>
        <label>Motivo<input name="reason" required maxlength="1000"></label>
        <p class="mini">La política se conserva para etapas posteriores; aquí no se ejecutan actividades ni se cargan archivos. Los planes confirmados conservan su anclaje y frecuencia.</p>
        <div class="sgi-actions"><button class="btn" type="submit">Guardar plan</button>@if($planEdit)<a href="{{ route('sgi.index') }}#plans">Cancelar edición</a>@endif</div>
    </form></details>
</section>
@endcan
@endsection
