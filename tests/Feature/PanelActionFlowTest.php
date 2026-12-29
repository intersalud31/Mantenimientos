<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Legacy\MantenimientoEventoRepository;
use App\Services\Legacy\MantenimientoRepository;
use App\Services\Legacy\UsuarioRepository;
use App\Services\SemestreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class PanelActionFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    private function postConfirmedStateChange(array $input): \Illuminate\Testing\TestResponse
    {
        $before=DB::table('mantenimientos')->orderBy('id')->get()->toJson();
        $review=$this->postJson(route('panel.configuracion.preview'),$input)->assertOk()->assertJsonPath('ok',true);
        self::assertSame($before,DB::table('mantenimientos')->orderBy('id')->get()->toJson());
        $this->post(route('panel.configuracion.preview'),$input)->assertSessionHasErrors(['preview_hash','confirmar_cambio']);
        self::assertSame($before,DB::table('mantenimientos')->orderBy('id')->get()->toJson());
        $this->post(route('panel.configuracion.preview'),$input+['preview_hash'=>str_repeat('0',64),'confirmar_cambio'=>1])->assertSessionHas('panel_error');
        self::assertSame($before,DB::table('mantenimientos')->orderBy('id')->get()->toJson());
        return $this->post(route('panel.configuracion.preview'),$input+['preview_hash'=>$review->json('preview.hash'),'confirmar_cambio'=>1]);
    }
    public function test_pdf_de_evidencia_se_puede_ver_y_descargar(): void
    {
        $this->actingAs($this->makeLegacyUser(1001, 'Admin PDF', 'pdf@example.com', 'admin'));
        Storage::fake('public');
        Storage::disk('public')->put('constancias/evidencia.pdf', '%PDF-1.4');

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('obtenerEvidenciaPorMantenimientoId')
            ->with(55)
            ->andReturn(['evidencia_pdf' => 'constancias/evidencia.pdf', 'codigo_activo'=>784, 'fecha_ejecucion'=>'2026-12-22']);

        $this->instance(MantenimientoRepository::class, $repo);

        $this->get(route('panel.evidencia.pdf', ['mantenimientoId' => 55]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('cache-control', 'no-store, private');

        $this->get(route('panel.evidencia.pdf', ['mantenimientoId' => 55, 'download' => 1]))
            ->assertDownload('TI_Mantenimiento_Activo-784_2026-12-22_'.substr(hash('sha256','constancias/evidencia.pdf'),0,8).'.pdf');
    }

    public function test_evidencias_rechazan_rutas_inseguras_y_admiten_rutas_historicas(): void
    {
        $this->actingAs($this->makeLegacyUser(10014, 'Admin PDF', 'pdf-rutas@example.com', 'admin'));
        Storage::disk('public')->put('publico/uploads/constancias/historico.pdf', '%PDF-1.4');
        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('obtenerEvidenciaPorMantenimientoId')->with(60)->andReturn(['evidencia_pdf' => 'publico\\uploads\\constancias\\historico.pdf']);
        $repo->shouldReceive('obtenerEvidenciaPorMantenimientoId')->with(61)->andReturn(['evidencia_pdf' => '../secret.pdf']);
        $repo->shouldReceive('obtenerEvidenciaPorMantenimientoId')->with(62)->andReturn(['evidencia_pdf' => 'constancias/no-pdf.txt']);
        $this->instance(MantenimientoRepository::class, $repo);
        $this->get(route('panel.evidencia.pdf', 60))->assertOk();
        foreach ([61, 62] as $id) $this->get(route('panel.evidencia.pdf', $id))->assertRedirect(route('panel.hechos'));
    }

    public function test_evidencias_rechazan_enlaces_fuera_del_almacenamiento(): void
    {
        $root = Storage::disk('public')->path('');
        $outside = storage_path('app/testing-private-evidence.pdf');
        $link = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'external.pdf';
        file_put_contents($outside, '%PDF-test');
        try {
            if (!symlink($outside, $link)) $this->fail('No se pudo crear el enlace de prueba.');
            self::assertNull(\App\Services\Legacy\EvidenceFile::resolve('external.pdf'));
        } finally {
            @unlink($link);
            @unlink($outside);
        }
    }

    public function test_pdf_de_evidencia_faltante_redirecciona_con_error(): void
    {
        $this->actingAs($this->makeLegacyUser(10011, 'Admin PDF Faltante', 'pdf-faltante@example.com', 'admin'));
        Storage::fake('public');

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('obtenerEvidenciaPorMantenimientoId')
            ->with(56)
            ->andReturn(['evidencia_pdf' => 'constancias/faltante.pdf']);

        $this->instance(MantenimientoRepository::class, $repo);

        $this->get(route('panel.evidencia.pdf', ['mantenimientoId' => 56]))
            ->assertRedirect(route('panel.hechos'))
            ->assertSessionHas('panel_error', 'El archivo de evidencia ya no existe en el servidor.');
    }

    public function test_rechaza_archivo_que_no_es_pdf_y_no_crea_archivo(): void
    {
        $this->actingAs($this->makeLegacyUser(10012, 'Admin PDF Invalido', 'pdf-invalido@example.com', 'admin'));
        Storage::fake('public');

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => 123,
            'fecha_ejecucion' => '2026-08-04',
            'tecnico_id' => 7,
            'observaciones' => 'Prueba de archivo invalido',
            'constancia_pdf' => UploadedFile::fake()->create('constancia.txt', 120, 'text/plain'),
        ]);

        $response->assertSessionHasErrors('constancia_pdf');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_rechaza_pdf_que_supera_el_tamano_maximo(): void
    {
        $this->actingAs($this->makeLegacyUser(10013, 'Admin PDF Grande', 'pdf-grande@example.com', 'admin'));
        Storage::fake('public');

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => 123,
            'fecha_ejecucion' => '2026-08-04',
            'tecnico_id' => 7,
            'observaciones' => 'Prueba de tamano excedido',
            'constancia_pdf' => UploadedFile::fake()->create('constancia-grande.pdf', 5121, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors('constancia_pdf');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_programado_hecho_sube_pdf_y_redirecciona_con_contexto(): void
    {
        $this->actingAs($this->makeLegacyUser(1002, 'Admin Programados', 'programados@example.com', 'admin'));
        Storage::fake('public');

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('obtenerMantenimientoPorId')
            ->with(123)
            ->andReturn([
                'id' => 123,
                'fecha_programada' => '2026-08-04',
            ]);
        $repo->shouldReceive('obtenerNombreTecnicoPorId')
            ->with(7)
            ->andReturn('Tecnico Uno');
        $repo->shouldReceive('marcarProgramadoComoHechoDesdeProgramados')
            ->once()
            ->andReturn([
                'ok' => true,
                'mensaje' => 'Mantenimiento marcado como hecho.',
            ]);

        $this->instance(MantenimientoRepository::class, $repo);
        $fechaEjecucion = '2026-08-04';

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => 123,
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_id' => 7,
            'observaciones' => 'Prueba de ejecucion',
            'constancia_pdf' => $pdf = UploadedFile::fake()->create('constancia.pdf', 120, 'application/pdf'),
            'q_programados' => 'Filtro',
            'programados_pagina' => 2,
            'programados_por_pagina' => 25,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Filtro',
            'programados_pagina' => 2,
            'programados_por_pagina' => 25,
        ]));
        $response->assertSessionHas('panel_message', 'Mantenimiento marcado como hecho.');
        Storage::disk('public')->assertExists('constancias/123/' . $pdf->hashName());
        $this->assertSame(
            ['constancias/123/' . $pdf->hashName()],
            Storage::disk('public')->allFiles('constancias/123')
        );
    }

    public function test_excepcion_inesperada_despues_de_guardar_pdf_elimina_archivo_nuevo(): void
    {
        $this->actingAs($this->makeLegacyUser(10014, 'Admin PDF Excepcion', 'pdf-excepcion@example.com', 'admin'));
        Storage::fake('public');

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('obtenerMantenimientoPorId')
            ->with(124)
            ->andReturn([
                'id' => 124,
                'fecha_programada' => '2026-08-04',
            ]);
        $repo->shouldReceive('obtenerNombreTecnicoPorId')
            ->with(7)
            ->andReturn('Tecnico Uno');
        $repo->shouldReceive('marcarProgramadoComoHechoDesdeProgramados')
            ->once()
            ->andThrow(new \RuntimeException('Fallo inesperado de prueba.'));

        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => 124,
            'fecha_ejecucion' => '2026-08-04',
            'tecnico_id' => 7,
            'observaciones' => 'Prueba de excepcion',
            'constancia_pdf' => $pdf = UploadedFile::fake()->create('constancia-excepcion.pdf', 120, 'application/pdf'),
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => '',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]))
            ->assertSessionHas('panel_error', 'No fue posible marcar como hecho.');
        Storage::disk('public')->assertMissing('constancias/124/' . $pdf->hashName());
    }

    public function test_listados_ti_formatean_nombre_y_area_solo_en_presentacion(): void
    {
        $this->actingAs($this->makeLegacyUser(10022, 'Admin Vista Texto', 'vista-texto@example.com', 'admin'));
        $item = ['mantenimiento_id'=>1, 'nombre'=>'MARÍA FERNANDA ARIAS', 'area_nombre'=>'SISTEMAS', 'codigo_activo'=>'123'];
        foreach (['proximos', 'programados'] as $modo) {
            $this->view('panel.mantenimientos', ['modo'=>$modo, 'items'=>[$item]])
                ->assertSee('María Fernanda Arias')->assertSee('Sistemas')
                ->assertSee('data-maintenance-summary="#1 - MARÍA FERNANDA ARIAS"', false)
                ->assertSee('body.dashboard-modern .ti-texto-normal { font-weight: 400; }', false);
        }
        $this->view('panel.hechos', ['items'=>[$item]])
            ->assertSee('María Fernanda Arias')->assertSee('Sistemas')
            ->assertSee('data-detalle-usuario="MARÍA FERNANDA ARIAS"', false)
            ->assertSee('body.dashboard-modern .ti-texto-normal { font-weight: 400; }', false);
        self::assertSame('MARÍA FERNANDA ARIAS', $item['nombre']);
    }

    public function test_paginacion_ti_conserva_filtros_y_permanece_dentro_del_listado_dinamico(): void
    {
        $this->actingAs($this->makeLegacyUser(10023, 'Admin Paginacion', 'paginacion@example.com', 'admin'));
        $item=['mantenimiento_id'=>1,'nombre'=>'EQUIPO PRUEBA','area_nombre'=>'SISTEMAS','codigo_activo'=>'123'];
        $data=['items'=>array_fill(0,10,$item),'total'=>40,'pagina'=>2,'totalPaginas'=>4,'porPagina'=>10,
            'busqueda'=>'equipo','periodoConsulta'=>['anio'=>2026,'semestre'=>2]];
        foreach (['proximos'=>'proximos-listado','programados'=>'tabla-programados','hechos'=>'tabla-realizados'] as $mode=>$target) {
            $view=$mode==='hechos' ? 'panel.hechos' : 'panel.mantenimientos';
            $html=(string) $this->view($view, $data+['modo'=>$mode]);
            self::assertStringContainsString('Mostrando 11–20 de 40 registros', $html);
            self::assertStringContainsString('Página 2 de 4', $html);
            self::assertStringNotContainsString('Total: 40 | Página', $html);
            $doc=new \DOMDocument(); @$doc->loadHTML($html);
            $xpath=new \DOMXPath($doc);
            self::assertSame(1,$xpath->query('//*[@id="'.$target.'"]//nav[@role="navigation"]')->length);
            $link=$xpath->query('//*[@id="'.$target.'"]//nav//a[@rel="next"]')->item(0);
            self::assertNotNull($link);
            $url=$link->getAttribute('href');
            self::assertStringContainsString('anio=2026',$url);
            self::assertStringContainsString('semestre=2',$url);
            self::assertStringContainsString($mode==='hechos' ? 'q_realizados=equipo' : ($mode==='programados' ? 'q_programados=equipo' : 'q_proximos=equipo'),$url);
        }
        $report=$data+['columns'=>[['key'=>'nombre','label'=>'Nombre']], 'routeName'=>'panel.reportes.equipos-nuevos', 'sectionSubtitle'=>'Total: 40 | Página 2 de 4'];
        $this->view('panel.reportes-detalle',$report)->assertSee('Mostrando 11–20 de 40 registros')->assertDontSee('Total: 40 | Página');
        $html=(string) $this->view('panel.reportes-equipos-nuevos',$data);
        self::assertStringContainsString('Mostrando 11–20 de 40 registros',$html);
        $doc=new \DOMDocument(); @$doc->loadHTML($html);
        self::assertSame(1,(new \DOMXPath($doc))->query('//*[@id="reportes-equipos-nuevos-listado"]//nav[@role="navigation"]')->length);
    }

    public function test_programados_renderiza_busqueda_y_contenedor_propios(): void
    {
        $this->actingAs($this->makeLegacyUser(10021, 'Admin Programados Vista', 'programados-vista@example.com', 'admin'));

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(7)->format('Y-m-d');

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Programados Vista',
            'codigo_activo' => 881001,
            'serial_equipo' => 'SER-PROG-VISTA-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Programado de prueba para la vista.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->get(route('panel.programados', [
            'anio' => (int) $periodo['anio'],
            'semestre' => (int) $periodo['semestre'],
            'q_programados' => 'Usuario Programados Vista',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));

        $response->assertOk();
        $response->assertSee('name="q_programados"', false);
        $response->assertSee('data-panel-live-search-target="#tabla-programados"', false);
        $response->assertSee('id="tabla-programados"', false);
        $response->assertSee('Fecha de programación');
        $response->assertDontSee('data-person-add', false);
        $response->assertDontSee('name="tecnico_id"', false);
        $response->assertSee('Seleccionar archivo PDF')->assertSee('name="constancia_pdf"', false)->assertSee('accept="application/pdf"', false);
        $response->assertSee('data-maintenance-date-trigger', false);
        $response->assertSee('data-maintenance-date-max', false);
        $response->assertDontSee('data-maintenance-date-min', false);
        $response->assertSee('data-maintenance-date-picker', false);
        $response->assertSee('data-maintenance-date-grid', false);
        $response->assertSee('Marcar como hecho', false);
        $response->assertSee('Puedes registrar la fecha real en la que se realizó el mantenimiento.');
        $response->assertDontSee('name="q_proximos"', false);
        $response->assertDontSee('Cierre operativo');
        $response->assertDontSee('ID mantenimiento:');
        $response->assertDontSee('Técnico:');
        $response->assertSee('Programado');

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<tbody>.*?<span class="tabla-programados-nombre">Usuario Programados Vista<\\/span>.*?<td class="tabla-programados-columna-fecha">' . preg_quote($fechaProgramada, '/') . '<\\/td>.*?<button[^>]+>Marcar como hecho<\\/button>.*?<\\/tbody>/s', $html);
        $this->assertStringNotContainsString('ID mantenimiento:', $html);
        $this->assertStringNotContainsString('Técnico:', $html);
        $this->assertStringContainsString('estado-tabla-info', $html);
    }

    public function test_reportes_renderiza_resumen_compacto_y_fecha_formateada(): void
    {
        $this->actingAs($this->makeLegacyUser(10053, 'Admin Reportes Vista', 'reportes-vista@example.com', 'admin'));

        $periodo = app(SemestreService::class)->actual();
        $anio = (int) $periodo['anio'];
        $semestre = (int) $periodo['semestre'];
        $fechaProgramada = $semestre === 1
            ? sprintf('%04d-03-04', $anio)
            : sprintf('%04d-08-03', $anio);
        $fechaEjecucion = $semestre === 1
            ? sprintf('%04d-03-05', $anio)
            : sprintf('%04d-08-04', $anio);

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Reportes Vista',
            'codigo_activo' => 993001,
            'serial_equipo' => 'SER-REP-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => $fechaEjecucion,
            'ultima_fecha_mantenimiento' => $fechaProgramada,
            'proxima_fecha_mantenimiento' => null,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'realizado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subDays(2),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            [
                'usuario_id' => $usuarioId,
                'fecha_programada' => $fechaProgramada,
                'hora_programada' => null,
                'estado' => 'programado',
                'fecha_ejecucion' => null,
                'tecnico_responsable' => null,
                'observaciones' => 'Programado para la vista de reportes.',
                'evidencia_pdf' => null,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
            [
                'usuario_id' => $usuarioId,
                'fecha_programada' => $fechaProgramada,
                'hora_programada' => null,
                'estado' => 'realizado',
                'fecha_ejecucion' => $fechaEjecucion,
                'tecnico_responsable' => 'Tecnico Reportes Vista',
                'observaciones' => 'Ejecutado para la vista de reportes.',
                'evidencia_pdf' => null,
                'created_at' => now()->subHours(4),
                'updated_at' => now()->subHours(4),
            ],
        ]);

        $response = $this->get(route('panel.reportes', [
            'anio' => $anio,
            'semestre' => $semestre,
        ]));

        $response->assertOk();
        $response->assertSee('Resumen de mantenimientos', false);
        $response->assertSee('Periodo', false);
        $response->assertSee('Consultar', false);
        $response->assertSee('Ejecutados', false);
        $response->assertSee('Actividad reciente', false);
        $response->assertSee('Usuario Reportes Vista', false);
        $response->assertSee('Programado', false);
        $response->assertSee('Ejecutado', false);
        $response->assertSee('4 ago ' . $anio, false);
        $response->assertSee('3 ago ' . $anio, false);
        $response->assertDontSee('Ir al semestre actual', false);
        $response->assertDontSee('Base calculada con los datos reales del periodo', false);
        $response->assertDontSee('Consulta actual:', false);
        $response->assertDontSee('reportes-period-chip', false);
        $response->assertDontSee('reportes-summary-meta', false);
        $response->assertDontSee('reportes-results-head', false);
    }

    public function test_reversion_de_acciones_redirecciona_con_mensaje(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 10:00:00', 'America/Bogota'));
        $this->actingAs($this->makeLegacyUser(1003, 'Admin Reversion', 'reversion@example.com', 'admin'));

        $fechaProgramada = now()->addWeekdays(3)->format('Y-m-d');
        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Activo 123',
            'codigo_activo' => 123,
            'serial_equipo' => 'SER-CONF-123',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $response = $this->postConfirmedStateChange([
            'busqueda_usuario' => 'Activo 123',
            'estado_destino' => 'programado',
            'fecha_programada' => $fechaProgramada,
        ]);

        $response->assertRedirect(route('panel.configuracion.estados', [
            'busqueda_usuario' => 'Activo 123',
            'codigo_activo' => 123,
            'estado_destino' => 'programado',
        ]));
        $response->assertSessionHas('panel_message');
        $response->assertSessionMissing('gestion_preview');

        $this->assertDatabaseHas('mantenimientos', [
            'usuario_id' => $usuarioId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
        ]);

        $vista = $this->get(route('panel.configuracion.estados', [
            'busqueda_usuario' => 'Activo 123',
            'codigo_activo' => 123,
        ]));

        $vista->assertOk();
        $vista->assertSee('Activo 123');
        $vista->assertSee('Programado');
        $vista->assertSee('Cambiar estado');
        $vista->assertDontSee('1. Buscar usuario', false);
        $vista->assertDontSee('2. Confirmar objetivo', false);
        $vista->assertDontSee('3. Confirmar cambio', false);
    }

    public function test_reversion_prioriza_codigo_activo_cuando_esta_disponible(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 10:00:00', 'America/Bogota'));
        $this->actingAs($this->makeLegacyUser(10031, 'Admin Reversion Codigo', 'reversion-codigo@example.com', 'admin'));

        $fechaProgramada = now()->addWeekdays(4)->format('Y-m-d');
        $usuarioObjetivoId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Activo 123',
            'codigo_activo' => 991123,
            'serial_equipo' => 'SER-TARGET-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $usuarioSimilarId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Nombre no relevante',
            'codigo_activo' => 991124,
            'serial_equipo' => 'SER-SIMILAR-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioObjetivoId,
            'fecha_programada' => $fechaProgramada,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Pendiente disponible para validar prioridad por codigo activo.',
            'evidencia_pdf' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postConfirmedStateChange([
            'busqueda_usuario' => 'Nombre no relevante',
            'codigo_activo' => 991123,
            'estado_destino' => 'programado',
            'fecha_programada' => $fechaProgramada,
        ]);

        $response->assertRedirect(route('panel.configuracion.estados', [
            'busqueda_usuario' => 'Nombre no relevante',
            'codigo_activo' => 991123,
            'estado_destino' => 'programado',
        ]));
        $response->assertSessionHas('panel_message');

        $this->assertDatabaseHas('mantenimientos', [
            'usuario_id' => $usuarioObjetivoId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
        ]);
        $this->assertDatabaseMissing('mantenimientos', [
            'usuario_id' => $usuarioSimilarId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
        ]);

        $vista = $this->get(route('panel.configuracion.estados', [
            'busqueda_usuario' => 'Nombre no relevante',
            'codigo_activo' => 991123,
        ]));

        $vista->assertOk();
        $vista->assertSee('Activo 123');
        $vista->assertSee('991123');
        $vista->assertDontSee('991124');
    }

    public function test_reversion_legacy_desde_programados_registra_evento_y_cancela_pendiente_automatico(): void
    {
        $this->actingAs($this->makeLegacyUser(10032, 'Admin Reversion Real', 'reversion-real@example.com', 'admin'));

        DB::table('usuarios_sistema')->insert([
            'id' => 10032,
            'nombre' => 'Admin Reversion Real',
            'correo' => 'reversion-real@example.com',
            'password_hash' => 'hashed-password',
            'rol' => 'admin',
            'estado' => 1,
            'ultimo_acceso' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaEjecucion = now()->toDateString();

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Reversion Real',
            'codigo_activo' => 991500,
            'serial_equipo' => 'SER-REV-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => null,
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Cliente solicito programacion para el siguiente ciclo.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        $repo = app(MantenimientoRepository::class);
        $resultadoProgramado = $repo->programarDesdeProximos($mantenimientoId, $fechaProgramada);

        $this->assertTrue($resultadoProgramado['ok'] ?? false);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'usuario_id' => $usuarioId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
            'observaciones' => 'Cliente solicito programacion para el siguiente ciclo.',
        ]);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'programado',
        ]);

        $tecnicoId = DB::table('tecnicos')->insertGetId([
            'nombre' => 'Tecnico Reversion Real',
            'estado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resultadoHecho = $repo->marcarProgramadoComoHechoDesdeProgramados(
            $mantenimientoId,
            $fechaEjecucion,
            'Tecnico Reversion Real',
            'Cliente confirmó disponibilidad.',
            'constancias/prueba-reversion.pdf'
        );

        $this->assertTrue($resultadoHecho['ok'] ?? false);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'usuario_id' => $usuarioId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_responsable' => 'Tecnico Reversion Real',
            'observaciones' => 'Cliente confirmó disponibilidad.',
        ]);

        $pendienteAutomatico = DB::table('mantenimientos')
            ->where('usuario_id', $usuarioId)
            ->where('estado', 'pendiente')
            ->whereDate('fecha_programada', app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->fechaProximaDesde(
                $fechaEjecucion,
                app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->cicloMantenimientoMeses()
            ))
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($pendienteAutomatico);

        $manualId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => \Carbon\Carbon::parse($pendienteAutomatico->fecha_programada)->addMonthsNoOverflow(6)->format('Y-m-d'),
            'estado' => 'pendiente', 'observaciones' => 'Pendiente manual que debe conservarse.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $resultadoReversion = $repo->revertirAccionesPorCodigoActivo(991500, 1, 10032, '10.20.30.43');

        $this->assertTrue($resultadoReversion['ok'] ?? false);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $manualId, 'estado' => 'pendiente', 'observaciones' => 'Pendiente manual que debe conservarse.',
        ]);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'usuario_id' => $usuarioId,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'observaciones' => 'Cliente confirmó disponibilidad.',
        ]);
        $this->assertDatabaseHas('mantenimientos', ['id' => $pendienteAutomatico->id, 'estado' => 'cancelado']);
        $this->assertDatabaseHas('mantenimiento_eventos', ['mantenimiento_id' => $pendienteAutomatico->id, 'tipo_evento' => 'creado_automaticamente']);

        $evento = DB::table('mantenimiento_eventos')
            ->where('mantenimiento_id', $mantenimientoId)
            ->where('tipo_evento', 'revertido')
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($evento);
        $this->assertSame('revertido', (string) ($evento->tipo_evento ?? ''));
        $this->assertSame(10032, (int) ($evento->usuario_sistema_id ?? 0));
        $this->assertSame('10.20.30.43', (string) ($evento->ip ?? ''));
        $antes = json_decode($evento->datos_antes, true, 512, JSON_THROW_ON_ERROR);
        $despues = json_decode($evento->datos_despues, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('pendiente', $antes['pendiente_automatico']['estado']);
        $this->assertSame('cancelado', $despues['pendiente_automatico']['estado']);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $pendienteAutomatico->id, 'tipo_evento' => 'cancelado',
        ]);

        $datosAntes = json_decode((string) ($evento->datos_antes ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $datosDespues = json_decode((string) ($evento->datos_despues ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('realizado', (string) ($datosAntes['estado'] ?? ''));
        $this->assertSame('programado', (string) ($datosDespues['estado'] ?? ''));
        $this->assertSame('Cliente confirmó disponibilidad.', (string) ($datosAntes['observaciones'] ?? ''));
        $this->assertSame('Cliente confirmó disponibilidad.', (string) ($datosDespues['observaciones'] ?? ''));
        $this->assertSame('HECHO', (string) ($datosAntes['reversion']['tipo_reversion'] ?? ''));
        $this->assertSame(991500, (int) ($datosAntes['reversion']['codigo_activo'] ?? 0));
        $this->assertSame($usuarioId, (int) ($datosAntes['reversion']['usuario_id'] ?? 0));
        $this->assertSame('evento', (string) ($datosAntes['reversion']['origen_reversibilidad'] ?? ''));
        $this->assertSame('programado', (string) ($datosDespues['reversion']['estado_nuevo'] ?? ''));
    }

    public function test_reversion_legacy_desde_proximos_registra_evento_y_conserva_observacion_humana(): void
    {
        $this->actingAs($this->makeLegacyUser(10033, 'Admin Reversion Programado', 'reversion-programado@example.com', 'admin'));

        $fechaProgramada = now()->addWeekdays(3)->format('Y-m-d');
        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Activo Reversion Programado',
            'codigo_activo' => 991510,
            'serial_equipo' => 'SER-REV-PROG-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Observacion humana de programacion.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        $repo = app(MantenimientoRepository::class);
        $resultadoProgramado = $repo->programarDesdeProximos($mantenimientoId, $fechaProgramada);

        $this->assertTrue($resultadoProgramado['ok'] ?? false);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
            'observaciones' => 'Observacion humana de programacion.',
        ]);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'programado',
        ]);

        $resultadoReversion = $repo->revertirAccionesPorCodigoActivo(991510, 1);

        $this->assertTrue($resultadoReversion['ok'] ?? false);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'usuario_id' => $usuarioId,
            'estado' => 'pendiente',
            'fecha_programada' => $fechaProgramada,
            'observaciones' => 'Observacion humana de programacion.',
        ]);
        $this->assertDatabaseMissing('mantenimientos', [
            'id' => $mantenimientoId,
            'observaciones' => 'Observacion humana de programacion. | Revertido desde modulo Reversiones (PROGRAMAR).',
        ]);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'revertido',
        ]);
        $evento = DB::table('mantenimiento_eventos')
            ->where('mantenimiento_id', $mantenimientoId)
            ->where('tipo_evento', 'revertido')
            ->orderByDesc('id')
            ->first();
        $datosDespues = json_decode((string) ($evento->datos_despues ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('PROGRAMAR', (string) ($datosDespues['reversion']['tipo_reversion'] ?? ''));
        $this->assertSame(991510, (int) ($datosDespues['reversion']['codigo_activo'] ?? 0));
        $this->assertSame('evento', (string) ($datosDespues['reversion']['origen_reversibilidad'] ?? ''));
    }

    public function test_reversion_legacy_mantiene_fallback_para_programados_historicos_sin_evento(): void
    {
        $this->actingAs($this->makeLegacyUser(10035, 'Admin Reversion Legacy', 'reversion-legacy@example.com', 'admin'));

        $fechaProgramada = now()->addWeekdays(4)->format('Y-m-d');
        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Activo Reversion Historica',
            'codigo_activo' => 991530,
            'serial_equipo' => 'SER-REV-LEGACY-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $observacionHistorica = 'Nota humana previa. | Programado desde modulo Proximos.';
        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => $observacionHistorica,
            'evidencia_pdf' => null,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        $this->assertDatabaseMissing('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
        ]);

        $resultadoReversion = app(MantenimientoRepository::class)->revertirAccionesPorCodigoActivo(991530, 1);

        $this->assertTrue($resultadoReversion['ok'] ?? false);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'usuario_id' => $usuarioId,
            'estado' => 'pendiente',
            'observaciones' => $observacionHistorica,
        ]);
        $this->assertDatabaseMissing('mantenimientos', [
            'id' => $mantenimientoId,
            'observaciones' => $observacionHistorica . ' | Revertido desde modulo Reversiones (PROGRAMAR).',
        ]);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'revertido',
        ]);
        $evento = DB::table('mantenimiento_eventos')
            ->where('mantenimiento_id', $mantenimientoId)
            ->where('tipo_evento', 'revertido')
            ->orderByDesc('id')
            ->first();
        $datosDespues = json_decode((string) ($evento->datos_despues ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('PROGRAMAR', (string) ($datosDespues['reversion']['tipo_reversion'] ?? ''));
        $this->assertSame(991530, (int) ($datosDespues['reversion']['codigo_activo'] ?? 0));
        $this->assertSame('observaciones_legacy', (string) ($datosDespues['reversion']['origen_reversibilidad'] ?? ''));
    }

    public function test_reversion_legacy_revierte_todo_si_falla_el_registro_del_evento(): void
    {
        $this->actingAs($this->makeLegacyUser(10034, 'Admin Reversion Rollback', 'reversion-rollback@example.com', 'admin'));

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaEjecucion = now()->toDateString();

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Reversion Rollback',
            'codigo_activo' => 991520,
            'serial_equipo' => 'SER-REV-ROLL-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => null,
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Observacion rollback de reversion.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        $repo = app(MantenimientoRepository::class);
        $resultadoProgramado = $repo->programarDesdeProximos($mantenimientoId, $fechaProgramada);
        $this->assertTrue($resultadoProgramado['ok'] ?? false);

        DB::table('tecnicos')->insertGetId([
            'nombre' => 'Tecnico Reversion Rollback',
            'estado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resultadoHecho = $repo->marcarProgramadoComoHechoDesdeProgramados(
            $mantenimientoId,
            $fechaEjecucion,
            'Tecnico Reversion Rollback',
            'Observacion rollback de reversion.',
            'constancias/prueba-reversion-rollback.pdf'
        );
        $this->assertTrue($resultadoHecho['ok'] ?? false);

        $pendienteAutomatico = DB::table('mantenimientos')
            ->where('usuario_id', $usuarioId)
            ->where('estado', 'pendiente')
            ->whereDate('fecha_programada', app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->fechaProximaDesde(
                $fechaEjecucion,
                app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->cicloMantenimientoMeses()
            ))
            ->first();

        $this->assertNotNull($pendienteAutomatico);

        $eventoRepo = Mockery::mock(MantenimientoEventoRepository::class)->makePartial();
        $eventoRepo->shouldReceive('registrarEvento')
            ->withArgs(static fn ($id, $tipo) => $tipo === 'cancelado')
            ->once()->passthru();
        $eventoRepo->shouldReceive('registrarEvento')
            ->withArgs(static fn ($id, $tipo) => $tipo === 'revertido')
            ->once()
            ->andThrow(new \RuntimeException('Fallo intencional del evento revertido.'));
        $this->instance(MantenimientoEventoRepository::class, $eventoRepo);
        app()->forgetInstance(MantenimientoRepository::class);
        $repo = app(MantenimientoRepository::class);

        $resultadoReversion = $repo->revertirAccionesPorCodigoActivo(991520, 1);

        $this->assertFalse($resultadoReversion['ok'] ?? true);
        $this->assertSame('No fue posible revertir la accion.', (string) ($resultadoReversion['mensaje'] ?? ''));
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucion,
            'observaciones' => 'Observacion rollback de reversion.',
        ]);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $pendienteAutomatico->id,
            'estado' => 'pendiente',
        ]);
        $this->assertDatabaseMissing('mantenimiento_eventos', [
            'mantenimiento_id' => $pendienteAutomatico->id, 'tipo_evento' => 'cancelado',
        ]);
        $this->assertDatabaseMissing('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'revertido',
        ]);
    }

    public function test_crud_de_usuarios_cubre_crear_actualizar_estado_y_eliminar(): void
    {
        $this->actingAs($this->makeLegacyUser(1004, 'Admin CRUD', 'crud@example.com', 'admin'));

        $repo = Mockery::mock(UsuarioRepository::class);
        $repo->shouldReceive('crearUsuario')
            ->once()
            ->with('Usuario Nuevo', 555, 'SER-001', 3, 'nuevo', null, '2025-01-15')
            ->andReturn(['ok' => true, 'mensaje' => 'Usuario creado correctamente.']);
        $repo->shouldReceive('obtenerPorId')
            ->once()
            ->with(41)
            ->andReturn([
                'id' => 41,
                'fecha_ultimo_mantenimiento_base' => null,
                'ultima_fecha_mantenimiento' => null,
            ]);
        $repo->shouldReceive('usuarioTieneHistorialReal')
            ->once()
            ->with(41)
            ->andReturn(true);
        $repo->shouldReceive('actualizarUsuario')
            ->once()
            ->with(41, 'Usuario Editado', 556, 'SER-002', 3, 'normal', null, false, false, null, false, null)
            ->andReturn(true);
        $repo->shouldReceive('eliminarUsuarioSeguro')
            ->once()
            ->with(41)
            ->andReturn(['ok' => true, 'mensaje' => 'Usuario eliminado correctamente.']);

        $this->instance(UsuarioRepository::class, $repo);

        $crear = $this->post(route('panel.usuarios.crear'), [
            'nombre' => 'Usuario Nuevo',
            'fecha_adquisicion' => '2025-01-15',
            'codigo_activo' => 555,
            'serial_equipo' => 'SER-001',
            'area_id' => 3,
            'tipo_equipo' => 'nuevo',
            'filtro_area_id' => 3,
            'filtro_q_usuarios' => 'Usuario',
        ]);

        $crear->assertRedirect(route('panel.usuarios', [
            'area_id' => 3,
            'q_usuarios' => 'Usuario',
            'nuevo_usuario' => 1,
        ]));
        $crear->assertSessionHas('panel_message', 'Usuario creado correctamente.');

        $actualizar = $this->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => 41,
            'nombre' => 'Usuario Editado',
            'codigo_activo' => 556,
            'serial_equipo' => 'SER-002',
            'area_id' => 3,
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => null,
            'filtro_area_id' => 3,
            'filtro_q_usuarios' => 'Usuario',
            'editar_usuario_id' => 41,
        ]);

        $actualizar->assertRedirect(route('panel.usuarios', [
            'area_id' => 3,
            'q_usuarios' => 'Usuario',
        ]));
        $actualizar->assertSessionHas('panel_message', 'Registro del computador actualizado correctamente.');

        $eliminar = $this->post(route('panel.usuarios.eliminar'), [
            'usuario_id' => 41,
            'filtro_area_id' => 3,
            'filtro_q_usuarios' => 'Usuario',
        ]);

        $eliminar->assertRedirect(route('panel.usuarios', [
            'area_id' => 3,
            'q_usuarios' => 'Usuario',
        ]));
        $eliminar->assertSessionHas('panel_message', 'Usuario eliminado correctamente.');
    }

    public function test_lista_de_usuarios_renderiza_el_menu_de_acciones_compartido(): void
    {
        $this->actingAs($this->makeLegacyUser(1010, 'Admin Menus Usuarios', 'menus-usuarios@example.com', 'admin'));

        DB::table('usuarios')->insert([
            'nombre' => 'Usuario Menu Compartido',
            'codigo_activo' => 992001,
            'serial_equipo' => 'SER-MENU-001',
            'tipo_equipo' => 'normal',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get(route('panel.usuarios', [
            'q_usuarios' => 'Usuario Menu Compartido',
        ]));

        $response->assertOk();
        $response->assertSee('data-panel-action-menu', false);
        $response->assertSee('Editar equipo', false);
        $response->assertDontSee('Desactivar computador', false);
        $response->assertDontSee('Eliminar usuario', false);
        $response->assertDontSee('data-user-actions-trigger', false);
    }

    public function test_lista_de_usuarios_y_formularios_presentan_origen_con_etiquetas_actualizadas(): void
    {
        $this->actingAs($this->makeLegacyUser(10101, 'Admin Origen Usuarios', 'origen-usuarios@example.com', 'admin'));

        DB::table('usuarios')->insert([
            [
                'nombre' => 'Usuario Inventario Base',
                'codigo_activo' => 992011,
                'serial_equipo' => 'SER-ORIGEN-001',
                'tipo_equipo' => 'normal',
                'area_id' => null,
                'estado_usuario' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nombre' => 'Usuario Adquisicion Posterior',
                'codigo_activo' => 992012,
                'serial_equipo' => 'SER-ORIGEN-002',
                'tipo_equipo' => 'nuevo',
                'area_id' => null,
                'estado_usuario' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->get(route('panel.usuarios', [
            'q_usuarios' => 'Usuario',
        ]));

        $response->assertOk();
        $response->assertSee('>Antigüedad del equipo<', false);
        $response->assertSee('Antigüedad no registrada');
        $periodicidad = app(\App\Services\Legacy\PeriodicidadMantenimientoService::class);
        $response->assertSee('Ciclo regular de mantenimiento (cada '.$periodicidad->cicloMantenimientoMeses().' meses)');
        $response->assertSee('Primer mantenimiento ('.$periodicidad->primerMantenimientoNuevoMeses().' meses desde la compra)');
        $response->assertSee('value="normal"', false);
        $response->assertSee('value="nuevo"', false);
        $response->assertDontSee('>Tipo<', false);
        $response->assertDontSee('>Viejo<', false);
        $response->assertDontSee('>Nuevo<', false);
    }

    public function test_hechos_renderiza_el_menu_de_acciones_compartido_con_evidencia(): void
    {
        $this->actingAs($this->makeLegacyUser(1011, 'Admin Menus Hechos', 'menus-hechos@example.com', 'admin'));
        Storage::fake('public');
        Storage::disk('public')->put('constancias/menu-compartido.pdf', '%PDF-1.4');

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(3)->format('Y-m-d');

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Mantenimiento Menu Compartido',
            'codigo_activo' => 992002,
            'serial_equipo' => 'SER-MENU-002',
            'tipo_equipo' => 'normal',
            'area_id' => null,
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => null,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => null,
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subDays(2),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaProgramada,
            'tecnico_responsable' => 'Tecnico Menu Compartido',
            'observaciones' => 'Observacion de prueba para el menu compartido.',
            'evidencia_pdf' => 'constancias/menu-compartido.pdf',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->get(route('panel.hechos', [
            'anio' => (int) $periodo['anio'],
            'semestre' => (int) $periodo['semestre'],
            'q_realizados' => 'Mantenimiento Menu Compartido',
        ]));

        $response->assertOk();
        $response->assertSee('data-panel-action-menu', false);
        $response->assertSee('Ver detalle', false);
        $response->assertDontSee('Ver constancia PDF', false);
        $response->assertDontSee('Descargar constancia', false);
        $response->assertDontSee('menu-acciones-usuario', false);
    }

    public function test_busqueda_de_usuarios_encuentra_serial_alfanumerico(): void
    {
        DB::table('usuarios')->insert([
            'nombre' => 'Usuario Serial Prueba',
            'codigo_activo' => 991234,
            'serial_equipo' => 'ZX-TST-2345D4',
            'tipo_equipo' => 'normal',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resultados = app(UsuarioRepository::class)->listarTodos('ZX-TST-2345D4');

        $this->assertCount(1, $resultados);
        $this->assertSame('ZX-TST-2345D4', $resultados[0]['serial_equipo']);
    }

    public function test_busqueda_de_usuarios_por_serial_funciona_en_minusculas(): void
    {
        DB::table('usuarios')->insert([
            'nombre' => 'Usuario Serial Minusculas',
            'codigo_activo' => 991244,
            'serial_equipo' => 'ZX-TST-LOWER-01',
            'tipo_equipo' => 'normal',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resultados = app(UsuarioRepository::class)->listarTodos('zx-tst-lower-01');

        $this->assertCount(1, $resultados);
        $this->assertSame('ZX-TST-LOWER-01', $resultados[0]['serial_equipo']);
    }

    public function test_busqueda_de_usuarios_encuentra_area_caas(): void
    {
        DB::table('areas')->updateOrInsert(
            ['nombre' => 'CAAS'],
            [
                'estado' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $areaId = (int) DB::table('areas')->where('nombre', 'CAAS')->value('id');

        DB::table('usuarios')->insert([
            'nombre' => 'Usuario Area Prueba',
            'codigo_activo' => 991235,
            'serial_equipo' => 'SER-AREA-CAAS',
            'tipo_equipo' => 'normal',
            'area_id' => $areaId,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resultados = app(UsuarioRepository::class)->listarTodos('CAAS');

        $this->assertNotEmpty($resultados);
        $this->assertTrue(collect($resultados)->contains(static function (array $fila): bool {
            return ($fila['serial_equipo'] ?? '') === 'SER-AREA-CAAS' && ($fila['area_nombre'] ?? '') === 'CAAS';
        }));
    }

    public function test_crear_usuario_viejo_sin_fecha_base_es_invalido(): void
    {
        $this->actingAs($this->makeLegacyUser(10041, 'Admin Validacion', 'validacion@example.com', 'admin'));

        $response = $this->from(route('panel.usuarios'))->post(route('panel.usuarios.crear'), [
            'nombre' => 'Usuario Viejo',
            'codigo_activo' => 991236,
            'serial_equipo' => 'SER-VIEJO-001',
            'tipo_equipo' => 'normal',
            'form_context' => 'crear_usuario',
        ]);

        $response->assertRedirect(route('panel.usuarios'));
        $response->assertSessionHasErrors('fecha_ultimo_mantenimiento_base');
    }

    public function test_crear_usuario_normaliza_serial_a_mayusculas_y_recorta_espacios(): void
    {
        $this->actingAs($this->makeLegacyUser(100411, 'Admin Serial Crear', 'serial-crear@example.com', 'admin'));

        $response = $this->post(route('panel.usuarios.crear'), [
            'nombre' => 'Usuario Serial Crear',
            'fecha_adquisicion' => '2025-01-15',
            'codigo_activo' => 991246,
            'serial_equipo' => '  Rbn0Cx02D8Z9642  ',
            'tipo_equipo' => 'nuevo',
            'form_context' => 'crear_usuario',
        ]);

        $response->assertRedirect(route('panel.usuarios', [
            'area_id' => 0,
            'q_usuarios' => '',
            'nuevo_usuario' => 1,
        ]));

        $this->assertDatabaseHas('usuarios', [
            'codigo_activo' => 991246,
            'serial_equipo' => 'RBN0CX02D8Z9642',
            'tipo_equipo' => 'nuevo',
        ]);
    }

    public function test_actualizar_usuario_viejo_sin_historial_real_requiere_fecha_base(): void
    {
        $this->actingAs($this->makeLegacyUser(10042, 'Admin Editar', 'editar@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Editar Base',
            'codigo_activo' => 991237,
            'serial_equipo' => 'SER-EDIT-001',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => null,
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->from(route('panel.usuarios', ['editar_usuario_id' => $usuarioId]))->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => $usuarioId,
            'nombre' => 'Usuario Editar Base',
            'codigo_activo' => 991237,
            'serial_equipo' => 'SER-EDIT-001',
            'tipo_equipo' => 'normal',
            'form_context' => 'editar_usuario',
        ]);

        $response->assertRedirect(route('panel.usuarios', ['editar_usuario_id' => $usuarioId]));
        $response->assertSessionHasErrors('fecha_ultimo_mantenimiento_base');
    }

    public function test_actualizar_usuario_normaliza_serial_a_mayusculas_y_recorta_espacios(): void
    {
        $this->actingAs($this->makeLegacyUser(100421, 'Admin Serial Editar', 'serial-editar@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Serial Editar',
            'codigo_activo' => 991247,
            'serial_equipo' => 'SER-EDITAR-OLD',
            'tipo_equipo' => 'nuevo',
            'fecha_ultimo_mantenimiento_base' => null,
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => $usuarioId,
            'nombre' => 'Usuario Serial Editar',
            'codigo_activo' => 991247,
            'serial_equipo' => '  System Serial Number9  ',
            'tipo_equipo' => 'nuevo',
            'form_context' => 'editar_usuario',
        ]);

        $response->assertRedirect(route('panel.usuarios', [
            'area_id' => 0,
            'q_usuarios' => '',
        ]));

        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'serial_equipo' => 'SYSTEM SERIAL NUMBER9',
        ]);
    }

    public function test_lista_de_usuarios_no_muestra_fecha_base_en_tabla(): void
    {
        $this->actingAs($this->makeLegacyUser(10043, 'Admin Lista', 'lista@example.com', 'admin'));

        DB::table('usuarios')->insert([
            'nombre' => 'Usuario Fecha Base Lista',
            'codigo_activo' => 991238,
            'serial_equipo' => 'SER-LISTA-001',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-06-15',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get(route('panel.usuarios', ['q_usuarios' => 'Fecha Base Lista']));

        $response->assertOk();
        $response->assertSee('Usuario Fecha Base Lista');
        $response->assertSee('991238');
        $response->assertSee('SER-LISTA-001');

        $html = $response->getContent();
        $inicioTabla = strpos($html, 'id="usuarios-listado"');
        $this->assertNotFalse($inicioTabla);
        $htmlTabla = substr($html, $inicioTabla);

        $this->assertStringNotContainsString('Fecha de &uacute;ltimo mantenimiento', $htmlTabla);
        $this->assertStringNotContainsString('15/06/2026', $htmlTabla);
    }

    public function test_lista_de_usuarios_muestra_seriales_normalizados_y_preserva_no_disponible(): void
    {
        $this->actingAs($this->makeLegacyUser(100431, 'Admin Lista Serial', 'lista-serial@example.com', 'admin'));

        DB::table('usuarios')->insert([
            [
                'nombre' => 'Usuario Serial Visible',
                'codigo_activo' => 991248,
                'serial_equipo' => 'System Serial Number10',
                'tipo_equipo' => 'normal',
                'area_id' => null,
                'estado_usuario' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nombre' => 'Usuario Sin Serial Visible',
                'codigo_activo' => 991249,
                'serial_equipo' => 'No disponible',
                'tipo_equipo' => 'normal',
                'area_id' => null,
                'estado_usuario' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->get(route('panel.usuarios', [
            'q_usuarios' => 'Usuario Serial Visible',
        ]));

        $response->assertOk();
        $response->assertSee('SYSTEM SERIAL NUMBER10', false);
        $response->assertDontSee('System Serial Number10', false);

        $responseEspecial = $this->get(route('panel.usuarios', [
            'q_usuarios' => 'Usuario Sin Serial Visible',
        ]));

        $responseEspecial->assertOk();
        $responseEspecial->assertSee('No disponible', false);
        $responseEspecial->assertDontSee('NO DISPONIBLE', false);
    }

    public function test_comando_dry_run_de_seriales_reporta_cambios_sin_modificar_datos(): void
    {
        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Dry Run Serial',
            'codigo_activo' => 991250,
            'serial_equipo' => 'System Serial Number11',
            'tipo_equipo' => 'normal',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('usuarios:normalizar-seriales', ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] #' . $usuarioId . ' "System Serial Number11" => "SYSTEM SERIAL NUMBER11"')
            ->expectsOutputToContain('Cambios detectados:')
            ->assertExitCode(0);

        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'serial_equipo' => 'System Serial Number11',
        ]);
    }

    public function test_editar_usuario_sin_enviar_fecha_base_no_borra_la_existente(): void
    {
        $this->actingAs($this->makeLegacyUser(10044, 'Admin Preservar', 'preservar@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Preserva Fecha',
            'codigo_activo' => 991239,
            'serial_equipo' => 'SER-PRESERVA-001',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-05-10',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => $usuarioId,
            'nombre' => 'Usuario Preserva Fecha Editado',
            'codigo_activo' => 991239,
            'serial_equipo' => 'SER-PRESERVA-001',
            'tipo_equipo' => 'normal',
            'form_context' => 'editar_usuario',
        ])->assertRedirect();

        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'nombre' => 'Usuario Preserva Fecha Editado',
            'fecha_ultimo_mantenimiento_base' => '2026-05-10',
            'tipo_equipo' => 'normal',
        ]);
    }

    public function test_editar_usuario_carga_ultima_fecha_resumen_si_no_tiene_fecha_base(): void
    {
        $this->actingAs($this->makeLegacyUser(10045, 'Admin Fecha Editar', 'fecha-editar@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Fecha Resumen',
            'codigo_activo' => 991240,
            'serial_equipo' => 'SER-RESUMEN-EDIT',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => null,
            'ultima_fecha_mantenimiento' => '2026-04-12',
            'ultima_fecha_ejecucion' => '2026-04-12',
            'proxima_fecha_mantenimiento' => '2026-10-12',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get(route('panel.usuarios', ['editar_usuario_id' => $usuarioId]));

        $response->assertOk();
        $response->assertSee('type="hidden"', false);
        $response->assertSee('id="fecha_ultimo_mantenimiento_base_editar"', false);
        $response->assertSee('name="fecha_ultimo_mantenimiento_base"', false);
        $response->assertSee('value="2026-04-12"', false);
        $response->assertSee('data-user-last-maintenance-input', false);
        $response->assertSee('data-maintenance-date-trigger', false);
        $response->assertSee('data-maintenance-date-picker', false);
    }

    public function test_editar_usuario_muestra_ultima_fecha_resumen_aunque_exista_fecha_base_anterior(): void
    {
        $this->actingAs($this->makeLegacyUser(100451, 'Admin Fecha Vigente', 'fecha-vigente@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Fecha Vigente',
            'codigo_activo' => 991245,
            'serial_equipo' => 'SER-FECHA-VIGENTE',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-02-10',
            'ultima_fecha_mantenimiento' => '2026-08-27',
            'ultima_fecha_ejecucion' => '2026-08-27',
            'proxima_fecha_mantenimiento' => '2027-03-01',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get(route('panel.usuarios', ['editar_usuario_id' => $usuarioId]));

        $response->assertOk();
        $response->assertSee('id="fecha_ultimo_mantenimiento_base_editar"', false);
        $response->assertSee('value="2026-08-27"', false);
    }

    public function test_guardar_ultima_fecha_mostrada_no_sobrescribe_fecha_base_anterior(): void
    {
        $this->actingAs($this->makeLegacyUser(100452, 'Admin Conserva Base', 'conserva-base@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Conserva Base',
            'codigo_activo' => 991246,
            'serial_equipo' => 'SER-CONSERVA-BASE',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-02-10',
            'ultima_fecha_mantenimiento' => '2026-08-27',
            'ultima_fecha_ejecucion' => '2026-08-27',
            'proxima_fecha_mantenimiento' => '2027-03-01',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioId,
            'fecha_programada' => '2026-08-27',
            'hora_programada' => null,
            'estado' => 'realizado',
            'fecha_ejecucion' => '2026-08-27',
            'tecnico_responsable' => 'Tecnico Fecha Vigente',
            'observaciones' => 'Mantenimiento historico vigente.',
            'evidencia_pdf' => null,
            'created_at' => now()->subMonth(),
            'updated_at' => now()->subMonth(),
        ]);

        $this->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => $usuarioId,
            'nombre' => 'Usuario Conserva Base Editado',
            'codigo_activo' => 991246,
            'serial_equipo' => 'SER-CONSERVA-BASE',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-08-27',
            'form_context' => 'editar_usuario',
        ])->assertRedirect();

        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'nombre' => 'Usuario Conserva Base Editado',
            'fecha_ultimo_mantenimiento_base' => '2026-02-10',
            'ultima_fecha_mantenimiento' => '2026-08-27',
        ]);
    }

    public function test_guardar_fecha_de_respaldo_sin_cambio_no_migra_fecha_base_automaticamente(): void
    {
        $this->actingAs($this->makeLegacyUser(10046, 'Admin No Migra', 'no-migra@example.com', 'admin'));

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario No Migra Base',
            'codigo_activo' => 991241,
            'serial_equipo' => 'SER-NO-MIGRA',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => null,
            'ultima_fecha_mantenimiento' => '2026-03-20',
            'ultima_fecha_ejecucion' => '2026-03-20',
            'proxima_fecha_mantenimiento' => '2026-09-21',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioId,
            'fecha_programada' => '2026-03-20',
            'hora_programada' => null,
            'estado' => 'realizado',
            'fecha_ejecucion' => '2026-03-20',
            'tecnico_responsable' => 'Tecnico Base',
            'observaciones' => 'Mantenimiento real de respaldo.',
            'evidencia_pdf' => null,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $this->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => $usuarioId,
            'nombre' => 'Usuario No Migra Base Editado',
            'codigo_activo' => 991241,
            'serial_equipo' => 'SER-NO-MIGRA',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-03-20',
            'form_context' => 'editar_usuario',
        ])->assertRedirect();

        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'nombre' => 'Usuario No Migra Base Editado',
            'fecha_ultimo_mantenimiento_base' => null,
            'ultima_fecha_mantenimiento' => '2026-03-20',
        ]);
    }

    public function test_cambiar_fecha_de_ultimo_mantenimiento_en_edicion_persiste_fecha_base(): void
    {
        $this->actingAs($this->makeLegacyUser(10047, 'Admin Cambia Fecha', 'cambia-fecha@example.com', 'admin'));

        $periodo = app(SemestreService::class)->actual();

        $usuarioId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario Cambia Fecha',
            'codigo_activo' => 991242,
            'serial_equipo' => 'SER-CAMBIA-FECHA',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => null,
            'ultima_fecha_mantenimiento' => '2026-03-20',
            'ultima_fecha_ejecucion' => '2026-03-20',
            'proxima_fecha_mantenimiento' => '2026-09-21',
            'area_id' => null,
            'estado_usuario' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $realizadoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => '2026-03-20',
            'hora_programada' => null,
            'estado' => 'realizado',
            'fecha_ejecucion' => '2026-03-20',
            'tecnico_responsable' => 'Tecnico Base',
            'observaciones' => 'Cargado desde cronograma 2026 (E=ejecutado).',
            'evidencia_pdf' => null,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioId,
            'fecha_programada' => '2026-09-21',
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Generado automaticamente desde la sincronizacion del modulo Proximos.',
            'evidencia_pdf' => null,
            'created_at' => now()->subMonths(3),
            'updated_at' => now()->subMonths(3),
        ]);

        $mantenimientosAntes = DB::table('mantenimientos')->where('usuario_id', $usuarioId)->count();

        $this->post(route('panel.usuarios.actualizar'), [
            'usuario_id' => $usuarioId,
            'nombre' => 'Usuario Cambia Fecha',
            'codigo_activo' => 991242,
            'serial_equipo' => 'SER-CAMBIA-FECHA',
            'tipo_equipo' => 'normal',
            'fecha_ultimo_mantenimiento_base' => '2026-02-10',
            'form_context' => 'editar_usuario',
        ])->assertRedirect();

        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'fecha_ultimo_mantenimiento_base' => '2026-02-10',
        ]);
        $this->assertSame($mantenimientosAntes, DB::table('mantenimientos')->where('usuario_id', $usuarioId)->count());

        $usuarioActualizado = DB::table('usuarios')
            ->select('ultima_fecha_mantenimiento', 'proxima_fecha_mantenimiento')
            ->where('id', $usuarioId)
            ->first();

        $esperada = app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)
            ->fechaProximaDesde(
                '2026-02-10',
                app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->cicloMantenimientoMeses()
            );

        $this->assertSame('2026-02-10', (string) ($usuarioActualizado->ultima_fecha_mantenimiento ?? ''));
        $this->assertSame($esperada, (string) ($usuarioActualizado->proxima_fecha_mantenimiento ?? ''));

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $realizadoId,
            'fecha_programada' => '2026-02-10',
            'fecha_ejecucion' => '2026-02-10',
            'estado' => 'realizado',
        ]);

        $proximos = app(MantenimientoRepository::class)->listarProximosPorPeriodo(10, 0, 'Usuario Cambia Fecha', $periodo);
        $fila = collect($proximos)->firstWhere('usuario_id', $usuarioId);

        $this->assertIsArray($fila);
        $this->assertSame('2026-02-10', (string) ($fila['ultima_fecha_programada'] ?? ''));
        $this->assertSame($esperada, (string) ($fila['proxima_fecha_programada'] ?? ''));
    }

    public function test_permite_programar_mantenimiento_en_fecha_pasada_habil(): void
    {
        $this->actingAs($this->makeLegacyUser(1005, 'Admin Fecha', 'fecha@example.com', 'admin'));

        $fechaPasada = now()->subWeekday()->format('Y-m-d');

        $periodicidadService = Mockery::mock(\App\Services\Legacy\PeriodicidadMantenimientoService::class);
        $periodicidadService->shouldReceive('esDiaHabil')
            ->once()
            ->with($fechaPasada)
            ->andReturnTrue();
        $this->instance(\App\Services\Legacy\PeriodicidadMantenimientoService::class, $periodicidadService);

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('programarDesdeProximos')
            ->once()
            ->withArgs(static fn (int $mantenimientoId, string $fechaProgramada, ?int $usuarioSistemaId, ?string $ip): bool => $mantenimientoId === 123
                && $fechaProgramada === $fechaPasada
                && $usuarioSistemaId === 1005
                && $ip !== null)
            ->andReturn(['ok' => true, 'mensaje' => 'Mantenimiento programado correctamente.']);
        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => 123,
            'fecha_programada' => $fechaPasada,
            'q_proximos' => 'Filtro',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => 'Filtro',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message', 'Mantenimiento programado correctamente.');
    }

    public function test_permite_programar_mantenimiento_en_fecha_actual_habil(): void
    {
        $this->actingAs($this->makeLegacyUser(10050, 'Admin Fecha Actual', 'fecha-actual@example.com', 'admin'));

        $fechaActual = now()->format('Y-m-d');

        $periodicidadService = Mockery::mock(\App\Services\Legacy\PeriodicidadMantenimientoService::class);
        $periodicidadService->shouldReceive('esDiaHabil')
            ->once()
            ->with($fechaActual)
            ->andReturnTrue();
        $this->instance(\App\Services\Legacy\PeriodicidadMantenimientoService::class, $periodicidadService);

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('programarDesdeProximos')
            ->once()
            ->withArgs(static fn (int $mantenimientoId, string $fechaProgramada, ?int $usuarioSistemaId, ?string $ip): bool => $mantenimientoId === 124
                && $fechaProgramada === $fechaActual
                && $usuarioSistemaId === 10050
                && $ip !== null)
            ->andReturn(['ok' => true, 'mensaje' => 'Mantenimiento programado correctamente.']);
        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => 124,
            'fecha_programada' => $fechaActual,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => '',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message', 'Mantenimiento programado correctamente.');
    }

    public function test_permite_programar_mantenimiento_en_fecha_futura_habil(): void
    {
        $this->actingAs($this->makeLegacyUser(10053, 'Admin Fecha Futura', 'fecha-futura-valida@example.com', 'admin'));

        $fechaFutura = now()->addWeekday()->format('Y-m-d');

        $periodicidadService = Mockery::mock(\App\Services\Legacy\PeriodicidadMantenimientoService::class);
        $periodicidadService->shouldReceive('esDiaHabil')
            ->once()
            ->with($fechaFutura)
            ->andReturnTrue();
        $this->instance(\App\Services\Legacy\PeriodicidadMantenimientoService::class, $periodicidadService);

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('programarDesdeProximos')
            ->once()
            ->withArgs(static fn (int $mantenimientoId, string $fechaProgramada, ?int $usuarioSistemaId, ?string $ip): bool => $mantenimientoId === 125
                && $fechaProgramada === $fechaFutura
                && $usuarioSistemaId === 10053
                && $ip !== null)
            ->andReturn(['ok' => true, 'mensaje' => 'Mantenimiento programado correctamente.']);
        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => 125,
            'fecha_programada' => $fechaFutura,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => '',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message', 'Mantenimiento programado correctamente.');
    }

    public function test_no_permite_programar_mantenimiento_en_fin_de_semana(): void
    {
        $this->actingAs($this->makeLegacyUser(10051, 'Admin Fecha Futura', 'fecha-futura@example.com', 'admin'));

        $fechaFutura = \Illuminate\Support\Carbon::today()->next('Saturday')->format('Y-m-d');

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldNotReceive('programarDesdeProximos');

        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => 123,
            'fecha_programada' => $fechaFutura,
            'q_proximos' => 'Filtro',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => 'Filtro',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_error', 'La fecha programada debe ser un dia habil.');
    }

    public function test_no_permite_programar_mantenimiento_en_festivo(): void
    {
        $this->actingAs($this->makeLegacyUser(10052, 'Admin Festivo', 'festivo@example.com', 'admin'));

        $fechaFestiva = now()->next(\Illuminate\Support\Carbon::SATURDAY)->format('Y-m-d');

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldNotReceive('programarDesdeProximos');
        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => 123,
            'fecha_programada' => $fechaFestiva,
            'q_proximos' => 'Filtro',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => 'Filtro',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_error', 'La fecha programada debe ser un dia habil.');
    }

    public function test_permite_marcar_como_hecho_con_fecha_pasada(): void
    {
        $this->actingAs($this->makeLegacyUser(1008, 'Admin Hecho Fecha', 'hecho-fecha@example.com', 'admin'));
        Storage::fake('public');

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaPasada = now()->subDay()->format('Y-m-d');

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Fecha Pasada',
            'codigo_activo' => 729002,
            'serial_equipo' => 'SER-HECHO-PAST',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => $fechaProgramada,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Programado de prueba con fecha pasada.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $tecnicoId = DB::table('tecnicos')->insertGetId([
            'nombre' => 'Tecnico Fecha Pasada',
            'estado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_ejecucion' => $fechaPasada,
            'tecnico_id' => $tecnicoId,
            'observaciones' => 'Debe guardarse con fecha histórica.',
            'constancia_pdf' => UploadedFile::fake()->create('constancia.pdf', 120, 'application/pdf'),
            'q_programados' => 'Usuario Fecha Pasada',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Usuario Fecha Pasada',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaPasada,
        ]);
    }

    public function test_no_permite_marcar_como_hecho_con_fecha_futura(): void
    {
        $this->actingAs($this->makeLegacyUser(10081, 'Admin Hecho Fin', 'hecho-fin@example.com', 'admin'));
        Storage::fake('public');

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaFutura = now()->addDay()->format('Y-m-d');

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Hecho Fin',
            'codigo_activo' => 729003,
            'serial_equipo' => 'SER-HECHO-FIN',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => $fechaProgramada,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Programado de prueba con fin de semana.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldNotReceive('obtenerNombreTecnicoPorId');
        $repo->shouldNotReceive('obtenerMantenimientoPorId');
        $repo->shouldNotReceive('marcarProgramadoComoHechoYGenerarSiguiente');
        $this->instance(MantenimientoRepository::class, $repo);

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_ejecucion' => $fechaFutura,
            'tecnico_id' => 7,
            'observaciones' => 'No debe guardarse.',
            'constancia_pdf' => UploadedFile::fake()->create('constancia.pdf', 120, 'application/pdf'),
            'q_programados' => 'Usuario Hecho Fin',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Usuario Hecho Fin',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_error', 'La fecha de ejecucion no puede ser posterior a hoy.');
    }

    public function test_exige_confirmacion_si_la_ejecucion_es_anterior_a_la_programacion(): void
    {
        $this->actingAs($this->makeLegacyUser(10082, 'Admin Hecho Confirmacion', 'hecho-confirmacion@example.com', 'admin'));
        Storage::fake('public');

        $fechaProgramada = now()->addDay()->format('Y-m-d');
        $fechaEjecucion = now()->toDateString();

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Hecho Confirmacion',
            'codigo_activo' => 729004,
            'serial_equipo' => 'SER-HECHO-CONF',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => $fechaProgramada,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Programado para ejecutarse sin confirmacion extra.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $tecnicoId = DB::table('tecnicos')->insertGetId([
            'nombre' => 'Tecnico Confirmacion',
            'estado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_id' => $tecnicoId,
            'observaciones' => 'La fecha real es anterior y debe procesarse sin confirmacion extra.',
            'constancia_pdf' => $pdf = UploadedFile::fake()->create('constancia-confirmacion.pdf', 120, 'application/pdf'),
            'q_programados' => 'Usuario Hecho Confirmacion',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Usuario Hecho Confirmacion',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message');
        $response->assertSessionMissing('panel_error');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_responsable' => 'Tecnico Confirmacion',
            'observaciones' => 'La fecha real es anterior y debe procesarse sin confirmacion extra.',
            'evidencia_pdf' => 'constancias/' . $mantenimientoId . '/' . $pdf->hashName(),
        ]);

        Storage::disk('public')->assertExists('constancias/' . $mantenimientoId . '/' . $pdf->hashName());
    }

    public function test_busqueda_de_proximos_encuentra_area_caas(): void
    {
        $this->actingAs($this->makeLegacyUser(1007, 'Admin Proximos Area', 'proximos-area@example.com', 'admin'));

        $periodo = app(SemestreService::class)->actual();
        $anio = (int) $periodo['anio'];
        $semestre = (int) $periodo['semestre'];

        if ($semestre === 2) {
            $fechaEjecucion = sprintf('%04d-01-15', $anio);
            $fechaEsperada = sprintf('%04d-07-15', $anio);
        } else {
            $fechaEjecucion = sprintf('%04d-07-15', $anio - 1);
            $fechaEsperada = sprintf('%04d-01-15', $anio);
        }

        DB::table('areas')->updateOrInsert(
            ['nombre' => 'CAAS'],
            [
                'estado' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $areaId = (int) DB::table('areas')->where('nombre', 'CAAS')->value('id');

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => $areaId,
            'nombre' => 'Usuario Proximos CAAS',
            'codigo_activo' => 992001,
            'serial_equipo' => 'SER-PROX-CAAS',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => $fechaEjecucion,
            'ultima_fecha_mantenimiento' => $fechaEjecucion,
            'proxima_fecha_mantenimiento' => $fechaEsperada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'realizado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        DB::table('mantenimientos')->insert([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaEjecucion,
            'hora_programada' => null,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_responsable' => 'Tecnico Base',
            'observaciones' => 'Mantenimiento previo de prueba.',
            'evidencia_pdf' => null,
            'created_at' => now()->subMonths(6),
            'updated_at' => now()->subMonths(6),
        ]);

        $resultados = app(MantenimientoRepository::class)->listarProximosPorPeriodo(10, 0, 'CAAS', $periodo);

        $this->assertNotEmpty($resultados);
        $this->assertTrue(collect($resultados)->contains(static function (array $fila): bool {
            return ($fila['area_nombre'] ?? '') === 'CAAS' && ($fila['nombre'] ?? '') === 'Usuario Proximos CAAS';
        }));
    }

    public function test_programar_desde_proximos_registra_evento_y_conserva_observacion_humana(): void
    {
        $this->actingAs($this->makeLegacyUser(2001, 'Admin Proximos Evento', 'proximos-evento@example.com', 'admin'));
        $fechaProgramada = app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)
            ->siguienteDiaHabil(now()->addDay()->format('Y-m-d'))
            ?? now()->addWeekdays(2)->format('Y-m-d');

        DB::table('usuarios_sistema')->insert([
            'id' => 2001,
            'nombre' => 'Admin Proximos Evento',
            'correo' => 'proximos-evento@example.com',
            'password_hash' => 'hashed-password',
            'rol' => 'admin',
            'estado' => 1,
            'ultimo_acceso' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Programar Desde Proximos',
            'codigo_activo' => 881001,
            'serial_equipo' => 'SER-PROX-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $observacionHumana = 'Cliente solicito programacion para el siguiente ciclo.';
        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => $observacionHumana,
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '10.20.30.40',
        ])->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_programada' => $fechaProgramada,
            'q_proximos' => 'Usuario Programar Desde Proximos',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => 'Usuario Programar Desde Proximos',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message', 'Mantenimiento programado correctamente.');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'usuario_id' => $usuarioId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
            'observaciones' => $observacionHumana,
        ]);

        $evento = DB::table('mantenimiento_eventos')
            ->where('mantenimiento_id', $mantenimientoId)
            ->where('tipo_evento', 'programado')
            ->first();

        $this->assertNotNull($evento);
        $this->assertSame('programado', (string) ($evento->tipo_evento ?? ''));
        $this->assertSame('10.20.30.40', (string) ($evento->ip ?? ''));
        $this->assertSame(2001, (int) ($evento->usuario_sistema_id ?? 0));

        $datosAntes = json_decode((string) ($evento->datos_antes ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $datosDespues = json_decode((string) ($evento->datos_despues ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('pendiente', (string) ($datosAntes['estado'] ?? ''));
        $this->assertSame($fechaProgramada, (string) ($datosDespues['fecha_programada'] ?? ''));
        $this->assertSame($observacionHumana, (string) ($datosAntes['observaciones'] ?? ''));
        $this->assertSame($observacionHumana, (string) ($datosDespues['observaciones'] ?? ''));
    }

    public function test_programar_desde_proximos_con_observacion_cerca_del_limite_no_la_altera(): void
    {
        $this->actingAs($this->makeLegacyUser(2002, 'Admin Proximos Limite', 'proximos-limite@example.com', 'admin'));
        $fechaProgramada = app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)
            ->siguienteDiaHabil(now()->addDay()->format('Y-m-d'))
            ?? now()->addWeekdays(2)->format('Y-m-d');

        DB::table('usuarios_sistema')->insert([
            'id' => 2002,
            'nombre' => 'Admin Proximos Limite',
            'correo' => 'proximos-limite@example.com',
            'password_hash' => 'hashed-password',
            'rol' => 'admin',
            'estado' => 1,
            'ultimo_acceso' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Programar Limite',
            'codigo_activo' => 881002,
            'serial_equipo' => 'SER-PROX-002',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $observacionHumana = 'Cliente solicito programacion. ' . str_repeat('A', 460);
        $this->assertLessThanOrEqual(500, strlen($observacionHumana));

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => $observacionHumana,
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '10.20.30.41',
        ])->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_programada' => $fechaProgramada,
            'q_proximos' => 'Usuario Programar Limite',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => 'Usuario Programar Limite',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message', 'Mantenimiento programado correctamente.');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'programado',
            'fecha_programada' => $fechaProgramada,
            'observaciones' => $observacionHumana,
        ]);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'programado',
            'ip' => '10.20.30.41',
            'usuario_sistema_id' => 2002,
        ]);
    }

    public function test_programar_desde_proximos_revierte_todo_si_falla_el_evento(): void
    {
        $this->actingAs($this->makeLegacyUser(2003, 'Admin Proximos Rollback', 'proximos-rollback@example.com', 'admin'));
        $fechaProgramada = app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)
            ->siguienteDiaHabil(now()->addDay()->format('Y-m-d'))
            ?? now()->addWeekdays(2)->format('Y-m-d');

        DB::table('usuarios_sistema')->insert([
            'id' => 2003,
            'nombre' => 'Admin Proximos Rollback',
            'correo' => 'proximos-rollback@example.com',
            'password_hash' => 'hashed-password',
            'rol' => 'admin',
            'estado' => 1,
            'ultimo_acceso' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Programar Rollback',
            'codigo_activo' => 881003,
            'serial_equipo' => 'SER-PROX-003',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => null,
            'ultima_fecha_mantenimiento' => null,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'pendiente',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subMonth(),
            'updated_at' => now(),
        ]);

        $observacionHumana = 'Cliente solicito programacion con posible fallo.';
        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'pendiente',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => $observacionHumana,
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $eventoRepo = Mockery::mock(MantenimientoEventoRepository::class);
        $eventoRepo->shouldReceive('registrarEvento')
            ->once()
            ->andThrow(new \RuntimeException('Fallo intencional del evento.'));
        $this->instance(MantenimientoEventoRepository::class, $eventoRepo);

        $response = $this->post(route('panel.proximos.programar'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_programada' => $fechaProgramada,
            'q_proximos' => 'Usuario Programar Rollback',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.proximos', [
            'q_proximos' => 'Usuario Programar Rollback',
            'proximos_pagina' => 1,
            'proximos_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_error', 'No fue posible programar el mantenimiento.');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'pendiente',
            'fecha_programada' => $fechaProgramada,
            'observaciones' => $observacionHumana,
        ]);
        $this->assertDatabaseMissing('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'programado',
        ]);
    }

    public function test_marcar_como_hecho_desde_programados_registra_evento_y_conserva_observacion_humana(): void
    {
        $this->actingAs($this->makeLegacyUser(1006, 'Admin Hechos', 'hechos@example.com', 'admin'));
        Storage::fake('public');

        DB::table('usuarios_sistema')->insert([
            'id' => 1006,
            'nombre' => 'Admin Hechos',
            'correo' => 'hechos@example.com',
            'password_hash' => 'hashed-password',
            'rol' => 'admin',
            'estado' => 1,
            'ultimo_acceso' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaEjecucion = now()->toDateString();
        $fechaEjecucionAnterior = \Illuminate\Support\Carbon::parse($fechaEjecucion)->subMonthsNoOverflow(6)->format('Y-m-d');

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Maria Paula Montano Hechos',
            'codigo_activo' => 729001,
            'serial_equipo' => 'SER-HECHO-001',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => $fechaEjecucionAnterior,
            'ultima_fecha_mantenimiento' => $fechaEjecucionAnterior,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $mantenimientoAnteriorId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaEjecucionAnterior,
            'hora_programada' => null,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucionAnterior,
            'tecnico_responsable' => 'Tecnico Anterior',
            'observaciones' => 'Mantenimiento historico anterior.',
            'evidencia_pdf' => null,
            'created_at' => now()->subMonths(6),
            'updated_at' => now()->subMonths(6),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Programado de prueba para hechos.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '10.20.30.42',
        ])->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_ejecucion' => $fechaEjecucion,
            'observaciones' => 'Cliente confirmó disponibilidad.',
            'constancia_pdf' => $pdf = UploadedFile::fake()->create('constancia.pdf', 120, 'application/pdf'),
            'q_programados' => 'Maria Paula',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Maria Paula',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));
        $respuestaEsperada = 'Mantenimiento marcado como hecho. Se registro la ejecucion y se genero el siguiente mantenimiento a ' . app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->etiquetaMeses(
            app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->cicloMantenimientoMeses()
        ) . '.';

        $response->assertSessionHas('panel_message', $respuestaEsperada);
        $response->assertSessionMissing('panel_error');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_responsable' => null,
            'observaciones' => 'Cliente confirmó disponibilidad.',
            'evidencia_pdf' => 'constancias/' . $mantenimientoId . '/' . $pdf->hashName(),
        ]);
        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoAnteriorId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucionAnterior,
            'tecnico_responsable' => 'Tecnico Anterior',
        ]);
        $this->assertDatabaseHas('usuarios', [
            'id' => $usuarioId,
            'ultima_fecha_ejecucion' => $fechaEjecucion,
            'ultima_fecha_mantenimiento' => $fechaEjecucion,
        ]);

        $evento = DB::table('mantenimiento_eventos')
            ->where('mantenimiento_id', $mantenimientoId)
            ->where('tipo_evento', 'realizado')
            ->first();

        $this->assertNotNull($evento);
        $this->assertSame(1006, (int) ($evento->usuario_sistema_id ?? 0));
        $this->assertSame('10.20.30.42', (string) ($evento->ip ?? ''));
        $this->assertSame('realizado', (string) ($evento->tipo_evento ?? ''));
        $this->assertSame('Se marco el mantenimiento como ejecutado desde Programados sin modificar las observaciones manuales.', (string) ($evento->descripcion ?? ''));

        $datosAntes = json_decode((string) ($evento->datos_antes ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $datosDespues = json_decode((string) ($evento->datos_despues ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('programado', (string) ($datosAntes['estado'] ?? ''));
        $this->assertSame($fechaProgramada, (string) ($datosAntes['fecha_programada'] ?? ''));
        $this->assertSame('Programado de prueba para hechos.', (string) ($datosAntes['observaciones'] ?? ''));
        $this->assertSame('realizado', (string) ($datosDespues['estado'] ?? ''));
        $this->assertSame($fechaEjecucion, (string) ($datosDespues['fecha_ejecucion'] ?? ''));
        $this->assertNull($datosDespues['tecnico_responsable'] ?? null);
        $this->assertSame('Cliente confirmó disponibilidad.', (string) ($datosDespues['observaciones'] ?? ''));
        $this->assertSame('constancias/' . $mantenimientoId . '/' . $pdf->hashName(), (string) ($datosDespues['evidencia_pdf'] ?? ''));

        $pendienteAutomatico = DB::table('mantenimientos')
            ->where('usuario_id', $usuarioId)
            ->where('estado', 'pendiente')
            ->whereNull('observaciones')
            ->whereExists(function ($query) { $query->selectRaw('1')->from('mantenimiento_eventos as e')->whereColumn('e.mantenimiento_id', 'mantenimientos.id')->where('e.tipo_evento', 'creado_automaticamente'); })
            ->first();

        $this->assertNotNull($pendienteAutomatico);
        Storage::disk('public')->assertExists('constancias/' . $mantenimientoId . '/' . $pdf->hashName());

        $hechos = $this->get(route('panel.hechos', [
            'anio' => (int) $periodo['anio'],
            'semestre' => (int) $periodo['semestre'],
            'q_realizados' => 'Maria Paula',
        ]));

        $hechos->assertOk();
        $hechos->assertSee('Maria Paula Montano Hechos');
    }

    public function test_marcar_como_hecho_desde_programados_con_observacion_cerca_del_limite_no_la_altera(): void
    {
        $this->actingAs($this->makeLegacyUser(10061, 'Admin Hechos Limite', 'hechos-limite@example.com', 'admin'));
        Storage::fake('public');

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaEjecucion = now()->toDateString();

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Hechos Limite',
            'codigo_activo' => 729061,
            'serial_equipo' => 'SER-HECHO-LIMITE',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => $fechaEjecucion,
            'ultima_fecha_mantenimiento' => $fechaProgramada,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $observacionesHumana = 'Observacion humana de prueba: ' . str_repeat('B', 470);
        $this->assertLessThanOrEqual(500, strlen($observacionesHumana));

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => $observacionesHumana,
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $tecnicoId = DB::table('tecnicos')->insertGetId([
            'nombre' => 'Tecnico Hechos Limite',
            'estado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_id' => $tecnicoId,
            'observaciones' => $observacionesHumana,
            'constancia_pdf' => $pdf = UploadedFile::fake()->create('constancia-limite.pdf', 120, 'application/pdf'),
            'q_programados' => 'Usuario Hechos Limite',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Usuario Hechos Limite',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_message');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'realizado',
            'fecha_ejecucion' => $fechaEjecucion,
            'observaciones' => $observacionesHumana,
        ]);
        $this->assertDatabaseMissing('mantenimientos', [
            'id' => $mantenimientoId,
            'observaciones' => $observacionesHumana . ' | Hecho desde modulo Programados.',
        ]);
        $this->assertDatabaseHas('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'realizado',
        ]);
        Storage::disk('public')->assertExists('constancias/' . $mantenimientoId . '/' . $pdf->hashName());
    }

    public function test_marcar_como_hecho_desde_programados_revierte_todo_si_falla_el_evento(): void
    {
        $this->actingAs($this->makeLegacyUser(10062, 'Admin Hechos Rollback', 'hechos-rollback@example.com', 'admin'));
        Storage::fake('public');

        $periodo = app(SemestreService::class)->actual();
        $fechaProgramada = \Illuminate\Support\Carbon::parse((string) $periodo['inicio'])->addDays(40)->format('Y-m-d');
        $fechaEjecucion = now()->toDateString();

        $usuarioId = DB::table('usuarios')->insertGetId([
            'area_id' => null,
            'nombre' => 'Usuario Hechos Rollback',
            'codigo_activo' => 729062,
            'serial_equipo' => 'SER-HECHO-ROLLBACK',
            'tipo_equipo' => 'normal',
            'estado_usuario' => 1,
            'ultima_fecha_ejecucion' => $fechaEjecucion,
            'ultima_fecha_mantenimiento' => $fechaProgramada,
            'proxima_fecha_mantenimiento' => $fechaProgramada,
            'ultimo_mantenimiento_id' => null,
            'ultimo_mantenimiento_estado' => 'programado',
            'mantenimiento_resumen_actualizado_at' => now(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $mantenimientoId = DB::table('mantenimientos')->insertGetId([
            'usuario_id' => $usuarioId,
            'fecha_programada' => $fechaProgramada,
            'hora_programada' => null,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'tecnico_responsable' => null,
            'observaciones' => 'Observacion rollback de prueba.',
            'evidencia_pdf' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $tecnicoId = DB::table('tecnicos')->insertGetId([
            'nombre' => 'Tecnico Hechos Rollback',
            'estado' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventoRepo = Mockery::mock(MantenimientoEventoRepository::class);
        $eventoRepo->shouldReceive('registrarEvento')
            ->once()
            ->andThrow(new \RuntimeException('Fallo intencional del evento realizado.'));
        $this->instance(MantenimientoEventoRepository::class, $eventoRepo);

        $response = $this->post(route('panel.programados.hecho'), [
            'mantenimiento_id' => $mantenimientoId,
            'fecha_ejecucion' => $fechaEjecucion,
            'tecnico_id' => $tecnicoId,
            'observaciones' => 'Observacion rollback de prueba.',
            'constancia_pdf' => $pdf = UploadedFile::fake()->create('constancia-rollback.pdf', 120, 'application/pdf'),
            'q_programados' => 'Usuario Hechos Rollback',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]);

        $response->assertRedirect(route('panel.programados', [
            'q_programados' => 'Usuario Hechos Rollback',
            'programados_pagina' => 1,
            'programados_por_pagina' => 10,
        ]));
        $response->assertSessionHas('panel_error', 'No fue posible marcar como hecho.');

        $this->assertDatabaseHas('mantenimientos', [
            'id' => $mantenimientoId,
            'estado' => 'programado',
            'fecha_ejecucion' => null,
            'observaciones' => 'Observacion rollback de prueba.',
        ]);
        $this->assertDatabaseMissing('mantenimiento_eventos', [
            'mantenimiento_id' => $mantenimientoId,
            'tipo_evento' => 'realizado',
        ]);
        Storage::disk('public')->assertMissing('constancias/' . $mantenimientoId . '/' . $pdf->hashName());
    }

    private function makeLegacyUser(int $id, string $nombre, string $correo, string $rol): User
    {
        $user = new User();
        $user->setRawAttributes([
            'id' => $id,
            'nombre' => $nombre,
            'correo' => $correo,
            'rol' => $rol,
            'estado' => 1,
            'password_hash' => 'hashed-password',
        ], true);
        $user->exists = true;

        return $user;
    }
}
