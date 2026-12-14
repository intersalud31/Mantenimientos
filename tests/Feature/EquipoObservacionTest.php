<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Legacy\EquipoObservacionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EquipoObservacionTest extends TestCase
{
    private int $equipment;
    private int $actor;
    private bool $created = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.mysql.host') !== 'test-db'
            || DB::selectOne('SELECT DATABASE() AS d')->d !== 'mantenimientos_normalizacion_pruebas') {
            throw new \RuntimeException('Only isolated Docker test database allowed.');
        }
        self::assertFalse(Schema::hasTable('ti_equipo_observaciones'));
        (require database_path('migrations/2026_12_14_000010_create_ti_equipo_observaciones.php'))->up();
        $this->created = true;
        DB::beginTransaction();
        $this->actor = DB::table('usuarios_sistema')->insertGetId([
            'nombre'=>'Autor sintético','correo'=>'notes-admin@example.test','password_hash'=>bcrypt('test-only'), 'rol'=>'admin','estado'=>1,
        ]);
        $this->equipment = DB::table('usuarios')->insertGetId([
            'nombre'=>'Responsable sintético','codigo_activo'=>998001,'serial_equipo'=>'NOTES-TEST-998001','estado_usuario'=>1,'tipo_equipo'=>'nuevo',
        ]);
        $this->actingAs(User::findOrFail($this->actor));
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        if ($this->created) Schema::drop('ti_equipo_observaciones');
        parent::tearDown();
    }

    private function url(): string
    {
        return route('panel.equipo.observaciones', $this->equipment);
    }

    private function input(): array
    {
        return ['comentario'=>'El equipo presenta una falla intermitente.','categoria'=>'falla','request_id'=>(string) Str::uuid()];
    }

    public function test_append_records_server_author_date_and_preserves_equipment_and_maintenance(): void
    {
        $this->travelTo(now()->startOfSecond());
        $before = (array) DB::table('usuarios')->where('id', $this->equipment)->first();
        $count = DB::table('mantenimientos')->count();
        $data = $this->input() + ['autor_id'=>999999,'autor_nombre'=>'Falso','created_at'=>'2000-01-01'];
        $this->postJson($this->url(), $data)->assertOk()->assertJsonPath('message', 'Observación registrada. Se conservó el historial del equipo.');
        $note = DB::table('ti_equipo_observaciones')->first();
        self::assertSame($this->actor, (int) $note->autor_id);
        self::assertSame('Autor sintético', $note->autor_nombre);
        self::assertSame(now()->format('Y-m-d H:i:s'), substr($note->created_at, 0, 19));
        self::assertSame($before, (array) DB::table('usuarios')->where('id', $this->equipment)->first());
        self::assertSame($count, DB::table('mantenimientos')->count());
        $this->get($this->url())->assertOk()->assertSee('Historial de observaciones')->assertSee('Autor sintético');
        $this->travelBack();
    }

    public function test_retries_do_not_duplicate_and_reused_request_cannot_change_content(): void
    {
        $data = $this->input();
        $this->postJson($this->url(), $data)->assertOk();
        $this->postJson($this->url(), $data)->assertOk();
        $data['comentario'] = 'Otro texto';
        $this->postJson($this->url(), $data)->assertUnprocessable();
        self::assertSame(1, DB::table('ti_equipo_observaciones')->count());
    }

    public function test_invalid_text_category_and_request_are_rejected(): void
    {
        foreach ([['comentario'=>'   '], ['comentario'=>str_repeat('x', 3001)], ['comentario'=>['invalid']], ['categoria'=>'desactivar'], ['request_id'=>'invalid']] as $invalid) {
            $this->postJson($this->url(), array_replace($this->input(), $invalid))->assertUnprocessable();
        }
        self::assertSame(0, DB::table('ti_equipo_observaciones')->count());
    }

    public function test_maximum_length_is_accepted_and_notes_are_retained_for_inactive_equipment(): void
    {
        DB::table('usuarios')->where('id', $this->equipment)->update(['estado_usuario'=>0]);
        $this->postJson($this->url(), array_replace($this->input(), ['comentario'=>str_repeat('x', 3000)]))->assertOk();
        $this->get($this->url())->assertOk()->assertSee('Inactivo');
        self::assertSame(3000, mb_strlen(DB::table('ti_equipo_observaciones')->value('comentario')));
    }

    public function test_other_equipment_cannot_reuse_request_and_does_not_see_foreign_notes(): void
    {
        $data = $this->input();
        $this->postJson($this->url(), $data)->assertOk();
        $other = DB::table('usuarios')->insertGetId(['nombre'=>'Otro equipo','codigo_activo'=>998002,'serial_equipo'=>'NOTES-TEST-998002','estado_usuario'=>1,'tipo_equipo'=>'nuevo']);
        $url = route('panel.equipo.observaciones', $other);
        $this->get($url)->assertOk()->assertDontSee($data['comentario']);
        $this->postJson($url, $data)->assertUnprocessable();
        self::assertSame(1, DB::table('ti_equipo_observaciones')->count());
    }

    public function test_default_category_and_html_are_safe_and_actor_name_is_historical(): void
    {
        $data = $this->input(); unset($data['categoria']);
        $data['comentario'] = '<script>alert("x")</script>';
        $this->postJson($this->url(), $data)->assertOk();
        DB::table('usuarios_sistema')->where('id', $this->actor)->update(['nombre'=>'Nombre modificado']);
        DB::table('usuarios')->where('id', $this->equipment)->update(['nombre'=>'Nuevo responsable']);
        $this->get($this->url())->assertOk()->assertSee('Observación general')->assertSee('Autor sintético')
            ->assertSee($data['comentario'])->assertDontSee($data['comentario'], false);
    }

    public function test_guest_viewer_and_revoked_actor_cannot_append(): void
    {
        Auth::logout();
        $this->get($this->url())->assertRedirect(route('login.form'));
        $this->postJson($this->url(), $this->input())->assertRedirect(route('login.form'));
        $this->actingAs(User::findOrFail($this->actor));
        DB::table('usuarios_sistema')->where('id', $this->actor)->update(['rol'=>'viewer']);
        $this->postJson($this->url(), $this->input())->assertForbidden();
        DB::table('usuarios_sistema')->where('id', $this->actor)->update(['rol'=>'admin','estado'=>0]);
        $this->postJson($this->url(), $this->input())->assertForbidden();
        self::assertSame(0, DB::table('ti_equipo_observaciones')->count());
    }

    public function test_history_is_paginated_scoped_and_has_no_edit_or_delete_endpoint(): void
    {
        $service = app(EquipoObservacionService::class);
        for ($i=0; $i<16; $i++) $service->add(Auth::guard(), $this->equipment, array_replace($this->input(), ['comentario'=>'Nota '.$i]));
        $this->get($this->url())->assertOk()->assertSee('Nota 15')->assertDontSee('>Nota 0<', false);
        $this->get($this->url().'?notas_page=2')->assertOk()->assertSee('Nota 0')->assertDontSee('Nota 15');
        $this->get(route('panel.equipo.observaciones', 2147483647))->assertNotFound();
        $this->putJson($this->url(), $this->input())->assertStatus(405);
        $this->deleteJson($this->url())->assertStatus(405);
    }

    public function test_normal_form_redirect_keeps_list_context(): void
    {
        $this->post($this->url().'?area_id=3&q_usuarios=equipo&page=2', $this->input())
            ->assertRedirect(route('panel.equipo.observaciones', ['id'=>$this->equipment,'page'=>2,'area_id'=>3,'q_usuarios'=>'equipo']));
    }

    public function test_equipment_with_notes_cannot_be_deleted(): void
    {
        $this->postJson($this->url(), $this->input())->assertOk();
        $result = app(\App\Services\Legacy\UsuarioRepository::class)->eliminarUsuarioSeguro($this->equipment);
        self::assertFalse($result['ok']);
        self::assertNotNull(DB::table('usuarios')->where('id', $this->equipment)->first());
    }
}
