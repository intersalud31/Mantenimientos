<?php
namespace Tests\Feature;

use App\Models\User;
use App\Security\Sgi\RoleAdministration;
use App\Security\Sgi\SgiAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

final class SgiSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        if(getenv('SGI_TEST_DATABASE')!=='sgi_persistence_test') throw new \RuntimeException('Isolated database required');
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32)), 'database.default'=>'mysql',
            'database.connections.mysql'=>['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test','username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>''],
            'session.driver'=>'array','cache.default'=>'array']);
        DB::purge('mysql');
        self::assertSame('sgi_persistence_test',DB::selectOne('SELECT DATABASE() AS name')->name);
        self::assertSame([],DB::select('SHOW TABLES'));
        Schema::create('usuarios_sistema',function(Blueprint $t){$t->unsignedBigInteger('id')->primary();$t->string('nombre');$t->string('correo');$t->string('password_hash');$t->string('rol');$t->integer('estado');$t->timestamp('ultimo_acceso')->nullable();$t->timestamps();});
        foreach([1,2,3] as $id) DB::table('usuarios_sistema')->insert(['id'=>$id,'nombre'=>'Test','correo'=>'test'.$id.'@example.test','password_hash'=>bcrypt('test-password'),'rol'=>$id===3?'admin':'viewer','estado'=>1]);
        (require base_path('database/migrations/sgi/2026_12_10_000002_create_sgi_access.php'))->up();
        (require base_path('database/migrations/sgi/2026_12_10_000003_configurable_sgi_roles.php'))->up();
    }
    protected function tearDown(): void
    {
        foreach(['sgi_user_roles','sgi_role_permissions','sgi_roles','sgi_security_state','sgi_access_audit','sgi_memberships','usuarios_sistema'] as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }
    private function manager(): RoleAdministration { return app(RoleAdministration::class); }
    private function login(int $id): void { $this->actingAs(User::findOrFail($id)); }

    public function test_identity_deactivation_and_deletion_cannot_remove_last_effective_administrator(): void
    {
        $this->manager()->bootstrap(1, 'sgi_persistence_test', 'Synthetic bootstrap');
        $this->login(1);
        foreach (['deactivate', 'delete'] as $action) {
            try {
                $user = User::findOrFail(1);
                $action === 'delete' ? $user->delete() : $user->update(['estado' => 0]);
                self::fail('Last administrator removed');
            } catch (\DomainException $e) {
                self::assertSame(1, (int) User::findOrFail(1)->estado);
                self::assertSame(1, DB::table('sgi_access_audit')->count());
            }
        }
        // A role with manage but without access does not provide a usable administrator.
        $role = $this->manager()->change(Auth::guard(), 'role', ['name'=>'Not effective','permissions'=>['sgi.security.manage']], 'Test');
        $this->manager()->change(Auth::guard(), 'assign', ['user_id'=>2,'roles'=>[$role]], 'Test');
        $this->expectException(\DomainException::class);
        User::findOrFail(1)->update(['estado'=>0]);
    }

    public function test_ti_administrator_cannot_take_over_sgi_identity(): void
    {
        $this->manager()->bootstrap(1, 'sgi_persistence_test', 'Synthetic bootstrap');
        $this->login(3);
        foreach (['estado'=>0, 'correo'=>'takeover@example.test', 'password_hash'=>bcrypt('other')] as $field=>$value) {
            try {
                User::findOrFail(1)->update([$field=>$value]);
                self::fail('TI identity takeover accepted');
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                self::assertSame('test1@example.test', User::findOrFail(1)->correo);
            }
        }
        self::assertSame(1, (int) User::findOrFail(1)->estado);
    }

    public function test_identity_mutation_is_audited_and_revokes_existing_sgi_session(): void
    {
        $this->manager()->bootstrap(1, 'sgi_persistence_test', 'Synthetic bootstrap');
        $this->login(1);
        $role = DB::table('sgi_roles')->value('id');
        $this->manager()->change(Auth::guard(), 'assign', ['user_id'=>2,'roles'=>[$role]], 'Second admin');
        $this->login(2);
        User::findOrFail(2)->update(['estado'=>0]);
        $this->getJson('/sgi/security')->assertForbidden();
        self::assertSame('identity_updated', json_decode(DB::table('sgi_access_audit')->orderByDesc('id')->value('after_state'), true)['action']);
        $this->login(1);
        User::findOrFail(2)->delete();
        self::assertNull(User::find(2));
        self::assertSame(0, DB::table('sgi_user_roles')->where('user_id', 2)->count());
        self::assertTrue(app(SgiAccess::class)->hasAdministrator());
    }

    public function test_identity_audit_failure_rolls_back_deactivation(): void
    {
        $this->manager()->bootstrap(1, 'sgi_persistence_test', 'Synthetic bootstrap');
        $this->login(1);
        $role = DB::table('sgi_roles')->value('id');
        $this->manager()->change(Auth::guard(), 'assign', ['user_id'=>2,'roles'=>[$role]], 'Second admin');
        DB::unprepared("CREATE TRIGGER sgi_audit_fail BEFORE INSERT ON sgi_access_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit unavailable'");
        try {
            User::findOrFail(2)->update(['estado'=>0]);
            self::fail('Audit failure ignored');
        } catch (\Illuminate\Database\QueryException $e) {
            self::assertSame(1, (int) User::findOrFail(2)->estado);
        } finally { DB::unprepared('DROP TRIGGER sgi_audit_fail'); }
    }

    public function test_concurrent_identity_deactivations_preserve_one_administrator(): void
    {
        $this->manager()->bootstrap(1, 'sgi_persistence_test', 'Synthetic bootstrap');
        $this->login(1);
        $this->manager()->change(Auth::guard(), 'assign', ['user_id'=>2,'roles'=>[DB::table('sgi_roles')->value('id')]], 'Second admin');
        $process = null; $pipes = [];
        try {
            DB::transaction(function () use (&$process, &$pipes) {
                User::findOrFail(2)->update(['estado'=>0]);
                $process = proc_open([PHP_BINARY, base_path('tests/Integration/Sgi/identity-worker.php')], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
                stream_set_timeout($pipes[1], 10);
                $id = (int) fgets($pipes[1]);
                self::assertGreaterThan(0, $id);
                $deadline = microtime(true) + 10;
                do {
                    $waiting = (int) DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id=? AND trx_state='LOCK WAIT'", [$id])->n;
                    if ($waiting) break;
                    usleep(200000);
                } while (microtime(true) < $deadline);
                self::assertSame(1, $waiting);
            });
            self::assertSame('protected', trim(stream_get_contents($pipes[1])));
            $errors = stream_get_contents($pipes[2]);
            foreach ($pipes as $pipe) fclose($pipe);
            $pipes = [];
            self::assertSame(0, proc_close($process), $errors); $process = null;
            self::assertSame(1, (int) User::findOrFail(1)->estado);
            self::assertSame(0, (int) User::findOrFail(2)->estado);
        } finally {
            if (is_resource($process)) { proc_terminate($process); proc_close($process); }
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        }
    }
    public function test_http_custom_roles_multiple_assignments_revocation_and_ti(): void
    {
        $this->postJson('/sgi/security',[])->assertUnauthorized();
        $this->login(3); $this->postJson('/sgi/security',[])->assertForbidden();
        self::assertTrue(\Illuminate\Support\Facades\Gate::allows('access-panel'));
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        $this->login(1);
        $this->getJson('/sgi/security')->assertOk()->assertJsonPath('permissions.0','sgi.access');
        self::assertFalse(\Illuminate\Support\Facades\Gate::allows('access-panel'));
        $read=$this->postJson('/sgi/security',['action'=>'role','name'=>'Custom reader','permissions'=>['sgi.access','sgi.read'],'reason'=>'Create role'])->assertOk()->json('id');
        $write=$this->postJson('/sgi/security',['action'=>'role','name'=>'Custom executor','permissions'=>['sgi.execute'],'reason'=>'Create role'])->assertOk()->json('id');
        $this->postJson('/sgi/security',['action'=>'assign','user_id'=>2,'roles'=>[$read,$write],'reason'=>'Assign two roles'])->assertOk();
        $this->login(2);
        $access=app(SgiAccess::class); self::assertTrue($access->allows(Auth::user(),'sgi.execute'));
        $this->postJson('/sgi/security',['action'=>'role','name'=>'Escalation','permissions'=>['sgi.security.manage'],'reason'=>'Attempt'])->assertForbidden();
        $this->login(1);
        $this->postJson('/sgi/security',['action'=>'role','name'=>'Invalid','permissions'=>['ti.admin'],'reason'=>'Attempt'])->assertUnprocessable();
        $this->postJson('/sgi/security',['action'=>'assign','user_id'=>1,'roles'=>[],'reason'=>'Last admin'])->assertUnprocessable();
        $this->postJson('/sgi/security',['action'=>'assign','user_id'=>2,'roles'=>[],'reason'=>'Revoke'])->assertOk();
        $this->login(2); self::assertFalse($access->allows(Auth::user(),'sgi.read'));
        self::assertSame('usuario_sistema:1',DB::table('sgi_access_audit')->orderByDesc('id')->value('actor_reference'));
        $this->login(1); DB::table('usuarios_sistema')->where('id',1)->update(['estado'=>0]);
        $this->postJson('/sgi/security',[])->assertForbidden();
    }
    public function test_bootstrap_once_audit_failure_rolls_back_and_last_admin_role_protected(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        try {$this->manager()->bootstrap(2,'sgi_persistence_test','Again');self::fail('Bootstrap repeated');}catch(\DomainException $e){self::assertSame(1,DB::table('sgi_access_audit')->count());}
        $this->login(1);
        $role=DB::table('sgi_roles')->value('id');
        $this->postJson('/sgi/security',['action'=>'role','id'=>$role,'name'=>'Remove admin','permissions'=>['sgi.access'],'reason'=>'Attempt'])->assertUnprocessable();
        self::assertTrue(app(SgiAccess::class)->allows(Auth::user(),'sgi.security.manage'));
        $this->postJson('/sgi/security',['action'=>'delete','id'=>$role,'reason'=>'Last admin role'])->assertUnprocessable();
        DB::unprepared("CREATE TRIGGER sgi_audit_fail BEFORE INSERT ON sgi_access_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit unavailable'");
        try {$this->manager()->change(Auth::guard(),'role',['name'=>'Must rollback','permissions'=>['sgi.access']],'Fault');self::fail('Audit failure ignored');}
        catch(\Illuminate\Database\QueryException $e){self::assertFalse(DB::table('sgi_roles')->where('name','Must rollback')->exists());}
        finally{DB::unprepared('DROP TRIGGER sgi_audit_fail');}
        self::assertSame(1,DB::table('sgi_access_audit')->count());
    }

    public function test_concurrent_revocation_waits_for_authorized_transaction(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        $this->login(1);
        $role=$this->manager()->change(Auth::guard(),'role',['name'=>'Worker','permissions'=>['sgi.access','sgi.execute']],'Create');
        $this->manager()->change(Auth::guard(),'assign',['user_id'=>2,'roles'=>[$role]],'Assign');
        $this->login(2);
        $process=null; $pipes=[];
        try {
            app(SgiAccess::class)->authorized(Auth::guard(),'sgi.execute',function($actor) use (&$process,&$pipes) {
                self::assertSame('usuario_sistema:2',$actor);
                $process=proc_open([PHP_BINARY,base_path('tests/Integration/Sgi/revoke-worker.php')],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                stream_set_timeout($pipes[1],10);
                $id=(int)fgets($pipes[1]);self::assertGreaterThan(0,$id);
                $deadline=microtime(true)+10;
                do {
                    $waiting=(int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id=? AND trx_state='LOCK WAIT'",[$id])->n;
                    if($waiting) break;
                    usleep(200000);
                } while(microtime(true)<$deadline);
                self::assertSame(1,$waiting);
            });
            self::assertSame('revoked',trim(stream_get_contents($pipes[1])));
            $errors=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$pipes=[];
            self::assertSame(0,proc_close($process),$errors);$process=null;
            self::assertFalse(app(SgiAccess::class)->allows(Auth::user(),'sgi.execute'));
        } finally {
            if(is_resource($process)) {proc_terminate($process);proc_close($process);}
            foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
        }
    }

    public function test_delegation_cannot_escalate_and_csrf_is_required(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        $this->login(1);
        $role=$this->manager()->change(Auth::guard(),'role',['name'=>'Access manager only','permissions'=>['sgi.access','sgi.security.manage']],'Create');
        $this->manager()->change(Auth::guard(),'assign',['user_id'=>2,'roles'=>[$role]],'Delegate');
        $this->login(2);
        $this->postJson('/sgi/security',['action'=>'role','name'=>'Escalate','permissions'=>['sgi.access','sgi.reverse'],'reason'=>'Attempt'])->assertForbidden();
        $this->postJson('/sgi/security',['action'=>'assign','user_id'=>2,'roles'=>[DB::table('sgi_roles')->where('name','Initial SGI administrator')->value('id')],'reason'=>'Attempt'])->assertForbidden();
        // A second administrator can relinquish their own assignment, but the last cannot.
        $this->postJson('/sgi/security',['action'=>'assign','user_id'=>2,'roles'=>[],'reason'=>'Relinquish'])->assertOk();
        $this->login(1);
        $this->postJson('/sgi/security',['action'=>'assign','user_id'=>1,'roles'=>[],'reason'=>'Last'])->assertUnprocessable();
        $this->app['env']='local'; // Exercise actual CSRF middleware, normally bypassed by Laravel tests.
        try {$this->postJson('/sgi/security',['action'=>'assign','user_id'=>2,'roles'=>[],'reason'=>'No token'])->assertStatus(419);}
        finally {$this->app['env']='testing';}
    }

    public function test_bootstrap_requires_explicit_target_and_console_confirmation(): void
    {
        try {$this->manager()->bootstrap(1,'other_database','Attempt');self::fail('Wrong target accepted');}
        catch (\DomainException $e) {self::assertSame(0,DB::table('sgi_user_roles')->count());}
        $this->artisan('sgi:bootstrap-admin',['user'=>'1','--database'=>'sgi_persistence_test','--reason'=>'Test refusal'])
            ->expectsConfirmation('Authorize initial SGI administrator 1 on sgi_persistence_test?',false)
            ->assertExitCode(1);
        self::assertSame(0,DB::table('sgi_access_audit')->count());
    }
}
