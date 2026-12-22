<?php

namespace Tests\Integration\Sgi;

use App\Infrastructure\Sgi\IndividualCycleStore;
use DomainException;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class IndividualCyclePersistenceTest extends TestCase
{
    public function test_migration_preserves_history_and_enforces_active_execution_and_reversal(): void
    {
        if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test') throw new RuntimeException('Isolated database required.');
        $c = new Manager();
        $c->addConnection(['driver'=>'mysql', 'host'=>'sgi-persistence-test-db', 'database'=>'sgi_persistence_test',
            'username'=>'root', 'password'=>'isolated-test', 'charset'=>'utf8mb4', 'collation'=>'utf8mb4_unicode_ci', 'prefix'=>'']);
        $db = $c->getConnection();
        self::assertSame('sgi_persistence_test', $db->selectOne('SELECT DATABASE() AS name')->name);
        self::assertSame([], $db->select('SHOW TABLES'));
        Facade::clearResolvedInstances();
        $c->getContainer()->instance('db', $c->getDatabaseManager());
        $c->getContainer()->instance('db.schema', $db->getSchemaBuilder());
        Facade::setFacadeApplication($c->getContainer());
        try {
            $db->statement('CREATE TABLE sgi_plans (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
            $db->statement('CREATE TABLE sgi_test_audit (id INT PRIMARY KEY) ENGINE=InnoDB');
            $db->statement('CREATE TABLE sgi_schedules (id BIGINT UNSIGNED PRIMARY KEY, plan_id BIGINT UNSIGNED NOT NULL, expected_start DATE NOT NULL, quantity INT UNSIGNED NOT NULL DEFAULT 1) ENGINE=InnoDB');
            $db->statement('CREATE TABLE sgi_executions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, schedule_id BIGINT UNSIGNED NOT NULL, executed_on DATE NOT NULL, performed_by VARCHAR(160) NOT NULL DEFAULT \'fixture\', observations TEXT NULL, evidence_path VARCHAR(255) NULL, quantity INT UNSIGNED NOT NULL DEFAULT 1, actor_reference VARCHAR(120) NOT NULL DEFAULT \'fixture\', created_at TIMESTAMP(6) NULL, UNIQUE KEY sgi_executions_schedule_id_unique (schedule_id), FOREIGN KEY (schedule_id) REFERENCES sgi_schedules(id)) ENGINE=InnoDB');
            $db->table('sgi_plans')->insert([['id'=>1], ['id'=>2]]);
            $db->table('sgi_schedules')->insert([
                ['id'=>1,'plan_id'=>1,'expected_start'=>'2025-01-01'],
                ['id'=>2,'plan_id'=>1,'expected_start'=>'2025-02-01'],
                ['id'=>3,'plan_id'=>2,'expected_start'=>'2025-02-01'],
                ['id'=>4,'plan_id'=>1,'expected_start'=>'2025-02-01'],
                ['id'=>5,'plan_id'=>1,'expected_start'=>'2025-02-01'],
            ]);
            $db->table('sgi_executions')->insert(['id'=>1,'schedule_id'=>1,'executed_on'=>'2025-01-01','evidence_path'=>'sgi/constancias/original.pdf']);
            $migration = require __DIR__.'/../../../database/migrations/sgi/2026_12_22_000010_individual_cycle_persistence.php';
            $migration->up();
            self::assertSame('sgi/constancias/original.pdf', $db->table('sgi_executions')->where('id',1)->value('evidence_path'));
            self::assertNull($db->table('sgi_executions')->where('id',1)->value('reversed_at'));
            try {
                $db->table('sgi_executions')->insert(['schedule_id'=>1,'executed_on'=>'2025-01-02']);
                self::fail('Second active execution accepted.');
            } catch (QueryException $e) { self::assertSame('23000', $e->errorInfo[0]); }
            $store = new IndividualCycleStore($db);
            try { $store->setOrigin(3, 1); self::fail('Cross-plan origin accepted.'); }
            catch (DomainException $e) { self::assertSame(0, $db->table('sgi_cycle_origins')->count()); }
            $store->setOrigin(2, 1);
            $db->table('sgi_executions')->insert(['id'=>2,'schedule_id'=>2,'executed_on'=>'2025-02-01']);
            try { $store->reverse(1,'2025-02-02','Correction','test:actor',fn () => null); self::fail('Active dependent accepted.'); }
            catch (DomainException $e) { self::assertNull($db->table('sgi_executions')->where('id',1)->value('reversed_at')); }
            try { $store->reverse(2,'2025-02-02','Correction','test:actor',function () use ($db) { $db->table('sgi_test_audit')->insert(['id'=>1]); throw new RuntimeException('injected'); }); self::fail('Failure ignored.'); }
            catch (RuntimeException $e) { self::assertSame('injected', $e->getMessage()); }
            self::assertSame(0, $db->table('sgi_test_audit')->count());
            self::assertSame(0, $db->table('sgi_execution_reversals')->count());
            self::assertNull($db->table('sgi_executions')->where('id',2)->value('reversed_at'));
            $db->unprepared("CREATE TRIGGER sgi_test_reversal_failure BEFORE INSERT ON sgi_execution_reversals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='injected reversal failure'");
            try {
                $store->reverse(2,'2025-02-02','Correction','test:actor',fn () => $db->table('sgi_test_audit')->insert(['id'=>3]));
                self::fail('SQL failure ignored.');
            } catch (QueryException $e) { self::assertStringContainsString('injected reversal failure', $e->getMessage()); }
            $db->unprepared('DROP TRIGGER sgi_test_reversal_failure');
            self::assertSame(0, $db->table('sgi_test_audit')->count());
            self::assertNull($db->table('sgi_executions')->where('id',2)->value('reversed_at'));
            $store->reverse(2,'2025-02-02','Correction','test:actor',fn () => null);
            $store->reverse(1,'2025-02-02','Correction','test:actor',fn () => null);
            try { $store->execute(2,'2025-02-03','Person',null,null,'test:actor',fn () => null); self::fail('Reversed origin accepted.'); }
            catch (DomainException $e) { self::assertSame(1, $db->table('sgi_executions')->where('schedule_id',2)->count()); }
            try { $store->execute(1,'2025-02-03','Person',null,null,'test:actor',fn () => null); self::fail('Unknown provenance accepted.'); }
            catch (DomainException $e) { self::assertSame(1, $db->table('sgi_executions')->where('schedule_id',1)->count()); }
            $store->setOrigin(1, null);
            try { $store->execute(1,'2025-02-03','Person',null,null,'test:actor',function () use ($db) { $db->table('sgi_test_audit')->insert(['id'=>2]); throw new RuntimeException('injected'); }); self::fail('Failure ignored.'); }
            catch (RuntimeException $e) { self::assertSame('injected', $e->getMessage()); }
            self::assertSame(0, $db->table('sgi_test_audit')->count());
            self::assertSame(1, $db->table('sgi_executions')->where('schedule_id',1)->count());
            $store->execute(1,'2025-02-03','Person',null,'sgi/constancias/00000000-0000-0000-0000-000000000001.pdf','test:actor',fn () => null);
            self::assertSame(2, $db->table('sgi_executions')->where('schedule_id',1)->count());
            self::assertSame('sgi/constancias/original.pdf', $db->table('sgi_executions')->where('id',1)->value('evidence_path'));
            self::assertSame(2, $db->table('sgi_execution_reversals')->count());
            try { $store->reverse(1,'2025-02-03','Again','test:actor',fn () => null); self::fail('Repeated reversal accepted.'); }
            catch (DomainException $e) { self::assertSame(2, $db->table('sgi_execution_reversals')->count()); }
            $db->table('sgi_executions')->insert(['id'=>100,'schedule_id'=>5,'executed_on'=>'2025-02-01']);
            $store->setOrigin(5, null);
            self::assertTrue($db->table('sgi_cycle_origins')->where('schedule_id',5)->whereNull('origin_execution_id')->exists());
            $store->setOrigin(4, null);
            $db->beginTransaction();
            $db->table('sgi_plans')->where('id',1)->lockForUpdate()->first();
            $workers=[];
            foreach ([1,2] as $unused) {
                $process=proc_open([PHP_BINARY,__DIR__.'/cycle-execute-worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                self::assertIsResource($process);
                stream_set_timeout($pipes[1],10);
                $workers[]=[$process,$pipes,(int) trim(fgets($pipes[1]))];
            }
            $ids=[$workers[0][2],$workers[1][2]];
            self::assertNotSame($ids[0],$ids[1]);
            $deadline=microtime(true)+10;
            do {
                $waiting=(int)$db->selectOne("SELECT COUNT(*) AS n FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id IN (?, ?) AND trx_state = 'LOCK WAIT'",$ids)->n;
                if ($waiting===2) break;
                usleep(100000);
            } while (microtime(true)<$deadline);
            self::assertSame(2,$waiting);
            $db->commit();
            $results=[];
            foreach ($workers as [$process,$pipes]) {
                $results[]=trim(stream_get_contents($pipes[1]));
                $error=stream_get_contents($pipes[2]);
                foreach ($pipes as $pipe) fclose($pipe);
                self::assertSame(0,proc_close($process),$error.' '.end($results));
            }
            sort($results);
            self::assertSame(['accepted','rejected'],$results);
            self::assertSame(1,$db->table('sgi_executions')->where('schedule_id',4)->whereNull('reversed_at')->count());
        } finally {
            if ($db->transactionLevel()) $db->rollBack();
            foreach (['sgi_cycle_origins','sgi_execution_reversals','sgi_executions','sgi_schedules','sgi_plans','sgi_test_audit'] as $table) {
                $db->statement('DROP TABLE IF EXISTS '.$table);
            }
        }
    }
}
