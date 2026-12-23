@extends('sgi.layout')
@section('title', 'Resumen de intervenciones')
@section('main-class', 'reportes-stack')
@push('styles')
@include('panel.partials.reportes-styles')
<style>
body.sgi .reportes-stack > [role=status]{display:contents}
body.sgi a.reportes-compliance{display:block}
body.sgi .sgi-dashboard-filters{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0}
body.sgi .sgi-dashboard-table small{display:block;margin-top:5px}
</style>
@endpush
@section('content')
@include('sgi.partials.semester-dashboard')
@endsection
