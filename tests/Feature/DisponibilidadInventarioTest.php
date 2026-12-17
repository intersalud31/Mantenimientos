<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Legacy\RegularizarDisponiblesService;
use App\Services\Legacy\UsuarioRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DisponibilidadInventarioTest extends TestCase
{
    private array $created=[];

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.host')!=='test-db' || DB::selectOne('SELECT DATABASE() d')->d!=='mantenimientos_normalizacion_pruebas') {
            throw new \RuntimeException('Only isolated database allowed');
        }
        foreach ([
            'ti_equipo_asignaciones'=>'2026_12_13_000008_create_ti_equipo_asignaciones.php',
            'ti_personas'=>'2026_12_13_000009_create_ti_personas_custodias.php',
            'ti_equipo_observaciones'=>'2026_12_14_000010_create_ti_equipo_observaciones.php',
        ] as $table=>$file) {
            if (!Schema::hasTable($table)) { (require database_path('migrations/'.$file))->up(); $this->created[]=$table; }
        }
        DB::beginTransaction();
        $actor=DB::table('usuarios_sistema')->insertGetId(['nombre'=>'Disponibilidad test','correo'=>'availability@example.test','rol'=>'admin','estado'=>1,'password_hash'=>bcrypt('test')]);
        $this->actingAs(User::findOrFail($actor));
        DB::table('usuarios')->insert([
            ['nombre'=>'DISPONIBLE (FALLA LEGACY)','codigo_activo'=>997501,'serial_equipo'=>'AVAIL-997501','tipo_equipo'=>'normal','estado_usuario'=>1],
            ['nombre'=>'Responsable de prueba','codigo_activo'=>997502,'serial_equipo'=>'AVAIL-997502','tipo_equipo'=>'normal','estado_usuario'=>1],
        ]);
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel()) DB::rollBack();
        foreach (array_reverse($this->created) as $table) {
            if ($table==='ti_personas') { Schema::drop('ti_asignacion_detalles'); Schema::drop('ti_equipo_custodias'); }
            Schema::drop($table);
        }
        parent::tearDown();
    }

    public function test_regularizacion_preserva_antecedentes_y_es_idempotente(): void
    {
        $service=app(RegularizarDisponiblesService::class);
        $before=DB::table('usuarios')->where('codigo_activo',997501)->first();
        $maintenance=DB::table('mantenimientos')->count();
        self::assertSame(1,$service->apply(Auth::guard(),[997501]));
        self::assertSame(0,$service->apply(Auth::guard(),[997501]));
        $after=DB::table('usuarios')->where('id',$before->id)->first();
        self::assertSame($before->updated_at,$after->updated_at);
        self::assertSame($before->proxima_fecha_mantenimiento,$after->proxima_fecha_mantenimiento);
        self::assertSame($maintenance,DB::table('mantenimientos')->count());
        self::assertStringContainsString('DISPONIBLE (FALLA LEGACY)',DB::table('ti_equipo_observaciones')->where('equipo_id',$before->id)->value('comentario'));
        $repo=app(UsuarioRepository::class);
        self::assertCount(1,$repo->listarTodos('AVAIL-',1,'disponible'));
        self::assertCount(1,$repo->listarTodos('AVAIL-',1,'asignado'));
        $this->get(route('panel.usuarios',['q_usuarios'=>'disponibles']))->assertOk()->assertSee('Sin asignar')->assertDontSee('Responsable de prueba');
        $this->get(route('panel.usuarios',['q_usuarios'=>'responsable de prueba']))->assertOk()
            ->assertViewHas('usuarios',fn($rows)=>count($rows)===1 && $rows[0]['nombre']==='Responsable de prueba' && !$rows[0]['disponible'])
            ->assertDontSee('AVAIL-997501');
    }

    public function test_un_responsable_real_aborta_todo_el_lote(): void
    {
        $before=DB::table('usuarios')->where('codigo_activo',997501)->value('nombre');
        try { app(RegularizarDisponiblesService::class)->apply(Auth::guard(),[997501,997502]); self::fail('Expected rejection'); }
        catch (\DomainException) { self::assertSame($before,DB::table('usuarios')->where('codigo_activo',997501)->value('nombre')); }
        self::assertSame(0,DB::table('ti_equipo_custodias')->count());
        self::assertSame(0,DB::table('ti_equipo_observaciones')->count());
    }
}
