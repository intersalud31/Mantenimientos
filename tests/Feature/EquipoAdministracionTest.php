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

    public function test_admin_y_superadmin_pueden_consultar_y_otro_rol_no(): void
    {
        foreach (['admin','administrador','superadmin'] as $role) {
            DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>$role]);
            $this->actingAs(User::findOrFail($this->actor));
            $this->get(route('panel.configuracion.equipos'))->assertOk()->assertSee('Activación de equipos');
        }
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'usuario']);
        $this->actingAs(User::findOrFail($this->actor));
        $this->get(route('panel.configuracion.equipos'))->assertForbidden();
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'admin','estado'=>0]);
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
    }

    public function test_revocacion_se_revalida_en_base_y_sin_confirmacion_no_cambia(): void
    {
        $payload=$this->payload();unset($payload['confirmar_estado']);
        $this->post(route('panel.usuarios.estado'),$payload)->assertSessionHasErrors('confirmar_estado');
        DB::table('usuarios_sistema')->where('id',$this->actor)->update(['rol'=>'usuario']);
        // Auth still contains the former administrator; the service must re-read identity.
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertForbidden();
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
    }

    public function test_activacion_auditada_sin_modificar_mantenimiento_y_reintento_idempotente(): void
    {
        $before=(array)DB::table('usuarios')->where('id',$this->equipment)->first();
        $maintenance=DB::table('mantenimientos')->orderBy('id')->get()->toJson();
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertRedirect(route('panel.configuracion.equipos'));
        $this->post(route('panel.usuarios.estado'),$this->payload())->assertRedirect();
        $after=(array)DB::table('usuarios')->where('id',$this->equipment)->first();
        self::assertSame(0,(int)$after['estado_usuario']);
        unset($before['estado_usuario'],$before['updated_at'],$after['estado_usuario'],$after['updated_at']);
        self::assertSame($before,$after);
        self::assertSame($maintenance,DB::table('mantenimientos')->orderBy('id')->get()->toJson());
        self::assertSame(1,DB::table('ti_equipo_observaciones')->where('equipo_id',$this->equipment)->count());
        $this->post(route('panel.usuarios.estado'),['usuario_id'=>$this->equipment,'nuevo_estado'=>1,'estado_esperado'=>0,'confirmar_estado'=>1])->assertRedirect();
        self::assertSame(1,(int)DB::table('usuarios')->where('id',$this->equipment)->value('estado_usuario'));
        self::assertSame(2,DB::table('ti_equipo_observaciones')->where('equipo_id',$this->equipment)->count());
    }

    public function test_fallo_de_bitacora_revierte_el_estado(): void
    {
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

    public function test_inventario_solo_muestra_acciones_de_ficha_y_edicion(): void
    {
        $this->get(route('panel.usuarios',['q_usuarios'=>'ADMIN-997701']))->assertOk()
            ->assertSee('Ver ficha del equipo')->assertSee('Editar equipo')
            ->assertDontSee('Desactivar computador')->assertDontSee('Desactivar equipo');
    }
}
