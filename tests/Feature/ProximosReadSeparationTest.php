<?php

namespace Tests\Feature;

use App\Services\Legacy\MantenimientoRepository;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class ProximosReadSeparationTest extends TestCase
{
    public function test_queries_do_not_invoke_synchronization(): void
    {
        DB::shouldReceive('connection')->never();
        $source = file_get_contents(app_path('Services/Legacy/MantenimientoRepository.php'));
        foreach (['contarProximosPorPeriodo', 'listarProximosPorPeriodo'] as $method) {
            $reflection = new \ReflectionMethod(MantenimientoRepository::class, $method);
            $body = implode('', array_slice(explode("\n", $source), $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1));
            $this->assertStringNotContainsString('sincronizarPendientesProximosPorPeriodo(', $body);
        }
    }

    public function test_command_invokes_explicit_write_operation(): void
    {
        DB::shouldReceive('connection')->never();
        $repo = Mockery::mock(MantenimientoRepository::class);
        $repo->shouldReceive('sincronizarPendientesProximosPorPeriodo')->once()->withNoArgs()->andReturn(2);
        $this->instance(MantenimientoRepository::class, $repo);
        $this->artisan('mantenimientos:sincronizar-proximos')
            ->expectsOutput('Sincronizacion completada. Cambios: 2')->assertSuccessful();
    }
}
