<?php

require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

if (config('database.connections.mysql.host')!=='test-db' || DB::selectOne('SELECT DATABASE() AS d')->d!=='mantenimientos_normalizacion_pruebas') throw new RuntimeException('Isolated test database required');
[$actor,$equipment,$input,$barrier]=json_decode($argv[1],true,512,JSON_THROW_ON_ERROR);
Auth::guard()->setUser(App\Models\User::findOrFail($actor));
file_put_contents($barrier.'.'.$actor,'ready');
$deadline=microtime(true)+10;
while (!file_exists($barrier)) {
    if (microtime(true)>$deadline) throw new RuntimeException('Barrier timeout');
    usleep(10000);
}
try {
    app(App\Services\Legacy\EquipoAsignacionService::class)->reassign(Auth::guard(),$equipment,$input);
    echo json_encode(['result'=>'saved','connection'=>DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
} catch (DomainException|Illuminate\Validation\ValidationException $error) {
    echo json_encode(['result'=>'rejected','connection'=>DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
}
