<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\DashboardService;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard, \App\Services\Sgi\SemesterDashboardService $semesterDashboard, Guard $guard)
    {
        $input = $request->validate([
            'anio'=>['nullable','integer','between:1900,2199'], 'semestre'=>['nullable','integer','in:0,1,2'],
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
            $report = $semesterDashboard->summary($guard, (int) ($input['anio'] ?? $today->year), (int) ($input['semestre'] ?? ($today->month <= 6 ? 1 : 2)));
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
