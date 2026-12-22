<?php

namespace Tests\Isolated;

use App\Models\User;
use App\Security\Sgi\SgiAccess;
use App\Services\Sgi\ActivityGenerator;
use App\Services\Sgi\CycleReconciliation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Capsule\Manager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CycleReconciliationTest extends TestCase
{
    public function test_isolated_reconciliation_preserves_data_and_checks_access(): void
    {
        if (getenv('SGI_CYCLE_TEST') !== 'isolated-cycle-test') throw new RuntimeException('Dedicated isolated database required.');
        $capsule=new Manager();
        $capsule->addConnection(['driver'=>'mysql','host'=>'127.0.0.1','database'=>'sgi_cycle_test',
            'username'=>'root','password'=>'cycle-test','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'']);
        $db=$capsule->getConnection();
        self::assertSame('sgi_cycle_test',$db->selectOne('SELECT DATABASE() AS name')->name);
        self::assertSame([],$db->select('SHOW TABLES'));
        foreach ([
            'CREATE TABLE usuarios_sistema (id BIGINT PRIMARY KEY, estado INT, rol VARCHAR(40)) ENGINE=InnoDB',
            'CREATE TABLE sgi_security_state (id INT PRIMARY KEY) ENGINE=InnoDB',
            'CREATE TABLE sgi_user_roles (user_id BIGINT, role_id BIGINT) ENGINE=InnoDB',
            'CREATE TABLE sgi_role_permissions (role_id BIGINT, permission VARCHAR(80)) ENGINE=InnoDB',
            'CREATE TABLE sgi_elements (id BIGINT PRIMARY KEY, mode VARCHAR(20), quantity INT) ENGINE=InnoDB',
            'CREATE TABLE sgi_plans (id BIGINT PRIMARY KEY, element_id BIGINT, quantity INT, anchor DATE, until DATE NULL, rule JSON, version INT) ENGINE=InnoDB',
            'CREATE TABLE sgi_activities (id BIGINT PRIMARY KEY, occurrence_key CHAR(64), plan_reference VARCHAR(120), starts_on DATE, ends_on DATE, `precision` VARCHAR(16), original_quantity INT) ENGINE=InnoDB',
            'CREATE TABLE sgi_activity_context (activity_id BIGINT PRIMARY KEY, plan_id BIGINT, scheduled_start DATE, scheduled_end DATE, snapshot JSON NULL) ENGINE=InnoDB',
            'CREATE TABLE sgi_schedules (id BIGINT PRIMARY KEY, occurrence_key CHAR(64), plan_id BIGINT, expected_start DATE, expected_end DATE, `precision` VARCHAR(16), scheduled_on DATE, quantity INT) ENGINE=InnoDB',
            'CREATE TABLE sgi_executions (id BIGINT PRIMARY KEY, schedule_id BIGINT, executed_on DATE, quantity INT, reversed_at TIMESTAMP NULL) ENGINE=InnoDB',
            'CREATE TABLE sgi_cycle_origins (schedule_id BIGINT PRIMARY KEY, origin_execution_id BIGINT NULL) ENGINE=InnoDB',
            'CREATE TABLE sgi_execution_reversals (id BIGINT PRIMARY KEY, execution_id BIGINT, reversed_on DATE) ENGINE=InnoDB',
            'CREATE TABLE sgi_quantity_events (id BIGINT PRIMARY KEY, activity_id BIGINT, sequence INT, request_id VARCHAR(100), type VARCHAR(16), quantity INT NULL, target_id VARCHAR(100) NULL, dependencies JSON, reason TEXT) ENGINE=InnoDB',
        ] as $sql) $db->statement($sql);
        $db->table('usuarios_sistema')->insert([['id'=>1,'estado'=>1,'rol'=>'superadmin'],['id'=>2,'estado'=>0,'rol'=>'superadmin'],['id'=>3,'estado'=>1,'rol'=>'admin']]);
        $db->table('sgi_security_state')->insert(['id'=>1]);
        $db->table('sgi_elements')->insert(['id'=>1,'mode'=>'individual','quantity'=>1]);
        $db->table('sgi_plans')->insert(['id'=>1,'element_id'=>1,'quantity'=>1,'anchor'=>'2026-01-01','until'=>null,
            'rule'=>json_encode(['mode'=>'interval','unit'=>'months','every'=>1]),'version'=>1]);
        $user=new User();$user->id=1;
        $guard=$this->createStub(Guard::class);$guard->method('user')->willReturn($user);
        $service=new CycleReconciliation($db,new SgiAccess($db));
        $before=$db->table('sgi_plans')->get()->toJson();
        $sql=[];$db->listen(function ($query) use (&$sql) { $sql[]=$query->sql; });
        $result=$service->inspect($guard,1,'2026-12-31','2026-01-01');
        self::assertSame('ready',$result['cycle']['status']);
        self::assertSame('2026-02-01',$result['cycle']['proposed'][0]['start']);
        self::assertSame($before,$db->table('sgi_plans')->get()->toJson());
        foreach ($sql as $query) self::assertMatchesRegularExpression('/^\s*select\b/i',$query);

        $window=(new ActivityGenerator())->generate('sgi-plan:1','2026-01-01','2026-01-01','2026-02-01',
            ['mode'=>'interval','unit'=>'months','every'=>1],afterAnchor:true)[0];
        $db->table('sgi_schedules')->insert(['id'=>1,'occurrence_key'=>$window['key'],'plan_id'=>1,'expected_start'=>$window['start'],
            'expected_end'=>$window['end'],'precision'=>'date','scheduled_on'=>'2026-02-05','quantity'=>1]);
        $db->table('sgi_activities')->insert(['id'=>1,'occurrence_key'=>$window['key'],'plan_reference'=>'sgi-plan:1',
            'starts_on'=>$window['start'],'ends_on'=>$window['end'],'precision'=>'date','original_quantity'=>1]);
        $db->table('sgi_quantity_events')->insert(['id'=>1,'activity_id'=>1,'sequence'=>1,'request_id'=>'schedule-execute:1',
            'type'=>'execute','quantity'=>1,'target_id'=>null,'dependencies'=>'[]','reason'=>'fixture']);
        $db->table('sgi_executions')->insert(['id'=>1,'schedule_id'=>1,'executed_on'=>'2026-02-07','quantity'=>1]);
        $sql=[];
        $result=$service->inspect($guard,1,'2026-12-31','2026-02-07');
        self::assertSame('2026-03-07',$result['cycle']['proposed'][0]['start']);
        self::assertSame('2026-02-05',$result['cycle']['preserved'][0]['scheduled_on']);
        self::assertTrue($result['cycle']['preserved'][0]['executed']);
        foreach ($sql as $query) self::assertMatchesRegularExpression('/^\s*select\b/i',$query);
        $db->table('sgi_executions')->where('id',1)->update(['quantity'=>2]);
        $result=$service->inspect($guard,1,'2026-12-31','2026-02-07');
        self::assertTrue($result['cycle']['requires_review']);
        self::assertSame([],$result['cycle']['proposed']);
        self::assertSame('execution_without_individual_activity',$result['issues'][0]['code']);
        $db->table('sgi_executions')->where('id',1)->update(['quantity'=>1]);
        $db->table('sgi_schedules')->where('id',1)->update(['expected_end'=>'2026-02-02']);
        $result=$service->inspect($guard,1,'2026-12-31','2026-02-07');
        self::assertContains('schedule_window_mismatch',array_column($result['issues'],'code'));
        self::assertSame('2026-02-02',$result['cycle']['preserved'][0]['expected_end']);
        self::assertSame([],$result['cycle']['proposed']);
        $db->table('sgi_activity_context')->insert(['activity_id'=>1,'plan_id'=>1,'scheduled_start'=>'2026-02-01','scheduled_end'=>'2026-02-02']);
        $result=$service->inspect($guard,1,'2026-12-31','2026-02-07');
        self::assertNotContains('schedule_window_mismatch',array_column($result['issues'],'code'));
        self::assertSame('2026-02-01',$result['cycle']['preserved'][0]['end']);
        self::assertSame('2026-02-02',$result['cycle']['preserved'][0]['adjusted_end']);
        $unauthorized=new User();$unauthorized->id=3;
        $noPermission=$this->createStub(Guard::class);$noPermission->method('user')->willReturn($unauthorized);
        try { $service->inspect($noPermission,1,'2026-12-31','2026-02-07'); self::fail('TI access must not grant SGI access.'); }
        catch (AuthorizationException) { self::assertTrue(true); }
        $inactive=new User();$inactive->id=2;
        $denied=$this->createStub(Guard::class);$denied->method('user')->willReturn($inactive);
        $this->expectException(AuthorizationException::class);
        $service->inspect($denied,1,'2026-12-31','2026-02-07');
    }
}
