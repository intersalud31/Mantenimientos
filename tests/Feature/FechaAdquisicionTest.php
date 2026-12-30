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

    public function test_inventario_busca_la_etiqueta_de_antiguedad_con_fecha_o_declaracion(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-30 10:00:00','America/Bogota'));
        $rows = [
            ['nombre'=>'Edad reciente','codigo_activo'=>997810,'fecha_adquisicion'=>'2025-12-31','antiguedad_declarada'=>null],
            ['nombre'=>'Edad declarada','codigo_activo'=>997811,'fecha_adquisicion'=>null,'antiguedad_declarada'=>'menor_un_ano'],
            ['nombre'=>'Edad aniversario','codigo_activo'=>997812,'fecha_adquisicion'=>'2025-12-30','antiguedad_declarada'=>'menor_un_ano'],
            ['nombre'=>'Edad desconocida','codigo_activo'=>997813,'fecha_adquisicion'=>null,'antiguedad_declarada'=>null],
            ['nombre'=>'Edad inactiva','codigo_activo'=>997814,'fecha_adquisicion'=>'2026-12-01','antiguedad_declarada'=>null,'estado_usuario'=>0],
        ];
        foreach ($rows as $row) DB::table('usuarios')->insert($row+['serial_equipo'=>'SER-'.$row['codigo_activo'],'tipo_equipo'=>'normal','estado_usuario'=>1]);
        $repo=app(UsuarioRepository::class);
        foreach (['menos de un año','MENOS DE UN ANO','menos de un'] as $search) {
            $codes=collect($repo->listarTodos($search,1))->pluck('codigo_activo')->map(fn($code)=>(int)$code)->all();
            self::assertContains(997810,$codes);
            self::assertContains(997811,$codes);
            self::assertNotContains(997812,$codes);
            self::assertNotContains(997813,$codes);
            self::assertNotContains(997814,$codes);
        }
        $codes=collect($repo->listarTodos('un año o más',1))->pluck('codigo_activo')->map(fn($code)=>(int)$code)->all();
        self::assertContains(997812,$codes);
        self::assertNotContains(997810,$codes);
        $actor=new \App\Models\User();
        $actor->setRawAttributes(['id'=>997815,'nombre'=>'Admin test','correo'=>'age-search@example.test','rol'=>'admin','estado'=>1,'password_hash'=>'unused'],true);
        $actor->exists=true;
        $this->actingAs($actor)->get(route('panel.usuarios',['q_usuarios'=>'menos de un año','estado_usuario'=>'1']))
            ->assertOk()->assertSee('Edad Reciente')->assertSee('Edad Declarada')->assertDontSee('Edad Aniversario');
        $this->travelBack();
    }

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
