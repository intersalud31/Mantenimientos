<?php

require __DIR__.'/../../vendor/autoload.php';
if (getenv('SGI_TEST_DATABASE')!=='sgi_persistence_test') throw new RuntimeException('Isolated SGI database required');
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'mysql','database.connections.mysql'=>[
    'driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test',
    'username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','prefix'=>'',
]]);
Illuminate\Support\Facades\DB::purge('mysql');
if (Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() d')->d!=='sgi_persistence_test') throw new RuntimeException('Unexpected database');
Illuminate\Support\Facades\Auth::guard()->setUser(App\Models\User::findOrFail(1));
echo Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() id')->id."\n";flush();
$input=json_decode(base64_decode($argv[1]),true,512,JSON_THROW_ON_ERROR);
echo json_encode(app(App\Services\Sgi\SpaceService::class)->addUnits(Illuminate\Support\Facades\Auth::guard(),$input),JSON_THROW_ON_ERROR);
