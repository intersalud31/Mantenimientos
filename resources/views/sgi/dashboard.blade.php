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
body.sgi .sgi-overview-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap}
body.sgi .sgi-period-filter .panel-filter-card,body.sgi .sgi-period-filter .panel-filter-shell{padding:0;border:0;background:transparent;box-shadow:none}
body.sgi .sgi-period-filter .sgi-period-grid{display:grid;grid-template-columns:95px 150px auto !important;align-items:end;gap:8px !important}
body.sgi .sgi-period-filter .panel-filter-field{min-width:0;gap:4px;margin:0}
body.sgi .sgi-period-filter .panel-filter-actions{align-self:end;margin:0;padding:0}
body.sgi .sgi-period-filter .panel-filter-field span{font-size:.78rem}
body.sgi .sgi-period-filter .panel-filter-field input,body.sgi .sgi-period-filter .panel-filter-field select,body.sgi .sgi-period-filter .btn{height:40px;min-height:40px !important;box-sizing:border-box;margin:0}
body.sgi .sgi-compliance{display:block;margin-top:18px;padding:16px 18px}
body.sgi .sgi-compliance-line{display:flex;justify-content:space-between;align-items:end;gap:12px;flex-wrap:wrap;margin-bottom:12px}
body.sgi .sgi-compliance-line>span{color:#475569;font-size:.88rem}
body.sgi .sgi-compliance-value{display:block;margin-top:5px;color:#1d4ed8;font-size:1.75rem;line-height:1.1}
body.sgi .sgi-section-heading{margin:22px 0 10px;font-size:1rem;color:#17243b}
body.sgi .sgi-priority-table{table-layout:fixed}
body.sgi .sgi-priority-table td{overflow-wrap:anywhere}
body.sgi .sgi-priority-table td:nth-child(3){white-space:nowrap}
body.sgi .sgi-metric-grid{display:grid;gap:10px}
body.sgi .sgi-metric-grid--work{grid-template-columns:repeat(4,minmax(0,1fr))}
body.sgi .sgi-metric-grid--two{grid-template-columns:repeat(2,minmax(0,1fr))}
body.sgi .sgi-metric{display:flex;flex-direction:column;gap:8px;min-width:0;padding:15px 16px;border:1px solid #dce6f2;border-radius:12px;background:#fff;color:#17243b}
body.sgi .sgi-metric span{font-size:.86rem;font-weight:600;color:#52647e;line-height:1.3}
body.sgi .sgi-metric strong{font-size:1.55rem;line-height:1.1;color:#17243b}
body.sgi .sgi-metric small{color:#64748b;font-size:.8rem}
body.sgi .sgi-metric--primary strong{color:#1d4ed8}
body.sgi .sgi-metric--success strong{color:#047857}
body.sgi .sgi-metric--warning strong{color:#b45309}
@media(max-width:900px){body.sgi .sgi-metric-grid--work{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){body.sgi .sgi-overview-heading{align-items:stretch}body.sgi .sgi-period-filter .sgi-period-grid{grid-template-columns:minmax(74px,1fr) minmax(110px,1.4fr) auto !important}body.sgi .sgi-metric{padding:12px}body.sgi .sgi-metric strong{font-size:1.35rem}}
</style>
@endpush
@section('content')
@include('sgi.partials.semester-dashboard')
@endsection
