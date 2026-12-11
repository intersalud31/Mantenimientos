<?php

// Synthetic browser fixture only, never an installer or a production seeder.
require dirname(__DIR__, 2).'/vendor/autoload.php';
if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test' || getenv('DB_HOST') !== 'test-db'
    || getenv('DB_DATABASE') !== 'sgi_persistence_test') throw new RuntimeException('Isolated preview required.');
$app=require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\DB::select('SHOW TABLES') !== []) throw new RuntimeException('Preview database must be empty.');
$dual=getenv('SGI_PREVIEW_TI') === '1';
if ($dual) Illuminate\Support\Facades\DB::unprepared(file_get_contents(base_path('docker/test-schema.sql')));
else Illuminate\Support\Facades\Schema::create('usuarios_sistema', function (Illuminate\Database\Schema\Blueprint $t) {
    $t->unsignedBigInteger('id')->primary(); $t->string('nombre'); $t->string('correo'); $t->string('password_hash');
    $t->string('rol'); $t->integer('estado'); $t->timestamp('ultimo_acceso')->nullable(); $t->timestamps();
});
Illuminate\Support\Facades\DB::table('usuarios_sistema')->insert(['id'=>1,'nombre'=>'Demostración SGI',
    'correo'=>'demo@example.test','password_hash'=>bcrypt('synthetic-preview-only'),'rol'=>$dual?'admin':'viewer','estado'=>1]);
foreach (glob(database_path('migrations/sgi/*.php')) as $file) (require $file)->up();
app(App\Security\Sgi\RoleAdministration::class)->bootstrap(1,'sgi_persistence_test','Synthetic browser fixture');
echo "Synthetic preview ready\n";
