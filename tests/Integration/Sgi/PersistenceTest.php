<?php
namespace Tests\Integration\Sgi;

use RuntimeException;
use DomainException;
use Illuminate;

use App\Infrastructure\Sgi\ActivityStore;
use App\Services\Sgi\ActivityGenerator;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

final class PersistenceTest extends TestCase
{
    public function test_atomic_history_duplicates_versions_and_reversals(): void
    {
        // Never read application configuration or .env; refuse any other database.
        if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test') {
            throw new RuntimeException('Explicit isolated database required.');
        }
        $capsule = new Manager();
        $capsule->addConnection(['driver'=>'mysql', 'host'=>'sgi-persistence-test-db',
            'database'=>'sgi_persistence_test', 'username'=>'root', 'password'=>'isolated-test',
            'charset'=>'utf8mb4', 'collation'=>'utf8mb4_unicode_ci', 'prefix'=>'']);
        $capsule->setAsGlobal();
        $capsule->getContainer()->instance('db', $capsule->getDatabaseManager());
        Facade::setFacadeApplication($capsule->getContainer());
        $db = $capsule->getConnection();
        $capsule->getContainer()->instance('db.schema', $db->getSchemaBuilder());
        self::assertSame('sgi_persistence_test', $db->selectOne('SELECT DATABASE() AS name')->name);
        self::assertSame([], $db->select('SHOW TABLES'));
        $migration = require __DIR__.'/../../../database/migrations/sgi/2026_12_10_000001_create_sgi_persistence.php';
        $migration->up();
        $store = new ActivityStore($db);
        $window = (new ActivityGenerator())->generate('p', '2026-01-01', '2026-01-01', '2026-01-01', [])[0];
        $id = $store->create('p', $window, 10);
        try { $store->create('p', $window, 10); self::fail('Duplicate occurrence accepted'); }
        catch (Illuminate\Database\QueryException $e) { self::assertSame('23000', $e->errorInfo[0]); }
        self::assertSame(6, $store->append($id, 0, 'e1', 'execute', 4, 'Done', 'test:actor')['pending']);
        foreach ([[0, 'stale', 1], [1, 'overflow', 7], [1, 'e1', 1]] as [$version, $request, $amount]) {
            try { $store->append($id, $version, $request, 'execute', $amount, 'Rejected', 'test:actor'); self::fail('Invalid write accepted'); }
            catch (DomainException $e) { self::assertSame(1, $db->table('sgi_quantity_events')->count()); }
        }
        self::assertSame(10, $store->append($id, 1, 'r1', 'reverse', null, 'Correction', 'test:actor', [], 'e1')['pending']);
        self::assertSame(2, $db->table('sgi_quantity_events')->count());
        self::assertSame(2, (int) $db->table('sgi_activities')->value('version'));
        foreach ($db->select('CHECK TABLE sgi_activities, sgi_quantity_events') as $check) {
            self::assertSame('OK', $check->Msg_text);
        }
        $migration->down();
        self::assertSame([], $db->select('SHOW TABLES'));
    }
}
