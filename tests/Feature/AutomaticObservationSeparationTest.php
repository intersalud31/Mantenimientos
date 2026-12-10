<?php

namespace Tests\Feature;

use App\Services\Legacy\MantenimientoRepository;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomaticObservationSeparationTest extends TestCase
{
    public function test_legacy_execution_delegates_without_modifying_human_comment(): void
    {
        DB::shouldReceive('connection')->never();
        $repo = \Mockery::mock(MantenimientoRepository::class)->makePartial();
        $comment = str_repeat('a', 500);
        $repo->shouldReceive('marcarProgramadoComoHechoDesdeProgramados')->once()
            ->with(123, '2026-12-10', 'Tecnico', $comment, 'constancias/test.pdf')
            ->andReturn(['ok' => true]);
        $this->assertTrue($repo->marcarProgramadoComoHechoYGenerarSiguiente(
            123, '2026-12-10', 'Tecnico', $comment, 'constancias/test.pdf'
        )['ok']);
    }

    public function test_management_comment_is_preserved_without_marks(): void
    {
        DB::shouldReceive('connection')->never();
        $service = app(\App\Services\Legacy\GestionEstadoMantenimientoService::class);
        $method = new \ReflectionMethod($service, 'construirObservacionGestion');
        $comment = str_repeat('z', 500);
        $this->assertSame($comment, $method->invoke($service, $comment, 'programado', 'ejecutado', 'Motivo', null, []));
    }

    public function test_repository_does_not_concatenate_system_marks_into_observations(): void
    {
        DB::shouldReceive('connection')->never();
        $source = file_get_contents(app_path('Services/Legacy/MantenimientoRepository.php'));
        $this->assertStringNotContainsString('CONCAT(COALESCE(observaciones', $source);
        foreach (['sincronizarPendientesProximosPorPeriodo', 'normalizarPendientesDuplicados', 'marcarComoProgramado', 'asegurarPendienteSemestral'] as $method) {
            $reflection = new \ReflectionMethod(MantenimientoRepository::class, $method);
            $body = implode("\n", array_slice(explode("\n", $source), $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1));
            $this->assertStringContainsString('registrarEvento(', $body);
        }
    }
}
