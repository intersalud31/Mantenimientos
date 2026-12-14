@extends('sgi.layout')
@section('content')
<header><h1>Propuesta {{ $proposal->year }}</h1><p>{{ $proposal->status }} · Versión {{ $proposal->version }} · {{ count($proposal->rows) }} ocurrencias</p></header>
@if($proposal->stale)<p class="sgi-message sgi-error" role="alert">Los elementos o planes cambiaron. Esta propuesta está desactualizada: genere una nueva.</p>@endif
<section class="card"><h2>Revisar programación</h2><p class="mini">Cada ajuste conserva el periodo original y requiere motivo. Desmarque una ocurrencia para excluirla de esta confirmación, sin cancelarla ni eliminar históricos.</p>
@forelse($rows as $key=>$row)
<article class="sgi-row"><h3>{{ $row['element']['name'] }} · {{ $row['plan']['intervention'] }}</h3>
    <p>Original: {{ $row['window']['start'] }} → {{ $row['window']['end'] }} · {{ $row['window']['precision'] }} · Cantidad {{ $row['plan']['quantity'] }}</p>
    @if($row['plan']['responsible'] ?? '')<p class="mini">Responsable (registro anterior): {{ $row['plan']['responsible'] }}</p>@endif
    @if($proposal->status==='draft' && !$proposal->stale)
    <form method="post" action="{{ route('sgi.adjust',[$proposal->id,$key]) }}" data-sgi-form>@csrf
        <input type="hidden" name="version" value="{{ $proposal->version }}"><input type="hidden" name="page" value="{{ $rows->currentPage() }}">
        <div class="sgi-grid"><label>Inicio programado<input name="scheduled_start" type="date" required value="{{ $row['scheduled_start'] }}"></label>
            <label>Fin programado<input name="scheduled_end" type="date" required value="{{ $row['scheduled_end'] }}"></label>
            <label>Motivo del ajuste<input name="reason" required maxlength="1000"></label></div>
        <div class="sgi-actions"><input type="hidden" name="included" value="0"><label><span><input type="checkbox" name="included" value="1" @checked($row['included'])> Incluir al confirmar</span></label><button class="btn" type="submit">Guardar ajuste</button></div>
    </form>
    @else<p>{{ $row['included'] ? 'Incluida' : 'Excluida' }} · {{ $row['scheduled_start'] }} → {{ $row['scheduled_end'] }}</p>@endif
</article>
@empty<p>No hay ocurrencias nuevas. Revise planes vigentes y actividades ya confirmadas.</p>@endforelse
<nav class="sgi-actions" aria-label="Páginas de propuesta">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif<span>Página {{ $rows->currentPage() }}</span>@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</nav>
</section>
@if($proposal->status==='draft' && !$proposal->stale && count($proposal->rows))
<section class="card"><h2>Confirmar propuesta completa</h2><p>Se crearán todas las ocurrencias incluidas, también las de otras páginas. Los cambios sin guardar en formularios no se confirman.</p>
    <form method="post" action="{{ route('sgi.confirm',$proposal->id) }}" data-sgi-form>@csrf<input type="hidden" name="version" value="{{ $proposal->version }}">
        <label>Motivo de confirmación<input name="reason" required maxlength="1000"></label><div class="sgi-actions"><button class="btn" type="submit">Confirmar actividades</button><a href="{{ route('sgi.index',['year'=>$proposal->year]) }}">Volver sin confirmar</a></div>
    </form>
</section>
@else<a href="{{ route('sgi.index',['year'=>$proposal->year]) }}">Volver al cronograma</a>@endif
@endsection
