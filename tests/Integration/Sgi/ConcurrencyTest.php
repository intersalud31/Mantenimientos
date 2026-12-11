<?php
namespace Tests\Integration\Sgi;

use RuntimeException;
use DomainException;
use Illuminate;
use App\Infrastructure\Sgi\ActivityStore;
use App\Services\Sgi\ActivityGenerator;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class ConcurrencyTest extends TestCase
{
    public function test_independent_connections_atomicity_and_dependencies(): void
    {
        if (getenv('SGI_TEST_DATABASE') !== 'sgi_persistence_test') throw new RuntimeException('Isolated database required');
        $c = new Manager();
        $c->addConnection(['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test','username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','prefix'=>'']);
        $db=$c->getConnection();
        self::assertSame('sgi_persistence_test',$db->selectOne('SELECT DATABASE() AS name')->name);
        self::assertSame([], $db->select('SHOW TABLES'));
        Facade::clearResolvedInstances();
        $c->getContainer()->instance('db.schema',$db->getSchemaBuilder());
        Facade::setFacadeApplication($c->getContainer());
        $migration=require __DIR__.'/../../../database/migrations/sgi/2026_12_10_000001_create_sgi_persistence.php';
        $migration->up();
        try {
            $s=new ActivityStore($db);
            $window=(new ActivityGenerator())->generate('race','2026-01-01','2026-01-01','2026-01-01',[])[0];
            $id=$s->create('race',$window,10);
            // Parent holds the real row lock until both independent workers are ready.
            foreach ([['first','second'],['same','same']] as $requests) {
                $db->beginTransaction();
                $db->table('sgi_activities')->where('id',$id)->lockForUpdate()->first();
                $workers=[];
                foreach ($requests as $request) {
                    $p=proc_open([PHP_BINARY,__DIR__.'/worker.php',(string)$id,$request],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                    self::assertIsResource($p);
                    stream_set_timeout($pipes[1],10);
                    $connection=trim(fgets($pipes[1]));
                    self::assertNotSame((string)$db->selectOne('SELECT CONNECTION_ID() AS id')->id,$connection);
                    $workers[]=[$p,$pipes,$connection];
                }
                self::assertNotSame($workers[0][2],$workers[1][2]);
                $deadline = microtime(true) + 10;
                do {
                    $ids = [(int) $workers[0][2], (int) $workers[1][2]];
                    $waiting = (int) $db->selectOne("SELECT COUNT(*) AS n FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id IN (?, ?) AND trx_state = 'LOCK WAIT'", $ids)->n;
                    if ($waiting >= 2) break;
                    usleep(200000);
                } while (microtime(true) < $deadline);
                self::assertGreaterThanOrEqual(2, $waiting, 'Both independent connections must contend on the held row lock');
                $db->commit();
                $results=[];
                foreach ($workers as [$p,$pipes]) {
                    $results[]=trim(stream_get_contents($pipes[1]));
                    $errors=stream_get_contents($pipes[2]);
                    foreach($pipes as $pipe) fclose($pipe);
                    self::assertSame(0,proc_close($p),$errors);
                }
                sort($results);
                self::assertSame(['accepted','rejected'],$results);
                self::assertSame(1,$db->table('sgi_quantity_events')->where('activity_id',$id)->count());
                self::assertSame(1,(int)$db->table('sgi_activities')->where('id',$id)->value('version'));
                // New aggregate for second race, no destructive fixture cleanup.
                $window=(new ActivityGenerator())->generate('next','2026-01-01','2026-01-01','2026-01-01',[])[0];
                if ($requests[0]==='first') $id=$s->create('next',$window,10);
            }
            // Failure after event INSERT but before version UPDATE must roll both back.
            try { $s->append($id,1,'retry-consume','execute',7,'Retry with current version','test:actor'); self::fail('Balance consumed twice'); }
            catch (DomainException $e) { self::assertSame(1,$db->table('sgi_quantity_events')->where('activity_id',$id)->count()); }
            $db->unprepared("CREATE TRIGGER sgi_test_fail BEFORE UPDATE ON sgi_activities FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='injected failure'");
            try { $s->append($id,1,'failure','expand',3,'Fault test','test:actor'); self::fail('Expected SQL failure'); }
            catch (Illuminate\Database\QueryException $e) { self::assertStringContainsString('injected failure',$e->getMessage()); }
            $db->unprepared('DROP TRIGGER sgi_test_fail');
            self::assertSame(1,$db->table('sgi_quantity_events')->where('activity_id',$id)->count());
            self::assertSame(1,(int)$db->table('sgi_activities')->where('id',$id)->value('version'));
            $s->append($id,1,'expand','expand',5,'Scope','test:actor');
            $totals=$s->append($id,2,'dependent','execute',5,'Execution','test:actor',['expand']);
            self::assertSame(3,$totals['pending']);
            try { $s->append($id,3,'blocked','reverse',null,'Correction','test:actor',[],'expand'); self::fail('Dependency bypass'); }
            catch (DomainException $e) { self::assertSame(3,$db->table('sgi_quantity_events')->where('activity_id',$id)->count()); }
            $s->append($id,3,'undo-dependent','reverse',null,'Correction','test:actor',[],'dependent');
            $totals=$s->append($id,4,'undo-expand','reverse',null,'Correction','test:actor',[],'expand');
            self::assertSame(['original'=>10,'authorized'=>10,'executed'=>7,'cancelled'=>0,'pending'=>3],$totals);
            self::assertSame([1,2,3,4,5],$db->table('sgi_quantity_events')->where('activity_id',$id)->orderBy('sequence')->pluck('sequence')->all());
            self::assertSame(5,(int)$db->table('sgi_activities')->where('id',$id)->value('version'));
        } finally {
            if ($db->transactionLevel()) $db->rollBack();
            $migration->down();
        }
    }
}
