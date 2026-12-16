<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Legacy\EquipoAsignacionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EquipoAsignacionTest extends TestCase
{
    private int $equipment;
    private int $area;
    private int $actor;
    private bool $createdHistory=false;
    private bool $committed=false;
    private array $equipmentIds=[];
    private array $extraActors=[];

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.host')!=='test-db' || DB::selectOne('SELECT DATABASE() AS d')->d!=='mantenimientos_normalizacion_pruebas') throw new \RuntimeException('Only isolated Docker test database allowed.');
        self::assertFalse(Schema::hasTable('ti_personas'));
        $this->createdHistory=!Schema::hasTable('ti_equipo_asignaciones');
        if ($this->createdHistory) (require database_path('migrations/2026_12_13_000008_create_ti_equipo_asignaciones.php'))->up();
        (require database_path('migrations/2026_12_13_000009_create_ti_personas_custodias.php'))->up();
        DB::beginTransaction();
        $this->area=DB::table('areas')->insertGetId(['nombre'=>'Área de prueba','estado'=>1]);
        $this->actor=DB::table('usuarios_sistema')->insertGetId(['nombre'=>'Administrador sintético','correo'=>'custody-admin@example.test','password_hash'=>bcrypt('test-only'),'rol'=>'admin','estado'=>1]);
        $this->equipment=$this->equipment('Responsable anterior',997001);
        $this->actingAs(User::findOrFail($this->actor));
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel()>0) DB::rollBack();
        foreach (['ti_asignacion_detalles','ti_equipo_custodias','ti_personas'] as $table) Schema::drop($table);
        if ($this->createdHistory) Schema::drop('ti_equipo_asignaciones');
        if ($this->committed) {
            DB::table('usuarios')->whereIn('id',$this->equipmentIds)->delete();
            DB::table('usuarios_sistema')->whereIn('id',array_merge([$this->actor],$this->extraActors))->delete();
            DB::table('areas')->where('id',$this->area)->delete();
        }
        parent::tearDown();
    }

    private function equipment(string $name, int $code): int
    {
        $id=DB::table('usuarios')->insertGetId(['nombre'=>$name,'codigo_activo'=>$code,'serial_equipo'=>'TEST-'.$code,'area_id'=>$this->area,'tipo_equipo'=>'nuevo','estado_usuario'=>1]);
        $this->equipmentIds[]=$id;
        return $id;
    }

    private function input(?int $id=null): array
    {
        $id??=$this->equipment;
        return ['accion'=>'asignar','destinatario'=>'new','nombre'=>'Nueva Persona','correo'=>'nueva@example.test',
            'area_id'=>$this->area,'fecha_inicio'=>now('America/Bogota')->format('Y-m-d'),
            'last_id'=>(int)(DB::table('ti_equipo_asignaciones')->where('equipo_id',$id)->max('id') ?? 0),
            'request_id'=>(string)Str::uuid(),'expected_name'=>DB::table('usuarios')->where('id',$id)->value('nombre'),'expected_area'=>$this->area];
    }

    private function save(array $data, ?int $id=null): void
    {
        $this->post(route('panel.equipo.reasignar',$id ?? $this->equipment),$data)->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_assignment_actions_are_collapsed_and_keep_independent_forms(): void
    {
        $page=$this->get(route('panel.equipo.asignaciones',$this->equipment));
        $page->assertOk()->assertSee('equipment-page')->assertSee('Quién ha tenido este equipo')
            ->assertSee('id="equipment-assignment" >',false)
            ->assertSee('id="equipment-return" >',false)
            ->assertSee('data-assignment-form',false)
            ->assertSee('name="confirmar_devolucion"',false);
    }

    public function test_validation_reopens_only_the_action_that_failed(): void
    {
        foreach (['asignar'=>'equipment-assignment','devolver'=>'equipment-return'] as $action=>$panel) {
            $data=$this->input();
            $data['accion']=$action;
            $data['fecha_inicio']='invalid-date';
            $this->from(route('panel.equipo.asignaciones',$this->equipment))
                ->post(route('panel.equipo.reasignar',$this->equipment),$data)
                ->assertSessionHasErrors('fecha_inicio');
            $this->get(route('panel.equipo.asignaciones',$this->equipment))
                ->assertOk()->assertSee('id="'.$panel.'"  open ',false)
                ->assertSee('id="'.($action==='asignar' ? 'equipment-return' : 'equipment-assignment').'" >',false);
        }
    }

    public function test_create_person_assign_and_keep_equipment_and_maintenance_identity(): void
    {
        $before=(array)DB::table('usuarios')->where('id',$this->equipment)->first();
        $maintenance=DB::table('mantenimientos')->insertGetId(['usuario_id'=>$this->equipment,'estado'=>'pendiente','fecha_programada'=>'2026-12-15']);
        $data=$this->input(); $this->save($data);
        $after=(array)DB::table('usuarios')->where('id',$this->equipment)->first();
        foreach (['id','codigo_activo','serial_equipo','tipo_equipo','ultima_fecha_mantenimiento','proxima_fecha_mantenimiento'] as $key) self::assertSame($before[$key],$after[$key]);
        self::assertSame($this->equipment,(int)DB::table('mantenimientos')->where('id',$maintenance)->value('usuario_id'));
        self::assertSame(1,DB::table('ti_personas')->count());
        $this->save($data); // Same request is idempotent, despite stale expected fields.
        self::assertSame(1,DB::table('ti_equipo_asignaciones')->count());
        $this->get(route('panel.equipo.asignaciones',$this->equipment))->assertOk()->assertSee('nueva@example.test')->assertSee('Registrar nueva persona')->assertSee('Busca por nombre o correo corporativo')->assertSee('data-recipient-mode', false);
    }

    public function test_existing_person_can_receive_multiple_computers(): void
    {
        $this->save($this->input());
        $person=DB::table('ti_personas')->value('id');
        $second=$this->equipment('Otra persona anterior',997002);
        $v=$this->input($second); $v['destinatario']='person:'.$person; unset($v['correo'],$v['nombre']);
        $this->save($v,$second);
        self::assertSame(2,DB::table('ti_equipo_custodias')->where('persona_id',$person)->count());
        $this->get(route('panel.equipo.asignaciones',$second))->assertOk()->assertSee('997001')->assertSee('997002');
    }

    public function test_return_and_reassign_preserve_periods_without_creating_fake_person(): void
    {
        $this->save($this->input());
        $v=$this->input(); $v['accion']='devolver'; $v['confirmar_devolucion']=1;
        $this->save($v);
        self::assertNull(DB::table('ti_equipo_custodias')->value('persona_id'));
        self::assertSame(1,DB::table('ti_personas')->count());
        $page=$this->get(route('panel.equipo.asignaciones',$this->equipment));
        $page->assertOk()->assertSee('Asignar equipo disponible')->assertSee('Fecha de inicio no registrada');
        $v=$this->input(); $v['destinatario']='person:'.DB::table('ti_personas')->value('id'); $this->save($v);
        self::assertSame(3,DB::table('ti_equipo_asignaciones')->count());
        self::assertSame(4,count(app(EquipoAsignacionService::class)->history(Auth::guard(),$this->equipment)['periods']));
    }

    public function test_legacy_person_needs_email_and_is_not_automatically_linked(): void
    {
        $legacy=$this->equipment('Persona anterior sin correo',997003);
        $v=$this->input(); $v['destinatario']='legacy:'.$legacy; $v['expected_recipient']='Persona anterior sin correo'; unset($v['correo']);
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors('correo');
        $v['correo']='anterior@example.test'; $this->save($v);
        self::assertSame('Persona anterior sin correo',DB::table('ti_personas')->value('nombre'));
        self::assertFalse(DB::table('ti_equipo_custodias')->where('equipo_id',$legacy)->exists());
    }

    public function test_email_and_normalized_name_cannot_be_duplicated(): void
    {
        $this->save($this->input());
        $second=$this->equipment('Otro responsable',997004);
        $v=$this->input($second); $v['nombre']='Otra persona'; $v['correo']='NUEVA@example.test';
        $this->post(route('panel.equipo.reasignar',$second),$v)->assertSessionHasErrors();
        $v['nombre']='  nueva   persona '; $v['correo']='otro@example.test';
        $this->post(route('panel.equipo.reasignar',$second),$v)->assertSessionHasErrors();
        self::assertSame(1,DB::table('ti_personas')->count());
        self::assertSame(1,DB::table('ti_equipo_asignaciones')->count());
    }

    public function test_stale_assignment_future_date_and_inactive_area_are_rejected(): void
    {
        $stale=$this->input(); $this->save($this->input());
        $this->post(route('panel.equipo.reasignar',$this->equipment),$stale)->assertSessionHasErrors();
        $v=$this->input(); $v['fecha_inicio']=now('America/Bogota')->addDay()->format('Y-m-d');
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors('fecha_inicio');
        $v=$this->input(); DB::table('areas')->where('id',$this->area)->update(['estado'=>0]);
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors();
        self::assertSame(1,DB::table('ti_equipo_asignaciones')->count());
    }

    public function test_failure_after_all_writes_rolls_back_person_event_custody_and_equipment(): void
    {
        $connection=DB::connection(); $original=$connection->getEventDispatcher();
        $connection->setEventDispatcher(clone $original);
        $connection->listen(function ($query) {
            if (str_starts_with($query->sql,'update `usuarios`')) throw new \RuntimeException('Injected failure after equipment update');
        });
        try {
            app(EquipoAsignacionService::class)->reassign(Auth::guard(),$this->equipment,$this->input());
            self::fail('Failure was not injected');
        } catch (\RuntimeException $error) {
            self::assertSame('Injected failure after equipment update',$error->getMessage());
        } finally { $connection->setEventDispatcher($original); }
        foreach (['ti_personas','ti_equipo_asignaciones','ti_asignacion_detalles','ti_equipo_custodias'] as $table) self::assertSame(0,DB::table($table)->count());
        self::assertSame('Responsable anterior',DB::table('usuarios')->where('id',$this->equipment)->value('nombre'));
    }

    public function test_revoked_ti_access_and_inactive_identity_cannot_assign(): void
    {
        $v=$this->input();
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['estado'=>0]);
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertForbidden();
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['estado'=>1,'rol'=>'viewer']);
        $this->actingAs(User::findOrFail($this->actor));
        $this->get(route('panel.equipo.asignaciones',$this->equipment))->assertForbidden();
        self::assertSame(0,DB::table('ti_personas')->count());
    }

    public function test_missing_email_completion_and_changed_legacy_recipient(): void
    {
        $person=DB::table('ti_personas')->insertGetId(['nombre'=>'Persona sin correo','nombre_clave'=>'persona sin correo']);
        $v=$this->input(); $v['destinatario']='person:'.$person; unset($v['correo']);
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors('correo');
        $v['correo']='completado@example.test'; $this->save($v);
        self::assertSame('completado@example.test',DB::table('ti_personas')->where('id',$person)->value('correo'));
        $legacy=$this->equipment('Persona cambiante',997005);
        $v=$this->input(); $v['destinatario']='legacy:'.$legacy; $v['expected_recipient']='Nombre anterior';
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors();
        self::assertSame(1,DB::table('ti_equipo_asignaciones')->count());
    }

    public function test_changed_area_reused_request_and_duplicate_return_are_rejected(): void
    {
        $v=$this->input(); $this->save($v);
        $v['area_id']=0;
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors();
        $v=$this->input(); $v['accion']='devolver'; $v['confirmar_devolucion']=1; $this->save($v);
        $v=$this->input(); $v['accion']='devolver'; $v['confirmar_devolucion']=1;
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors();
        $v=$this->input(); $v['expected_area']=null;
        $this->post(route('panel.equipo.reasignar',$this->equipment),$v)->assertSessionHasErrors();
        self::assertSame(2,DB::table('ti_equipo_asignaciones')->count());
    }

    public function test_independent_connections_cannot_assign_one_computer_twice(): void
    {
        $this->concurrentAssignment(true);
    }

    public function test_independent_connections_cannot_register_the_same_email_twice(): void
    {
        $this->concurrentAssignment(false);
    }

    private function concurrentAssignment(bool $sameEquipment): void
    {
        self::assertTrue($this->createdHistory,'Concurrency fixture requires its own empty history');
        $other=DB::table('usuarios_sistema')->insertGetId(['nombre'=>'Otro administrador sintético','correo'=>'other-custody-admin@example.test','password_hash'=>bcrypt('test-only'),'rol'=>'admin','estado'=>1]);
        $this->extraActors[]=$other;
        $second=$sameEquipment ? $this->equipment : $this->equipment('Otro responsable concurrente',997006);
        $a=$this->input(); $b=$this->input($second); $b['nombre']='Destinatario alterno'; $b['correo']=$sameEquipment ? 'alterno@example.test' : $a['correo'];
        DB::commit(); $this->committed=true;
        $barrier=sys_get_temp_dir().'/ti-assignment-'.Str::uuid();
        $processes=[];
        try {
            foreach ([[$this->actor,$this->equipment,$a],[$other,$second,$b]] as [$actor,$equipment,$input]) {
                $process=proc_open([PHP_BINARY,base_path('tests/Integration/ti-assignment-worker.php'),json_encode([$actor,$equipment,$input,$barrier])],[1=>['pipe','w'],2=>['pipe','w']],$pipes,base_path());
                self::assertIsResource($process); $processes[]=[$process,$pipes];
            }
            $deadline=microtime(true)+10;
            while (!file_exists($barrier.'.'.$this->actor) || !file_exists($barrier.'.'.$other)) {
                if (microtime(true)>$deadline) self::fail('Workers did not reach barrier');
                usleep(10000);
            }
            touch($barrier); $results=[];
            foreach ($processes as [$process,$pipes]) {
                $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]); self::assertSame(0,proc_close($process),$error);
                $results[]=json_decode($output,true,512,JSON_THROW_ON_ERROR);
            }
            self::assertNotSame($results[0]['connection'],$results[1]['connection']);
            $outcomes=array_column($results,'result'); sort($outcomes); self::assertSame(['rejected','saved'],$outcomes);
            foreach (['ti_personas','ti_equipo_asignaciones','ti_asignacion_detalles','ti_equipo_custodias'] as $table) self::assertSame(1,DB::table($table)->count());
        } finally {
            foreach ($processes as [$process,$pipes]) {
                if (is_resource($process)) proc_terminate($process);
                foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
                if (is_resource($process)) proc_close($process);
            }
            foreach ([$barrier,$barrier.'.'.$this->actor,$barrier.'.'.$other] as $file) if (file_exists($file)) unlink($file);
        }
    }
}
