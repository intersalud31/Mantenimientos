<?php
// Child process: independent PDO connection; never boots Laravel or reads .env.
require dirname(__DIR__, 3).'/vendor/autoload.php';
require dirname(__DIR__, 3).'/app/Infrastructure/Sgi/ActivityStore.php';
use Illuminate\Database\Capsule\Manager;
use App\Infrastructure\Sgi\ActivityStore;
if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test') exit(90);
$c = new Manager();
$c->addConnection(['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test','username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','prefix'=>'']);
$db = $c->getConnection();
echo $db->selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
flush();
try {
    (new ActivityStore($db))->append((int)$argv[1], 0, $argv[2], 'execute', 7, 'Concurrent write', 'test:worker');
    echo "accepted\n";
} catch (DomainException $e) { echo "rejected\n"; }
