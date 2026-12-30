<?php

// Synthetic fixture: never run against an application database.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
if (getenv('DB_HOST') !== 'test-db' || $db->getDatabaseName() !== 'mantenimientos_normalizacion_pruebas'
    || $db->selectOne('SELECT DATABASE() AS name')->name !== 'mantenimientos_normalizacion_pruebas'
    || Illuminate\Support\Facades\Schema::hasTable('sgi_elements')) {
    throw new RuntimeException('Se requiere una base temporal de pruebas sin tablas SGI.');
}
foreach (glob(database_path('migrations/sgi/*.php')) as $file) (require $file)->up();
$id=$db->table('usuarios_sistema')->insertGetId(['nombre'=>'Navegación sintética','correo'=>'navigation@example.test',
    'password_hash'=>Illuminate\Support\Facades\Hash::make('synthetic-navigation-only'),'rol'=>'superadmin','estado'=>1]);
$guard=$app->make(Illuminate\Contracts\Auth\Guard::class);
$guard->setUser(App\Models\User::query()->findOrFail($id));
$app->make(App\Services\Sgi\PlanningService::class)->saveElement($guard,[
    'version'=>0,'name'=>'Equipo Bomsai sintético','mode'=>'individual','quantity'=>1,'active'=>1,
    'area_process'=>'Bomsai','location'=>'Sede de prueba','reason'=>'Fixture temporal',
]);
for ($i=0; $i<3; $i++) {
    $app->make(App\Services\Sgi\PlanningService::class)->saveElement($guard,[
        'version'=>0,'name'=>'Silla prueba masiva','mode'=>'individual','quantity'=>1,'active'=>1,
        'area_process'=>'Oficina sintética','location'=>'Sede de prueba','reason'=>'Fixture temporal',
    ]);
}
echo "Fixture sintética creada.\n";
