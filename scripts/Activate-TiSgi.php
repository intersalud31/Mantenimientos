<?php

// Explicit integration step after verified recovery; never run at application startup.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (getenv('TI_SGI_ACTIVATION') !== 'verified-ti-sql-20261211'
    || getenv('DB_HOST') !== 'db' || getenv('APP_ENV') !== 'local'
    || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'mantenimientos_ti_sgi') {
    throw new RuntimeException('Explicit verified Docker recovery target required.');
}
$user=App\Models\User::where('correo','aprendiz.sistemas@intersaludocupacional.com')->firstOrFail();
if ((int)$user->id !== 2 || (int)$user->estado !== 1
    || !in_array(strtolower(trim($user->rol)),['admin','administrador','superadmin'],true)) {
    throw new RuntimeException('Expected active TI administrator not found.');
}
if (in_array('--preserve-login-metadata',$argv,true)) {
    $metadata=json_decode(base64_decode(getenv('TI_LOGIN_METADATA_BASE64'),true),true,512,JSON_THROW_ON_ERROR);
    foreach (['ultimo_acceso','updated_at'] as $field) {
        if (!isset($metadata[$field]) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$metadata[$field])) {
            throw new RuntimeException('Invalid login metadata.');
        }
    }
    Illuminate\Support\Facades\DB::table('usuarios_sistema')->where('id',2)->where('correo',$user->correo)
        ->update(array_intersect_key($metadata,array_flip(['ultimo_acceso','updated_at'])));
    echo "Latest login metadata preserved on recovery target only.\n";
    exit(0);
}
$status=Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/sgi']);
echo Illuminate\Support\Facades\Artisan::output();
if ($status !== 0) throw new RuntimeException('SGI migration failed. Preserve state for diagnosis.');
app(App\Security\Sgi\RoleAdministration::class)->bootstrap(2,'mantenimientos_ti_sgi','Explicit owner authorization: integrate original TI with empty SGI');
foreach (['sgi_elements','sgi_plans','sgi_proposals','sgi_activities','sgi_quantity_events'] as $table) {
    if (Illuminate\Support\Facades\DB::table($table)->count() !== 0) throw new RuntimeException('SGI operational data must be empty.');
}
echo "SGI initialized empty; original identity 2 authorized, password and TI role unchanged.\n";
