<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PanelController;

Route::get('/', function () {
    return auth()->check()
        ? redirect(\App\Support\ModuleLanding::url())
        : redirect()->route('login.form');
});

Route::get('/inicio', function () {
    return auth()->check() ? redirect(\App\Support\ModuleLanding::url()) : redirect()->route('login.form');
});

Route::get('/login', [AuthController::class, 'create'])->name('login.form');
Route::post('/login', [AuthController::class, 'store'])
    ->middleware(['throttle:login', 'throttle:login-ip'])
    ->name('login.store');
Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

Route::middleware(['legacy.auth', 'can:access-panel'])->group(function () {
    Route::get('/panel', [PanelController::class, 'index'])->name('panel');
    Route::get('/panel/reportes', [PanelController::class, 'reportes'])->name('panel.reportes');
    Route::get('/panel/reportes/equipos-nuevos', [PanelController::class, 'reportesEquiposNuevos'])->name('panel.reportes.equipos-nuevos');
    Route::get('/panel/reportes/pendientes', [PanelController::class, 'reportesPendientes'])->name('panel.reportes.pendientes');
    Route::get('/panel/reportes/base-fase', [PanelController::class, 'reportesBaseFase'])->name('panel.reportes.base-fase');
    Route::get('/panel/usuarios', [PanelController::class, 'usuarios'])->name('panel.usuarios');
    Route::get('/panel/equipos/{id}/observaciones', [\App\Http\Controllers\EquipoObservacionController::class, 'index'])->whereNumber('id')->name('panel.equipo.observaciones');
    Route::post('/panel/equipos/{id}/observaciones', [\App\Http\Controllers\EquipoObservacionController::class, 'store'])->whereNumber('id')->name('panel.equipo.observaciones.crear');
    Route::get('/panel/equipos/{id}/asignaciones', [\App\Http\Controllers\EquipoAsignacionController::class, 'index'])->whereNumber('id')->name('panel.equipo.asignaciones');
    Route::post('/panel/equipos/{id}/asignaciones', [\App\Http\Controllers\EquipoAsignacionController::class, 'store'])->whereNumber('id')->name('panel.equipo.reasignar');
    Route::get('/panel/configuracion', [PanelController::class, 'configuracion'])->name('panel.configuracion');
    Route::get('/panel/configuracion/tecnicos', [PanelController::class, 'configuracion'])->name('panel.configuracion.tecnicos');
    Route::get('/panel/configuracion/estados', [PanelController::class, 'configuracion'])->name('panel.configuracion.estados');
    Route::get('/panel/configuracion/equipos', fn () => redirect()->route('panel.usuarios', ['estado_usuario' => 'all']))
        ->name('panel.configuracion.equipos');
    Route::get('/panel/configuracion/buscar', [PanelController::class, 'buscarUsuarioConfiguracion'])->name('panel.configuracion.buscar');
    Route::get('/panel/notificaciones/vencidos', [PanelController::class, 'notificacionesVencidos'])->name('panel.notificaciones.vencidos');
    Route::get('/panel/notificaciones/proximos', [PanelController::class, 'notificacionesProximos'])->name('panel.notificaciones.proximos');
    Route::get('/panel/notificaciones/hoy', [PanelController::class, 'notificacionesHoy'])->name('panel.notificaciones.hoy');
    Route::get('/panel/proximos', [PanelController::class, 'proximos'])->name('panel.proximos');
    Route::get('/panel/programados', [PanelController::class, 'programados'])->name('panel.programados');
    Route::get('/panel/hechos', [PanelController::class, 'hechos'])->name('panel.hechos');
    Route::get('/panel/hechos/{id}/editar', [\App\Http\Controllers\EditarMantenimientoController::class, 'edit'])->whereNumber('id')->name('panel.hechos.editar');
    Route::post('/panel/hechos/{id}/editar', [\App\Http\Controllers\EditarMantenimientoController::class, 'update'])->whereNumber('id')->name('panel.hechos.actualizar');
    Route::get('/panel/evidencia/{mantenimientoId}', [PanelController::class, 'evidenciaPdf'])->whereNumber('mantenimientoId')->name('panel.evidencia.pdf');
    Route::post('/panel/usuarios/crear', [PanelController::class, 'crearUsuario'])->name('panel.usuarios.crear');
    Route::post('/panel/usuarios/actualizar', [PanelController::class, 'actualizarUsuario'])->name('panel.usuarios.actualizar');
    Route::post('/panel/usuarios/estado', [PanelController::class, 'cambiarEstadoUsuario'])->middleware('can:manage-equipment-state')->name('panel.usuarios.estado');
    Route::post('/panel/usuarios/eliminar', [PanelController::class, 'eliminarUsuario'])->name('panel.usuarios.eliminar');
    Route::post('/panel/proximos/programar', [PanelController::class, 'programarProximo'])->name('panel.proximos.programar');
    Route::post('/panel/programados/hecho', [PanelController::class, 'marcarProgramadoComoHecho'])->name('panel.programados.hecho');
    Route::post('/panel/tecnicos/crear', [PanelController::class, 'crearTecnico'])->name('panel.tecnicos.crear');
    Route::post('/panel/configuracion/preview', [PanelController::class, 'previsualizarGestionEstado'])->name('panel.configuracion.preview');
    Route::post('/panel/configuracion/gestionar', [PanelController::class, 'gestionarEstadoMantenimiento'])->name('panel.configuracion.gestionar');
    Route::post('/panel/configuracion/revertir', [PanelController::class, 'gestionarEstadoMantenimiento'])->name('panel.configuracion.revertir');
});

Route::middleware(['auth', 'can:manage-access-accounts'])->group(function () {
    Route::get('/configuracion/cuentas', [\App\Http\Controllers\AccountAdministrationController::class, 'index'])->name('panel.configuracion.cuentas');
    Route::post('/configuracion/cuentas', [\App\Http\Controllers\AccountAdministrationController::class, 'store'])->name('panel.configuracion.cuentas.store');
    Route::post('/configuracion/cuentas/{id}', [\App\Http\Controllers\AccountAdministrationController::class, 'update'])->whereNumber('id')->name('panel.configuracion.cuentas.update');
});

// SGI security administration remains independent from operational planning.
Route::get('/sgi/security', [\App\Http\Controllers\Sgi\SecurityController::class, 'index'])
    ->middleware(['auth', 'can:sgi.security.manage'])->name('sgi.security.index');
Route::post('/sgi/security', [\App\Http\Controllers\Sgi\SecurityController::class, 'change'])
    ->middleware(['auth', 'can:sgi.security.manage'])->name('sgi.security.change');

Route::middleware('auth')->prefix('sgi')->group(function () {
    Route::get('/notificaciones', \App\Http\Controllers\Sgi\NotificationController::class)->middleware('can:sgi.read')->name('sgi.notifications');
    Route::get('/elements/{id}/observations', [\App\Http\Controllers\Sgi\ElementObservationController::class, 'index'])
        ->whereNumber('id')->middleware('can:sgi.read')->name('sgi.elements.observations');
    Route::post('/elements/{id}/observations', [\App\Http\Controllers\Sgi\ElementObservationController::class, 'store'])
        ->whereNumber('id')->middleware(['can:sgi.read', 'can:sgi.execute'])->name('sgi.elements.observations.store');
    Route::get('/dashboard', \App\Http\Controllers\Sgi\DashboardController::class)->middleware('can:sgi.read')->name('sgi.dashboard');
    Route::get('/dashboard/detalle', [\App\Http\Controllers\Sgi\DashboardController::class, 'detail'])->middleware('can:sgi.read')->name('sgi.dashboard.detail');
    Route::get('/proximos', [\App\Http\Controllers\Sgi\PlanningController::class, 'upcoming'])->middleware('can:sgi.read')->name('sgi.upcoming');
    Route::get('/programados', [\App\Http\Controllers\Sgi\PlanningController::class, 'programmed'])->middleware('can:sgi.read')->name('sgi.programmed');
    Route::post('/ejecutar', [\App\Http\Controllers\Sgi\PlanningController::class, 'execute'])->middleware('can:sgi.execute')->name('sgi.execute');
    Route::post('/ejecutados/{id}/revertir', [\App\Http\Controllers\Sgi\PlanningController::class, 'reverse'])->whereNumber('id')->middleware('can:sgi.reverse')->name('sgi.reverse');
    Route::get('/ejecutados', [\App\Http\Controllers\Sgi\PlanningController::class, 'executed'])->middleware('can:sgi.read')->name('sgi.executed');
    Route::get('/ejecutados/{id}/constancia', [\App\Http\Controllers\Sgi\PlanningController::class, 'evidence'])->whereNumber('id')->middleware('can:sgi.read')->name('sgi.evidence');
    Route::post('/programar', [\App\Http\Controllers\Sgi\PlanningController::class, 'program'])->middleware('can:sgi.plan')->name('sgi.program');
    Route::get('/spaces', [\App\Http\Controllers\Sgi\SpaceController::class, 'index'])->middleware('can:sgi.read')->name('sgi.spaces.index');
    Route::get('/spaces/{id}', [\App\Http\Controllers\Sgi\SpaceController::class, 'show'])->whereNumber('id')->middleware('can:sgi.read')->name('sgi.spaces.show');
    Route::post('/spaces', [\App\Http\Controllers\Sgi\SpaceController::class, 'store'])->middleware('can:sgi.plan')->name('sgi.spaces.store');
    Route::get('/space-assets/{id}', [\App\Http\Controllers\Sgi\SpaceController::class, 'element'])->whereNumber('id')->middleware('can:sgi.read')->name('sgi.spaces.element');
    Route::post('/space-assets/{id}/plans/{plan}/retire', [\App\Http\Controllers\Sgi\SpaceController::class, 'retirePlan'])->whereNumber('id')->whereNumber('plan')->middleware(['can:sgi.plan','can:sgi.cancel'])->name('sgi.plans.retire');
    Route::post('/space-assets/{id}/remove', [\App\Http\Controllers\Sgi\SpaceController::class, 'removeAsset'])->whereNumber('id')->middleware('can:sgi.delete-asset')->name('sgi.spaces.remove');
    Route::post('/space-assets/{id}/move', [\App\Http\Controllers\Sgi\SpaceController::class, 'move'])->whereNumber('id')->middleware('can:sgi.plan')->name('sgi.spaces.move');
    Route::post('/space-assets/{id}/quantity', [\App\Http\Controllers\Sgi\SpaceController::class, 'updateQuantity'])->whereNumber('id')->middleware('can:sgi.plan')->name('sgi.spaces.quantity');
    Route::get('/', [\App\Http\Controllers\Sgi\PlanningController::class, 'index'])->middleware('can:sgi.read')->name('sgi.index');
    Route::middleware('can:sgi.plan')->group(function () {
        Route::post('/elements', [\App\Http\Controllers\Sgi\PlanningController::class, 'element'])->name('sgi.elements.save');
        Route::post('/schedule', [\App\Http\Controllers\Sgi\PlanningController::class, 'schedule'])->middleware('can:sgi.plan')->name('sgi.schedule.save');
        Route::post('/plans', [\App\Http\Controllers\Sgi\PlanningController::class, 'plan'])->name('sgi.plans.save');
        Route::post('/plans/assign', [\App\Http\Controllers\Sgi\PlanningController::class, 'assignPlans'])->name('sgi.plans.assign');
        Route::post('/proposals', [\App\Http\Controllers\Sgi\PlanningController::class, 'propose'])->name('sgi.propose');
        Route::get('/proposals/{id}', [\App\Http\Controllers\Sgi\PlanningController::class, 'show'])->whereUuid('id')->name('sgi.proposal');
        Route::post('/proposals/{id}/rows/{key}', [\App\Http\Controllers\Sgi\PlanningController::class, 'adjust'])->whereUuid('id')->where('key','[a-f0-9]{64}')->name('sgi.adjust');
        Route::post('/proposals/{id}/confirm', [\App\Http\Controllers\Sgi\PlanningController::class, 'confirm'])->whereUuid('id')->name('sgi.confirm');
    });
});
