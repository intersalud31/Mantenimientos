<?php

// One-time, explicitly invoked reconciliation for the verified local TI/SGI database.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Services\Sgi\SpaceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--check', '--apply'], true)) {
    throw new RuntimeException('Use --check or --apply explicitly.');
}

$db = DB::connection();
if ($db->getDatabaseName() !== 'mantenimientos_ti_sgi' || $db->getConfig('host') !== 'db') {
    throw new RuntimeException('Unexpected database target.');
}

$aliases = [
    'Oficina Conabilidad' => 'Oficina Contabilidad',
    'Comedor (al lado del baño) .' => 'Comedor',
];
$expectedAreas = [
    1 => 'Sala Bomsai', 2 => 'Sala Bambu', 3 => 'Oficina GH', 4 => 'Oficina Sistemas',
    5 => 'Oficina Administrativa', 6 => 'Oficina Contabilidad', 7 => 'Oficina Outsourcing',
    8 => 'Oficina CAAS', 9 => 'Oficina Comercial', 10 => 'Oficina SGI/Innovacción',
    11 => 'Oficina GH', 12 => 'Oficina Outsourcing', 13 => 'Cuarto de EPP',
    14 => 'Sala Bomsai', 15 => 'Sala Bambu', 16 => 'Oficina GH', 17 => 'Oficina Sistemas',
    18 => 'Oficina Administrativa', 19 => 'Oficina Contabilidad', 20 => 'Oficina Outsourcing',
    21 => 'Oficina CAAS', 22 => 'Oficina Comercial', 23 => 'Oficina SGI/Innovacción',
    24 => 'Ingreso de recepción', 25 => 'Sala de pruebas', 26 => 'Oficina Sistemas',
    27 => 'Comedor (al lado del baño) .', 28 => 'Ingreso de cocina.',
    29 => 'Oficina Contabilidad', 30 => 'Oficina Outsourcing', 31 => 'Oficina SGI/Innovacción',
    32 => 'Sala Bomsai', 33 => 'Sala Bambu', 34 => 'Oficina GH', 35 => 'Oficina Sistemas',
    36 => 'Oficina Administrativa', 37 => 'Oficina Conabilidad', 38 => 'Oficina Outsourcing',
    39 => 'Oficina CAAS', 40 => 'Oficina Comercial', 41 => 'Oficina SGI/Innovacción',
    42 => 'Baños 1er piso', 43 => 'Baños 2do piso', 44 => 'Comedor', 45 => 'Archivo',
    46 => 'Recepción', 47 => 'Fachada 1er priso', 48 => 'Fachada 2do piso',
];

$run = static function () use ($db, $mode, $aliases, $expectedAreas): void {
    $rows = $db->table('sgi_elements')->orderBy('id')->when($mode === '--apply', fn ($q) => $q->lockForUpdate())
        ->get(['id', 'area_process', 'location', 'version', 'space_id']);
    if ($rows->count() !== 48 || $db->table('sgi_spaces')->count() !== 0
        || $db->table('sgi_space_movements')->count() !== 0) {
        throw new RuntimeException('Catalog or destination spaces changed; stop and review.');
    }

    $manifest = [];
    foreach ($rows as $row) {
        $id = (int) $row->id;
        if (($expectedAreas[$id] ?? null) !== $row->area_process
            || $row->location !== 'Intersalud Ocupacional'
            || (int) $row->version !== ($id === 14 ? 2 : 1)
            || $row->space_id !== null) {
            throw new RuntimeException("Element {$id} differs from the reviewed inventory.");
        }
        $manifest[] = [
            'element_id' => $id,
            'original_area' => $row->area_process,
            'site' => $row->location,
            'space_name' => $aliases[$row->area_process] ?? $row->area_process,
            'expected_version' => (int) $row->version,
        ];
    }
    $spaces = array_unique(array_column($manifest, 'space_name'));
    if (count($spaces) !== 21) throw new RuntimeException('Expected 21 distinct spaces.');
    echo 'Verified: 48 elements, 21 spaces, 2 approved aliases.'.PHP_EOL;
    if ($mode === '--check') return;

    $user = User::findOrFail(2);
    Auth::guard()->setUser($user);
    $linked = app(SpaceService::class)->reconcile(Auth::guard(), $manifest);
    if ($linked !== 48 || $db->table('sgi_spaces')->count() !== 21
        || $db->table('sgi_elements')->whereNull('space_id')->count() !== 0
        || $db->table('sgi_space_movements')->count() !== 0) {
        throw new RuntimeException('Postconditions failed; transaction rolled back.');
    }
    echo 'Linked: 48 elements to 21 spaces; no movement records created.'.PHP_EOL;
};

if ($mode === '--apply') $db->transaction($run, 3);
else $run();
