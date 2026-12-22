<?php

use App\Infrastructure\Sgi\IndividualCycleStore;
use Illuminate\Database\Capsule\Manager;

require __DIR__.'/../../../vendor/autoload.php';
if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test') exit(2);
$c = new Manager();
$c->addConnection(['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test',
    'username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','prefix'=>'']);
$db = $c->getConnection();
echo $db->selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
flush();
try {
    (new IndividualCycleStore($db))->execute(4, '2025-02-03', 'Person', null, null, 'test:actor', fn () => null);
    echo 'accepted';
} catch (DomainException $e) {
    echo 'rejected';
}
