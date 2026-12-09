<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $connection = $app['config']->get('database.default');
        if ($app['config']->get('database.connections.' . $connection . '.database') !== 'mantenimientos_normalizacion_pruebas'
            || $app['config']->get('database.connections.' . $connection . '.url')) {
            throw new \RuntimeException('Pruebas abortadas: conexion no verificada para la base local de pruebas.');
        }

        return $app;
    }
}
