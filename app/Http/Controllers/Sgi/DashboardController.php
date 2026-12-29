<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\DashboardService;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class DashboardController extends Controller
{
    public function detail(Request $request, \App\Services\Sgi\SemesterDashboardService $dashboard, Guard $guard)
    {
        $input = $request->validate([
            'anio'=>['required','integer','between:1900,2199'], 'mes'=>['nullable','integer','between:0,12'],
            'semestre'=>['nullable','integer','in:0,1,2'], 'page'=>['nullable','integer','min:1','max:100000'],
            'tipo'=>['required','in:activos,no_exigibles,activos_sin_intervencion,required,scheduled,on_time,performed,late,executed,programmed,pending,cancelled'],
            'q'=>['nullable','string','max:200'], 'ubicacion'=>['nullable','regex:/^(sin_asignar|[1-9][0-9]*)$/'],
        ]);
        try {
            $month = array_key_exists('mes', $input) ? (int) $input['mes'] : null;
            $report = $dashboard->summary($guard, (int) $input['anio'], (int) ($input['semestre'] ?? 0), $month);
        } catch (\InvalidArgumentException|\OverflowException $error) {
            throw \Illuminate\Validation\ValidationException::withMessages(['anio'=>'No se puede calcular ese periodo dentro de los límites de generación SGI.']);
        }
        $labels = ['activos'=>'Unidades físicas activas', 'no_exigibles'=>'Activos no exigibles', 'activos_sin_intervencion'=>'Activos sin intervención prevista', 'required'=>'Intervenciones a realizar',
            'scheduled'=>'Intervenciones programadas', 'on_time'=>'Cumplidas a tiempo', 'performed'=>'Ejecuciones realizadas',
            'late'=>'Ejecuciones con retraso', 'executed'=>'Ejecutadas de las previstas', 'programmed'=>'Programadas pendientes',
            'pending'=>'Pendientes de programar', 'cancelled'=>'Intervenciones canceladas'];
        $type = $input['tipo'];
        if ($type === 'activos') {
            $inventory=app(\App\Services\Sgi\AssetInventorySummary::class)->summarize($guard,$report['elements'],$input['q'] ?? '',$input['ubicacion'] ?? '');
            $page=(int)($input['page'] ?? 1);
            $rows=new LengthAwarePaginator(array_slice($inventory['groups'],($page-1)*20,20),count($inventory['groups']),20,$page,
                ['path'=>route('sgi.dashboard.detail'),'query'=>$request->query()]);
            return view('sgi.dashboard-assets',['report'=>$report,'inventory'=>$inventory,'rows'=>$rows,'totalQuantity'=>$inventory['filtered'],'search'=>$input['q'] ?? '',
                'location'=>$input['ubicacion'] ?? '']);
        }
        if (in_array($type, ['activos','no_exigibles','activos_sin_intervencion'], true)) {
            $elements = match ($type) { 'activos' => $report['elements'], 'activos_sin_intervencion' => $report['notRequiredAssets'], default => $report['notRequired'] };
            $items = array_map(static fn ($element) => ['snapshot'=>['element'=>(array) $element, 'plan'=>[]],
                'end'=>null, 'scheduled_on'=>null, 'executed_on'=>null, 'quantity'=>$type === 'activos' ? (int) $element->quantity : 1], $elements);
        } else {
            $items = $report['indicatorDetails'][$type];
        }
        usort($items, \App\Services\Sgi\SemesterDashboardService::compareDetails(...));
        $totalQuantity = array_sum(array_column($items, 'quantity'));
        $page = (int) ($input['page'] ?? 1);
        $rows = new LengthAwarePaginator(array_slice($items, ($page-1)*20, 20), count($items), 20, $page,
            ['path'=>route('sgi.dashboard.detail'), 'query'=>$request->query()]);
        return view('sgi.dashboard-detail', ['report'=>$report, 'rows'=>$rows, 'type'=>$type,
            'title'=>$labels[$type], 'totalQuantity'=>$totalQuantity]);
    }

    public function __invoke(Request $request, DashboardService $dashboard, \App\Services\Sgi\SemesterDashboardService $semesterDashboard, Guard $guard)
    {
        $input = $request->validate([
            'anio'=>['nullable','integer','between:1900,2199'], 'semestre'=>['nullable','integer','in:0,1,2'], 'mes'=>['nullable','integer','between:0,12'],
            'detalle'=>['nullable','in:activos,no_exigibles,todos,ejecutados,programados,pendientes'],
            'detalle_page'=>['nullable','integer','min:1','max:100000'],
            'estado'=>['nullable','in:todos,sin_programar,programados,ejecutados'],
            'q'=>['nullable','string','max:200'], 'page'=>['nullable','integer','min:1','max:100000'],
        ]);
        $status = $input['estado'] ?? 'todos';
        $search = $input['q'] ?? '';
        $data = $dashboard->overview($guard, now('America/Bogota')->format('Y-m-d'), $status, $search);
        $today = now('America/Bogota');
        try {
            $month = isset($input['mes']) ? (int) $input['mes'] : (isset($input['semestre']) ? null : $today->month);
            $report = $semesterDashboard->summary($guard, (int) ($input['anio'] ?? $today->year), (int) ($input['semestre'] ?? 0), $month);
        } catch (\InvalidArgumentException|\OverflowException $error) {
            throw \Illuminate\Validation\ValidationException::withMessages(['anio'=>'No se puede calcular ese periodo dentro de los límites de generación SGI. Selecciona un periodo más cercano.']);
        }
        $detail = $input['detalle'] ?? 'todos';
        $detailRows = match ($detail) {
            'activos' => $report['elements'], 'no_exigibles' => $report['notRequired'],
            'ejecutados' => array_values(array_filter($report['rows'], fn ($row) => $row['executed'] > 0)),
            'programados' => array_values(array_filter($report['rows'], fn ($row) => $row['programmed'] > 0)),
            'pendientes' => array_values(array_filter($report['rows'], fn ($row) => $row['pending'] > 0)),
            default => $report['rows'],
        };
        $detailPage = new LengthAwarePaginator(array_slice($detailRows, ($request->integer('detalle_page', 1)-1)*20, 20), count($detailRows), 20,
            $request->integer('detalle_page', 1), ['path'=>route('sgi.dashboard'), 'pageName'=>'detalle_page', 'query'=>$request->query()]);
        $page = (int) ($input['page'] ?? 1);
        $data['rows'] = new LengthAwarePaginator(array_slice($data['rows'], ($page-1)*20, 20), count($data['rows']), 20, $page,
            ['path'=>route('sgi.dashboard'), 'query'=>$request->query()]);
        return view('sgi.dashboard', $data + ['status'=>$status, 'search'=>$search, 'report'=>$report, 'detail'=>$detail, 'detailRows'=>$detailPage]);
    }
}
