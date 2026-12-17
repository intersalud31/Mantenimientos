<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Legacy\UsuarioRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class EquipoAdministracionTest extends TestCase
{
    private int $actor;
    private int $equipment;
    private bool $created=false;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.host')!=='test-db' || DB::selectOne('SELECT DATABASE() d')->d!=='mantenimientos_normalizacion_pruebas') throw new \RuntimeException('Isolated test database required');
        if (!Schema::hasTable('ti_equipo_observaciones')) {
            (require database_path('migrations/2026_12_14_000010_create_ti_equipo_observaciones.php'))->up();
            $this->created=true;
        }
        DB::beginTransaction();
        $this->actor=DB::table('usuarios_sistema')->insertGetId(['nombre'=>'Equipo admin test','correo'=>'equipment-admin@example.test','rol'=>'admin','estado'=>1,'password_hash'=>bcrypt('test')]);
        $this->equipment=DB::table('usuarios')->insertGetId(['nombre'=>'Equipo de prueba','codigo_activo'=>997701,'serial_equipo'=>'ADMIN-997701','tipo_equipo'=>'normal','estado_usuario'=>1]);
        $this->actingAs(User::findOrFail($this->actor));
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel()) DB::rollBack();
        if ($this->created) Schema::drop('ti_equipo_observaciones');
        parent::tearDown();
    }

    private function payload(): array
    {
        return ['usuario_id'=>$this->equipment,'nuevo_estado'=>0,'estado_esperado'=>1,'confirmar_estado'=>1];
    }

    public function test_solo_superadmin_puede_cambiar_estado_y_la_pantalla_independiente_no_existe(): void
    {
        foreach (['admin','administrador'] as $role) {
            DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>$role]);
            $this->actingAs(User::findOrFail($this->actor));
            $this->get(route('panel.usuarios',['q_usuarios'=>'ADMIN-997701']))->assertOk()->assertDontSee('Desactivar equipo');
            $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
        }
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail($this->actor));
        $this->get(route('panel.usuarios',['q_usuarios'=>'ADMIN-997701']))->assertOk()->assertSee('Desactivar equipo');
        $this->get('/panel/configuracion/equipos')->assertRedirect(route('panel.usuarios',['estado_usuario'=>'all']));
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'usuario']);
        $this->actingAs(User::findOrFail($this->actor));
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'superadmin','estado'=>0]);
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
    }

    public function test_revocacion_se_revalida_en_base_y_sin_confirmacion_no_cambia(): void
    {
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail($this->actor));
        $payload=$this->payload();unset($payload['confirmar_estado']);
        $this->post(route('panel.usuarios.estado'),$payload)->assertSessionHasErrors('confirmar_estado');
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'usuario']);
        // Auth still contains the former administrator; the service must re-read identity.
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
    }

    public function test_activacion_auditada_sin_modificar_mantenimiento_y_reintento_idempotente(): void
    {
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail($this->actor));
        $before=(array)DB::table('usuarios')->where('id',$this->equipment)->first();
        $maintenance=DB::table('mantenimientos')->orderBy('id')->get()->toJson();
        $assignments=Schema::hasTable('ti_equipo_asignaciones') ? DB::table('ti_equipo_asignaciones')->orderBy('id')->get()->toJson() : null;
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertRedirect(route('panel.usuarios'));
        $this->get(route('panel.usuarios',['q_usuarios'=>'ADMIN-997701','estado_usuario'=>'0']))->assertOk()->assertSee('Activar equipo');
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertRedirect();
        $after=(array)DB::table('usuarios')->where('id',$this->equipment)->first();
        self::assertSame(0,(int)$after['estado_usuario']);
        unset($before['estado_usuario'],$before['updated_at'],$after['estado_usuario'],$after['updated_at']);
        self::assertSame($before,$after);
        self::assertSame($maintenance,DB::table('mantenimientos')->orderBy('id')->get()->toJson());
        if ($assignments!==null) self::assertSame($assignments,DB::table('ti_equipo_asignaciones')->orderBy('id')->get()->toJson());
        self::assertSame(1,DB::table('ti_equipo_observaciones')->where('equipo_id',$this->equipment)->count());
        $this->post(route('panel.usuarios.estado'),['usuario_id'=>$this->equipment,'nuevo_estado'=>1,'estado_esperado'=>0,'confirmar_estado'=>1])->assertRedirect();
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
        self::assertSame(2,DB::table('ti_equipo_observaciones')->where('equipo_id',$this->equipment)->count());
    }

    public function test_fallo_de_bitacora_revierte_el_estado(): void
    {
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail($this->actor));
        $fail=true;
        DB::listen(function ($query) use (&$fail): void {
            if ($fail && str_starts_with(strtolower($query->sql),'insert into `ti_equipo_observaciones`')) throw new \RuntimeException('Injected audit failure');
        });
        try { app(UsuarioRepository::class)->cambiarEstadoUsuario($this->equipment,false,1); self::fail('Failure expected'); }
        catch (\RuntimeException $error) { self::assertSame('Injected audit failure',$error->getMessage()); }
        finally { $fail=false; }
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
        self::assertSame(0,DB::table('ti_equipo_observaciones')->where('equipo_id',$this->equipment)->count());
    }

    public function test_inventario_muestra_acciones_y_confirmacion_solo_al_superadmin(): void
    {
        $this->get(route('panel.usuarios',['q_usuarios'=>'ADMIN-997701']))->assertOk()
            ->assertSee('Ver ficha del equipo')->assertSee('Editar equipo')
            ->assertDontSee('Desactivar equipo');
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail($this->actor));
        $this->get(route('panel.usuarios',['q_usuarios'=>'ADMIN-997701']))->assertOk()
            ->assertSee('Desactivar equipo')->assertSee('¿Confirmas desactivar el equipo con código de activo 997701?');
    }
}
