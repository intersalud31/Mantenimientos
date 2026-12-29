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
body.sgi .sgi-section-heading{margin:22px 0 10px;font-size:1rem;color:#17243b}
body.sgi .sgi-priority-table{table-layout:fixed}
body.sgi .sgi-priority-table td{overflow-wrap:anywhere}
body.sgi .sgi-priority-table td:nth-child(3){white-space:nowrap}
body.sgi .sgi-metric-grid{display:grid;gap:10px}
body.sgi .reportes-metrics.sgi-metric-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:0}
body.sgi .sgi-metric-grid--work{grid-template-columns:repeat(3,minmax(0,1fr));margin-top:14px}
body.sgi .sgi-metric-grid--two{grid-template-columns:repeat(2,minmax(0,1fr))}
body.sgi .sgi-metric{display:flex;flex-direction:column;gap:8px;min-width:0;padding:15px 16px;border:1px solid #dce6f2;border-radius:12px;background:#fff;color:#17243b}
body.sgi .sgi-metric span{font-size:.86rem;font-weight:600;color:#52647e;line-height:1.3}
body.sgi .sgi-metric strong{font-size:1.55rem;line-height:1.1;color:#17243b}
body.sgi .sgi-metric small{color:#64748b;font-size:.8rem}
body.sgi .sgi-metric--primary strong{color:#1d4ed8}
body.sgi .sgi-metric--success strong{color:#047857}
body.sgi .sgi-metric--warning strong{color:#b45309}
@media(max-width:900px){body.sgi .sgi-metric-grid--work,body.sgi .reportes-metrics.sgi-metric-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){body.sgi .reportes-metrics.sgi-metric-grid,body.sgi .sgi-metric-grid--work{grid-template-columns:1fr}body.sgi .sgi-metric{padding:12px}body.sgi .sgi-metric strong{font-size:1.35rem}}
</style>
@endpush
@section('content')
@include('sgi.partials.semester-dashboard')
@endsection
