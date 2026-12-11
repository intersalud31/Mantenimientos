<?php

// Read-only verification of the integrated recovery target. No HTTP access bypass.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection();
if (getenv('DB_HOST') !== 'db' || $db->getDatabaseName() !== 'mantenimientos_ti_sgi'
    || getenv('APP_ENV') !== 'local') throw new RuntimeException('Integrated local target required.');
$user=App\Models\User::where('correo','aprendiz.sistemas@intersaludocupacional.com')->firstOrFail();
if ((int)$user->id !== 2 || (int)$user->estado !== 1) throw new RuntimeException('Wrong identity.');
Illuminate\Support\Facades\Auth::setUser($user);
if (!Illuminate\Support\Facades\Gate::allows('access-panel')) throw new RuntimeException('TI access missing.');
foreach (App\Security\Sgi\SgiAccess::PERMISSIONS as $permission) {
    if (!Illuminate\Support\Facades\Gate::allows($permission)) throw new RuntimeException('Missing SGI permission: '.$permission);
}
foreach (['sgi_elements','sgi_plans','sgi_proposals','sgi_activities','sgi_quantity_events'] as $table) {
    if ($db->table($table)->count() !== 0) throw new RuntimeException('Unexpected SGI operational data.');
}
if ($db->table('usuarios_sistema')->where('correo','like','%@example.test')->exists()) throw new RuntimeException('Demo identity present.');
$other=App\Models\User::findOrFail(1);
if (app(App\Security\Sgi\SgiAccess::class)->allows($other,'sgi.read')) throw new RuntimeException('Implicit SGI access detected.');
// Exercise protected GET rendering with an authenticated identity in a transient session.
// No password reset, persistent login, public endpoint or middleware bypass is introduced.
config(['session.driver'=>'array']);
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
$routes=[];
foreach (['/panel/reportes','/panel/usuarios','/panel/proximos','/panel/programados','/panel/hechos','/sgi'] as $path) {
    $request=Illuminate\Http\Request::create($path,'GET');
    $response=$kernel->handle($request);
    $routes[$path]=$response->getStatusCode();
    if ($response->getStatusCode() !== 200) throw new RuntimeException('Route failed: '.$path.' status '.$response->getStatusCode());
    $kernel->terminate($request,$response);
}
echo json_encode(['database'=>$db->getDatabaseName(),'identity_id'=>2,'ti_access'=>true,'sgi_permissions'=>App\Security\Sgi\SgiAccess::PERMISSIONS,
    'sgi_operational_data'=>'empty','demo_accounts'=>0,'session_cookie'=>config('session.cookie'),'authenticated_get_routes'=>$routes],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
