<?php

require dirname(__DIR__, 3).'/vendor/autoload.php';
if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test') exit(90);
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.mysql.database'=>'sgi_persistence_test']);
Illuminate\Support\Facades\DB::purge('mysql');
$db=Illuminate\Support\Facades\DB::connection();
if ($db->getDatabaseName() !== 'sgi_persistence_test') exit(91);
Illuminate\Support\Facades\Auth::setUser(App\Models\User::findOrFail(1));
echo $db->selectOne('SELECT CONNECTION_ID() AS id')->id."\n"; flush();
try {
    app(App\Services\Sgi\PlanningService::class)->confirm(Illuminate\Support\Facades\Auth::guard(),$argv[1],0,'Concurrent confirmation');
    echo "confirmed\n";
} catch (DomainException $exception) { echo "rejected\n"; }
