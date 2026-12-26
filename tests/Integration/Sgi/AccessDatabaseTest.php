<?php
namespace Tests\Integration\Sgi;

use RuntimeException;
use DomainException;
use Illuminate;
use App\Models\User;
use App\Security\Sgi\SgiAccess;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class AccessDatabaseTest extends TestCase
{
    public function test_legacy_sgi_grants_are_preserved_without_ti_inheritance(): void
    {
        if(getenv('SGI_TEST_DATABASE')!=='sgi_persistence_test') throw new RuntimeException('Isolation required');
        $c=new Manager();$c->addConnection(['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test','username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','prefix'=>'']);
        $db=$c->getConnection();self::assertSame('sgi_persistence_test',$db->selectOne('SELECT DATABASE() AS name')->name);self::assertSame([],$db->select('SHOW TABLES'));
        Facade::clearResolvedInstances();$c->getContainer()->instance('db',$c->getDatabaseManager());$c->getContainer()->instance('db.schema',$db->getSchemaBuilder());Facade::setFacadeApplication($c->getContainer());
        $db->getSchemaBuilder()->create('usuarios_sistema',function(Blueprint $t){$t->unsignedBigInteger('id')->primary();$t->integer('estado');$t->string('rol');});
        $old=require __DIR__.'/../../../database/migrations/sgi/2026_12_10_000002_create_sgi_access.php';$old->up();
        $db->table('usuarios_sistema')->insert([['id'=>1,'estado'=>1,'rol'=>'usuario'],['id'=>2,'estado'=>1,'rol'=>'admin']]);
        $db->table('sgi_memberships')->insert(['user_id'=>1,'role'=>'operator','active'=>1]);
        (require __DIR__.'/../../../database/migrations/sgi/2026_12_10_000003_configurable_sgi_roles.php')->up();
        try {
            $u=new User();$u->id=1;$a=new SgiAccess($db);self::assertTrue($a->allows($u,'sgi.execute'));self::assertFalse($a->allows($u,'sgi.security.manage'));
            $u->id=2;self::assertFalse($a->allows($u,'sgi.access'));
            self::assertSame(0,(int)$db->table('sgi_security_state')->value('bootstrapped'));
        } finally {foreach(['sgi_user_roles','sgi_role_permissions','sgi_roles','sgi_security_state'] as $table)$db->getSchemaBuilder()->drop($table);$old->down();$db->getSchemaBuilder()->drop('usuarios_sistema');}
    }
}
