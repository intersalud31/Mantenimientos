<?php
// Read-only inventory. Emits hashes/counts, never rows, credentials or evidence paths.
if (($argv[1] ?? '') === 'active') {
    require '/var/www/html/vendor/autoload.php';
    $app = require '/var/www/html/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
    $root = storage_path('app/public');
} else {
    $pdo = new PDO('mysql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE').';charset=utf8mb4',getenv('DB_USERNAME'),getenv('DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $root = getenv('EVIDENCE_ROOT') ?: '/evidence';
}
$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$result=['tables'=>[], 'evidence'=>['referenced'=>0,'missing'=>0,'available'=>0]];
foreach($tables as $table) {
    if(!preg_match('/^[a-zA-Z0-9_]+$/',$table)) throw new RuntimeException('Invalid table name');
    $rows=[];
    foreach($pdo->query('SELECT * FROM `'.$table.'`',PDO::FETCH_ASSOC) as $row) {
        $row=array_map(static fn($v)=>$v===null?null:(string)$v,$row);
        $rows[]=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if($table==='mantenimientos' && trim($row['evidencia_pdf']??'')!=='') {
            $result['evidence']['referenced']++;
            $path=str_replace('\\','/',$row['evidencia_pdf']);
            if(str_contains($path,'..') || !is_file($root.'/'.ltrim($path,'/'))) $result['evidence']['missing']++;
            else $result['evidence']['available']++;
        }
    }
    sort($rows,SORT_STRING);
    $result['tables'][$table]=['rows'=>count($rows),'sha256'=>hash('sha256',implode("\n",$rows))];
}
echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
