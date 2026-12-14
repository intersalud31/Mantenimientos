<?php

// Controlled one-time import of the workbook and decisions approved on 2026-12-14.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
$mode = $argv[1] ?? '';
if (!in_array($mode, ['--check', '--validate-isolated', '--apply'], true)) throw new RuntimeException('Explicit mode required.');
if ($mode !== '--validate-isolated' && hash_file('sha256', $argv[2] ?? '') !== 'a67a71dbe59c791b7faef4513af493eb4bce4a3c227dad31588879cdbf54421a') {
    throw new RuntimeException('Approved manifest bytes do not match.');
}
$manifest = json_decode(file_get_contents($argv[2] ?? ''), true, 512, JSON_THROW_ON_ERROR);
$source = '0358e71716eeeb60722ff31939e3e32701e31272ecc817f10307a635f2a15d59';
if (($manifest['source_sha256'] ?? '') !== $source || ($manifest['anchor'] ?? '') !== '2026-12-14'
    || ($manifest['sheet'] ?? '') !== 'CRONOGRAMA MANTE-INSPE' || count($manifest['rows'] ?? []) !== 48) {
    throw new RuntimeException('Source or approved parameters do not match.');
}
$db = Illuminate\Support\Facades\DB::connection();
$isolated = $db->getDatabaseName() === 'sgi_persistence_test' && $db->getConfig('host') === 'test-db';
$habitual = $db->getDatabaseName() === 'mantenimientos_ti_sgi' && $db->getConfig('host') === 'db';
if (!$isolated && !$habitual) throw new RuntimeException('Unapproved database.');
if ($mode === '--validate-isolated' && !$isolated) throw new RuntimeException('Rollback validation only on isolated test database.');

$trim = static fn ($value) => is_string($value) ? trim($value) : $value;
$mapped = []; $units = 0; $plans = 0;
$frequencies = ['Trimestal'=>'quarterly', 'Bimensual'=>'twice_monthly', 'Semestral'=>'semiannual', 'Anual'=>'annual'];
foreach ($manifest['rows'] as $index => $row) {
    if (($row['row'] ?? 0) !== $index + 10 || count($row['cells'] ?? []) !== 10) throw new RuntimeException('Invalid source row sequence.');
    [$name, $area, $location, $quantity, $inspection, $preventive, $corrective, $process, $provider, $frequency] = array_map($trim, $row['cells']);
    if (!is_int($quantity) || $quantity < 1 || !isset($frequencies[$frequency])) throw new RuntimeException('Invalid quantity/frequency.');
    $marks = array_filter([$inspection, $preventive, $corrective], static fn ($v) => $v !== null && $v !== '');
    if (count($marks) > 1 || array_diff($marks, ['X']) || $corrective) throw new RuntimeException('Unexpected intervention marks.');
    $painting = $name === 'Pintura Oficinas';
    if (($painting && $marks) || (!$painting && !$marks)) throw new RuntimeException('Intervention decision does not match source.');
    $reason = 'SGI-FOR-015:'.$source.'; fila '.$row['row'].'; fuente '.json_encode($row['cells'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $element = ['version'=>0,'name'=>$name,'code'=>null,'area_process'=>$area,'location'=>$location,
        'mode'=>$quantity > 1 ? 'quantity' : ($painting ? 'space' : 'individual'), 'quantity'=>$quantity,'active'=>1,'reason'=>$reason];
    $plan = $painting ? null : ['version'=>0,'intervention'=>$inspection ? 'Inspección' : 'M Preventivo',
        'responsible_process'=>$process,'provider_personnel'=>$provider,'quantity'=>$quantity,'anchor'=>$manifest['anchor'],
        'until'=>null,'rule'=>App\Services\Sgi\PlanningOptions::PRESETS[$frequencies[$frequency]],
        'document_policy'=>'optional','active'=>1,'reason'=>$reason];
    $mapped[] = ['source_row'=>$row['row'],'element'=>$element,'plan'=>$plan];
    $units += $quantity; $plans += $plan !== null ? 1 : 0;
}
if ($units !== 88 || $plans !== 31) throw new RuntimeException('Source totals do not reconcile.');
$actor = App\Models\User::findOrFail(2);
if ($actor->estado !== 1 || (!$isolated && $actor->correo !== 'aprendiz.sistemas@intersaludocupacional.com')) throw new RuntimeException('Unexpected author.');
Illuminate\Support\Facades\Auth::setUser($actor);
$guard = Illuminate\Support\Facades\Auth::guard();
$access = app(App\Security\Sgi\SgiAccess::class);
$service = app(App\Services\Sgi\PlanningService::class);
$summary = ['elements'=>48,'plans'=>31,'without_plan'=>17,'quantity_sum'=>88,'anchor'=>$manifest['anchor']];

$db->beginTransaction();
    $result = $access->authorized($guard, 'sgi.plan', function () use ($db, $source, $mapped, $mode, $guard, $service) {
        $imported = $db->table('sgi_planning_audit')->where('reason', 'like', 'SGI-FOR-015:'.$source.';%')->count();
        if ($imported === 79) return 'already-imported';
        if ($imported || $db->table('sgi_elements')->exists() || $db->table('sgi_plans')->exists()) {
            throw new RuntimeException('Catalog is not empty; reconcile instead of overwriting.');
        }
        if ($mode === '--check') return 'checked-no-writes';
        $fingerprint = static function (string $table) use ($db): string {
            $rows = $db->table($table)->get()->map(static fn ($r) => json_encode((array) $r, JSON_THROW_ON_ERROR))->all();
            sort($rows, SORT_STRING);
            return hash('sha256', implode("\n", $rows));
        };
        $protected = [];
        foreach ($db->select('SHOW TABLES') as $table) {
            $name = array_values((array) $table)[0];
            if (!in_array($name, ['sgi_elements','sgi_plans','sgi_planning_audit'], true)) $protected[$name] = $fingerprint($name);
        }
        foreach ($mapped as $row) {
            $id = $service->saveElement($guard, $row['element']);
            if ($row['plan']) $service->savePlan($guard, $row['plan'] + ['element_id'=>$id]);
            $element = (array) $db->table('sgi_elements')->where('id', $id)->first();
            foreach (['name','area_process','location','quantity','mode'] as $field) {
                if ((string) $element[$field] !== (string) $row['element'][$field]) throw new RuntimeException('Element verification failed.');
            }
            if ($row['plan']) {
                $plan = (array) $db->table('sgi_plans')->where('element_id', $id)->first();
                foreach (['intervention','responsible_process','provider_personnel','quantity','anchor','document_policy'] as $field) {
                    if ((string) $plan[$field] !== (string) $row['plan'][$field]) throw new RuntimeException('Plan verification failed.');
                }
                if ($plan['responsible'] !== '' || json_decode($plan['rule'], true) !== $row['plan']['rule']) throw new RuntimeException('Plan rules do not match.');
            }
        }
        if ($db->table('sgi_elements')->count() !== 48 || $db->table('sgi_plans')->count() !== 31
            || $db->table('sgi_planning_audit')->where('reason','like','SGI-FOR-015:'.$source.';%')->count() !== 79) throw new RuntimeException('Import totals failed.');
        foreach ($protected as $table => $digest) {
            if ($fingerprint($table) !== $digest) throw new RuntimeException('Protected data changed: '.$table);
        }
        return 'verified';
    });
    if ($mode === '--apply') $db->commit();
    else $db->rollBack();
    echo json_encode($summary + ['result'=>$result,'committed'=>$mode==='--apply','database'=>$db->getDatabaseName()], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    if (isset($db) && $db->transactionLevel()) $db->rollBack();
    fwrite(STDERR, 'Import aborted: '.$error->getMessage().PHP_EOL);
    exit(1);
}
