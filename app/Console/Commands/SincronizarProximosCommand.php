<?php

namespace App\Console\Commands;

use App\Services\Legacy\MantenimientoRepository;
use Illuminate\Console\Command;

class SincronizarProximosCommand extends Command
{
    protected $signature = 'mantenimientos:sincronizar-proximos';

    protected $description = 'Sincroniza pendientes del periodo actual (escribe datos).';

    public function handle(MantenimientoRepository $repository): int
    {
        try {
            $changes = $repository->sincronizarPendientesProximosPorPeriodo();
            $this->info('Sincronizacion completada. Cambios: ' . $changes);

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('No se pudo completar la sincronizacion de Proximos.');

            return self::FAILURE;
        }
    }
}
