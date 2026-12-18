<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Legacy\MantenimientoRepository;
use App\Services\Legacy\ReversionEstadoMantenimientoService;
use App\Services\Legacy\UsuarioRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EvidencePreservationTest extends TestCase
{
    public function test_two_uploads_with_the_same_name_keep_independent_contents(): void
    {
        DB::shouldReceive('connection')->never();
        $user = new User();
        $user->setRawAttributes(['id' => 999991, 'nombre' => 'Admin PDF',
            'correo' => 'pdf@example.com', 'rol' => 'admin', 'estado' => 1], true);
        $user->exists = true;
        $this->actingAs($user);
        $disk = Storage::fake('public');
        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('obtenerMantenimientoPorId')->with(123)->andReturn(['id' => 123]);
        $repo->shouldReceive('obtenerNombreTecnicoPorId')->with(7)->andReturn('Tecnico');
        $paths = [];
        $repo->shouldReceive('marcarProgramadoComoHechoDesdeProgramados')->twice()
            ->andReturnUsing(function ($id, $date, $technician, $note, $path) use (&$paths) {
                $paths[] = $path;
                return ['ok' => true];
            });
        $this->instance(MantenimientoRepository::class, $repo);
        foreach (['first', 'second'] as $content) {
            $this->post(route('panel.programados.hecho'), [
                'mantenimiento_id' => 123, 'tecnico_id' => 7, 'fecha_ejecucion' => '2026-08-04',
                'constancia_pdf' => UploadedFile::fake()->createWithContent('constancia.pdf', "%PDF-1.4\n" . $content),
            ])->assertSessionHas('panel_message');
        }
        $this->assertNotSame($paths[0], $paths[1]);
        $this->assertSame("%PDF-1.4\nfirst", $disk->get($paths[0]));
        $this->assertSame("%PDF-1.4\nsecond", $disk->get($paths[1]));
        $this->assertCount(2, $disk->allFiles('constancias/123'));
    }

    public static function outcomes(): array
    {
        $cases = [];
        foreach (['hecho', 'preview', 'gestionar'] as $flow) {
            foreach (['success', 'rejected', 'exception', 'storage-false', 'storage-exception', 'collision'] as $outcome) {
                $cases[$flow . '-' . $outcome] = [$flow, $outcome];
            }
        }

        return $cases;
    }

    #[DataProvider('outcomes')]
    public function test_preserves_existing_evidence(string $flow, string $outcome): void
    {
        // These HTTP tests must never connect to the application's database.
        DB::shouldReceive('connection')->never();
        $user = new User();
        $user->setRawAttributes(['id' => 999991, 'nombre' => 'Admin PDF',
            'correo' => 'pdf@example.com', 'rol' => 'admin', 'estado' => 1], true);
        $user->exists = true;
        $this->actingAs($user);
        $disk = Storage::fake('public');
        $directory = $flow === 'hecho' ? 'constancias/123' : 'constancias/gestion/805';
        $oldPath = $directory . '/constancia.pdf';
        $oldBytes = '%PDF-1.4 historical evidence unchanged';
        $disk->put($oldPath, $oldBytes);
        $pdf = UploadedFile::fake()->createWithContent('constancia.pdf', "%PDF-1.4\nnew evidence");
        $newPath = $directory . '/' . $pdf->hashName();
        $isStorageFailure = in_array($outcome, ['storage-false', 'storage-exception', 'collision'], true);
        if ($outcome === 'collision') {
            $disk->put($newPath, $oldBytes);
        } elseif ($isStorageFailure) {
            // Simulate a partial write before the adapter returns false or throws.
            $adapter = Mockery::mock($disk)->makePartial();
            $adapter->shouldReceive('putFileAs')->once()->andReturnUsing(
                function () use ($disk, $newPath, $outcome) {
                    $disk->put($newPath, 'partial');
                    if ($outcome === 'storage-exception') {
                        throw new \RuntimeException('Simulated storage failure');
                    }
                    return false;
                }
            );
            Storage::set('public', $adapter);
        }

        $capturedPath = null;
        $operation = function ($path) use (&$capturedPath, $outcome, $newPath, $disk) {
            $capturedPath = $path;
            $this->assertSame($newPath, $path);
            $this->assertSame("%PDF-1.4\nnew evidence", $disk->get($path));
            if ($outcome === 'exception') {
                throw new \RuntimeException('Simulated business failure');
            }
            return ['ok' => $outcome === 'success', 'mensaje' => 'PDF result'];
        };
        if ($flow === 'hecho') {
            $repo = Mockery::mock(MantenimientoRepository::class);
            $repo->shouldReceive('obtenerMantenimientoPorId')->with(123)->andReturn(['id' => 123]);
            $repo->shouldReceive('obtenerNombreTecnicoPorId')->with(7)->andReturn('Tecnico');
            if ($isStorageFailure) {
                $repo->shouldNotReceive('marcarProgramadoComoHechoDesdeProgramados');
            } else {
                $repo->shouldReceive('marcarProgramadoComoHechoDesdeProgramados')->once()
                    ->andReturnUsing(fn ($id, $date, $technician, $note, $path) => $operation($path));
            }
            $this->instance(MantenimientoRepository::class, $repo);
            $route = 'panel.programados.hecho';
        } else {
            $users = Mockery::mock(UsuarioRepository::class);
            $users->shouldReceive('resolverCodigoActivoPorBusqueda')->with('805')
                ->andReturn(['ok' => true, 'codigo_activo' => 805]);
            $this->instance(UsuarioRepository::class, $users);
            $service = Mockery::mock(ReversionEstadoMantenimientoService::class);
            if ($flow === 'preview') {
                $service->shouldReceive('previsualizarPorCodigoActivo')->once()
                    ->andReturn(['ok' => true, 'preview' => ['hash' => str_repeat('a', 64)]]);
            }
            if ($isStorageFailure) {
                $service->shouldNotReceive('ejecutarPorCodigoActivo');
            } else {
                $service->shouldReceive('ejecutarPorCodigoActivo')->once()
                    ->andReturnUsing(fn ($code, $state, $data) => $operation($data['constancia_pdf_path']));
            }
            $this->instance(ReversionEstadoMantenimientoService::class, $service);
            $route = $flow === 'preview' ? 'panel.configuracion.preview' : 'panel.configuracion.gestionar';
        }

        $response = $this->post(route($route), [
            'mantenimiento_id' => 123, 'tecnico_id' => 7,
            'fecha_ejecucion' => '2026-08-04', 'fecha_programada' => '2026-08-04',
            'constancia_pdf' => $pdf, 'observaciones' => 'Human comment',
            'busqueda_usuario' => '805', 'codigo_activo' => 805,
            'estado_destino' => 'ejecutado', 'motivo' => 'Controlled test',
            'preview_hash' => str_repeat('a', 64),
            'confirmar_cambio' => 1,
        ]);
        $response->assertRedirect();
        $response->assertSessionHas($outcome === 'success' ? 'panel_message' : 'panel_error');
        $this->assertSame($oldBytes, $disk->get($oldPath));
        if ($outcome === 'success') {
            $this->assertSame($newPath, $capturedPath);
            $disk->assertExists($newPath);
        } elseif ($outcome === 'collision') {
            $this->assertSame($oldBytes, $disk->get($newPath));
        } else {
            $this->assertSame([$oldPath], $disk->allFiles($directory));
        }
    }
}
