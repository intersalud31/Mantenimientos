<?php

// Explicit one-time provisioning of the verified EMPTY Docker development database.
// This is not an application installer, a recovery script, or an automatic seeder.
require dirname(__DIR__).'/vendor/autoload.php';

use App\Models\User;
use App\Security\Sgi\RoleAdministration;
use App\Services\Sgi\PlanningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

if (getenv('DEMO_SETUP_PROJECT') !== 'mantenimientos_local_20261211'
    || getenv('DB_HOST') !== 'db' || getenv('DB_DATABASE') !== 'mantenimientos'
    || getenv('APP_ENV') !== 'local' || getenv('APP_URL') !== 'http://localhost:8082') {
    throw new RuntimeException('Only the explicitly verified local Docker demo is permitted.');
}
$demoPassword=getenv('DEMO_SETUP_PASSWORD');
if (!is_string($demoPassword) || $demoPassword === '') {
    throw new RuntimeException('DEMO_SETUP_PASSWORD must be supplied privately.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'mantenimientos' || DB::select('SHOW TABLES') !== []) {
    throw new RuntimeException('Database must be empty. No overwrite or retry on a partial installation.');
}
$schema=file_get_contents(base_path('docker/test-schema.sql'));
if (preg_match('/\b(USE|INSERT|UPDATE|DELETE|DROP|TRUNCATE|DEFINER)\b/i',$schema)) {
    // ON UPDATE is a column clause in the schema, not an UPDATE statement.
    if (preg_match('/^\s*(USE|INSERT|UPDATE|DELETE|DROP|TRUNCATE)\b/im',$schema)
        || stripos($schema,'DEFINER') !== false) throw new RuntimeException('Unexpected schema operations.');
}
// The legacy schema is a reviewed structural fixture: root migrations assume it exists.
DB::unprepared($schema);
echo "Empty legacy structure installed; no historical dump imported.\n";
$exit=Artisan::call('migrate',['--path'=>'database/migrations/sgi']);
echo Artisan::output();
if ($exit !== 0) throw new RuntimeException('Migration failed. Preserve partial database for diagnosis.');

$result=DB::transaction(function () use ($demoPassword) {
    $accounts=[];
    foreach ([['admin.demo@example.test','Demo TI y SGI','admin'],
        ['planificador.demo@example.test','Demo planificación SGI','viewer'],
        ['lector.demo@example.test','Demo lectura SGI','viewer'],
        ['ti.demo@example.test','Demo solo TI','admin']] as [$email,$name,$role]) {
        $accounts[] = User::create(['nombre'=>$name,'correo'=>$email,'rol'=>$role,'estado'=>1,
            'password_hash'=>bcrypt($demoPassword)]);
    }
    $roles=app(RoleAdministration::class);
    $roles->bootstrap((int)$accounts[0]->id,'mantenimientos','Authorized synthetic development setup');
    Auth::setUser($accounts[0]);
    foreach ([[1,'Demo planning',['sgi.access','sgi.read','sgi.plan']],
        [2,'Demo read',['sgi.access','sgi.read']]] as [$index,$name,$permissions]) {
        $role=$roles->change(Auth::guard(),'role',['name'=>$name,'permissions'=>$permissions],'Synthetic demo role');
        $roles->change(Auth::guard(),'assign',['user_id'=>$accounts[$index]->id,'roles'=>[$role]],'Synthetic demo assignment');
    }

    $area=DB::table('areas')->insertGetId(['nombre'=>'DEMO TI','estado'=>1]);
    app(App\Services\Legacy\MantenimientoRepository::class)->registrarTecnico('Técnico de demostración');
    foreach ([900001,900002,900003] as $code) {
        $created=app(App\Services\Legacy\UsuarioRepository::class)->crearUsuario('Equipo DEMO '.$code,$code,'DEMO-SERIAL-'.$code,$area,
            'normal',now()->subMonthsNoOverflow(6)->format('Y-m-d'));
        if (!$created['ok']) throw new RuntimeException('Synthetic TI creation failed: '.$code);
    }
    $maintenance=(int)DB::table('mantenimientos')->orderBy('id')->value('id');
    $programmed=app(App\Services\Legacy\MantenimientoRepository::class)->programarDesdeProximos(
        $maintenance,now()->addWeekdays(2)->format('Y-m-d'),(int)$accounts[0]->id,'127.0.0.1');
    if (!$programmed['ok']) throw new RuntimeException('Synthetic TI programming failed.');

    $year=(int)now()->year;
    $planning=app(PlanningService::class);
    $definitions=[
        ['Botiquines DEMO','quantity',2,'Inspección de botiquines',"$year-01-01",['mode'=>'calendar','months'=>range(1,12),'slots'=>[[1,15],[16,31]]]],
        ['Aires acondicionados DEMO','quantity',3,'Mantenimiento preventivo',"$year-01-31",['mode'=>'interval','unit'=>'months','every'=>3]],
        ['Camilla DEMO','individual',1,'Inspección semestral',"$year-02-28",['mode'=>'interval','unit'=>'months','every'=>6]],
        ['Extintores DEMO','quantity',4,'Inspección anual',"$year-03-15",['mode'=>'interval','unit'=>'years','every'=>1]],
        ['Sala DEMO','space',1,'Inspección por fechas',"$year-01-01",['mode'=>'dates','dates'=>["$year-06-15","$year-12-15"]]],
        ['Sillas DEMO','quantity',12,'Inspección por meses',"$year-01-01",['mode'=>'calendar','months'=>[3,9],'slots'=>[[1,31]]]],
    ];
    foreach ($definitions as $index=>[$name,$mode,$quantity,$intervention,$anchor,$rule]) {
        $element=$planning->saveElement(Auth::guard(),['version'=>0,'name'=>$name,'code'=>'DEMO-SGI-'.($index+1),
            'mode'=>$mode,'quantity'=>$quantity,'active'=>1,'reason'=>'Synthetic demonstration element']);
        $planning->savePlan(Auth::guard(),['version'=>0,'element_id'=>$element,'intervention'=>$intervention,
            'responsible'=>'Responsable DEMO SGI','quantity'=>$quantity,'anchor'=>$anchor,'until'=>null,'rule'=>$rule,
            'document_policy'=>'optional','active'=>1,'reason'=>'Synthetic demonstration plan']);
    }
    $confirmed=$planning->propose(Auth::guard(),$year);
    $count=$planning->confirm(Auth::guard(),$confirmed,0,'Synthetic proposal reviewed for demonstration');
    $draft=$planning->propose(Auth::guard(),$year+1);
    return ['year'=>$year,'accounts'=>count($accounts),'sgi_elements'=>count($definitions),'sgi_plans'=>count($definitions),
        'confirmed_activities'=>$count,'confirmed_proposal'=>$confirmed,'review_proposal'=>$draft];
});
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
