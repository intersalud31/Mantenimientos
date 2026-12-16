<?php

namespace Tests\Feature;

use App\Services\Legacy\UsuarioRepository;
use App\Services\Legacy\UsuarioMantenimientoResumenService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FechaAdquisicionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_http_rechaza_compra_futura_y_exige_compra_en_alta_nueva(): void
    {
        $user = new \App\Models\User();
        $user->setRawAttributes(['id'=>997923, 'nombre'=>'Acquisition admin',
            'correo'=>'acquisition@example.test', 'rol'=>'admin', 'estado'=>1,
            'password_hash'=>'hashed-password'], true);
        $user->exists = true;
        $this->actingAs($user);
        $data = ['nombre'=>'Acquisition HTTP', 'codigo_activo'=>997923,
            'serial_equipo'=>'ACQ-997923', 'tipo_equipo'=>'nuevo'];
        $this->post(route('panel.usuarios.crear'), $data)->assertSessionHasErrors('fecha_adquisicion');
        $this->post(route('panel.usuarios.crear'), $data + [
            'fecha_adquisicion'=>now('America/Bogota')->addDay()->format('Y-m-d'),
        ])->assertSessionHasErrors('fecha_adquisicion');
        self::assertFalse(DB::table('usuarios')->where('codigo_activo',997923)->exists());
    }

    public function test_alta_con_compra_no_registra_compra_como_mantenimiento(): void
    {
        $result = app(UsuarioRepository::class)->crearUsuario('Acquisition creation', 997922,
            'ACQ-997922', null, 'nuevo', null, '2025-01-15');
        self::assertTrue($result['ok']);
        $row = DB::table('usuarios')->where('codigo_activo',997922)->first();
        self::assertSame('2025-01-15', $row->fecha_adquisicion);
        self::assertNull($row->fecha_ultimo_mantenimiento_base);
        self::assertNull($row->ultima_fecha_mantenimiento);
        self::assertSame(1, DB::table('mantenimientos')->where('usuario_id',$row->id)->count());
        self::assertSame(0, DB::table('mantenimientos')->where('usuario_id',$row->id)->whereIn('estado',['hecho','realizado'])->count());
    }

    public function test_compra_separada_y_correccion_no_altera_programacion(): void
    {
        $id = DB::table('usuarios')->insertGetId([
            'nombre'=>'Acquisition test', 'codigo_activo'=>997921, 'serial_equipo'=>'ACQ-997921',
            'tipo_equipo'=>'nuevo', 'estado_usuario'=>1, 'fecha_adquisicion'=>'2025-01-15',
            'fecha_ultimo_mantenimiento_base'=>null, 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        $summary = app(UsuarioMantenimientoResumenService::class);
        $summary->sincronizarResumenUsuario($id);
        $before = DB::table('usuarios')->where('id',$id)->first();
        self::assertNull($before->ultima_fecha_mantenimiento);
        self::assertNotNull($before->proxima_fecha_mantenimiento);

        DB::table('mantenimientos')->insert([
            'usuario_id'=>$id, 'estado'=>'programado', 'fecha_programada'=>'2026-02-10',
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        $summary->sincronizarResumenUsuario($id);
        $history = DB::table('mantenimientos')->where('usuario_id',$id)->get()->toJson();
        $before = DB::table('usuarios')->where('id',$id)->first();
        app(UsuarioRepository::class)->actualizarUsuario($id, 'Acquisition test', 997921,
            'ACQ-997921', null, 'nuevo', null, false, false, '2025-02-15', true);
        $after = DB::table('usuarios')->where('id',$id)->first();
        self::assertSame('2025-02-15', $after->fecha_adquisicion);
        self::assertSame($before->proxima_fecha_mantenimiento, $after->proxima_fecha_mantenimiento);
        self::assertSame($history, DB::table('mantenimientos')->where('usuario_id',$id)->get()->toJson());
        $summary->sincronizarResumenUsuario($id);
        self::assertSame('2026-02-10', DB::table('usuarios')->where('id',$id)->value('proxima_fecha_mantenimiento'));
    }
}
