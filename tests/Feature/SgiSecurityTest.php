<?php
namespace Tests\Feature;

use App\Models\User;
use App\Security\Sgi\RoleAdministration;
use App\Security\Sgi\SgiAccess;
use App\Services\AccountAdministration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        Schema::create('usuarios_sistema',function(Blueprint $t){$t->bigIncrements('id');$t->string('nombre');$t->string('correo');$t->string('password_hash');$t->string('rol');$t->integer('estado');$t->timestamp('ultimo_acceso')->nullable();$t->timestamps();});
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

    public function test_access_accounts_can_be_created_by_authorized_module_admins_without_inventory_records(): void
    {
        $this->login(3);
        $tiId=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Cuenta TI','correo'=>' TI.New@example.com ','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'ti','ti_role'=>'admin',
        ]);
        self::assertSame('ti.new@example.com',DB::table('usuarios_sistema')->where('id',$tiId)->value('correo'));
        self::assertSame('admin',DB::table('usuarios_sistema')->where('id',$tiId)->value('rol'));
        self::assertTrue(Hash::check('Secure-passphrase-2026',DB::table('usuarios_sistema')->where('id',$tiId)->value('password_hash')));
        self::assertSame(1,DB::table('sgi_access_audit')->where('after_state','like','%"action":"account_created"%')->count());

        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');$this->login(1);
        $role=$this->manager()->change(Auth::guard(),'role',['name'=>'SGI reader','permissions'=>['sgi.access','sgi.read']],'Synthetic role');
        $sgiId=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Cuenta SGI','correo'=>'sgi.new@example.test','password'=>'Other-passphrase-2026','password_confirmation'=>'Other-passphrase-2026','module'=>'sgi','roles'=>[$role],
        ]);
        self::assertSame([$role],DB::table('sgi_user_roles')->where('user_id',$sgiId)->pluck('role_id')->all());
        self::assertSame('usuario',DB::table('usuarios_sistema')->where('id',$sgiId)->value('rol'));
        self::assertFalse(Schema::hasTable('usuarios'));
        self::assertSame(2,DB::table('sgi_access_audit')->where('after_state','like','%"action":"account_created"%')->count());
        DB::table('usuarios_sistema')->where('id',3)->update(['rol'=>'superadmin']);
        $this->login(3);
        self::assertTrue(app(AccountAdministration::class)->canCreateSgi(Auth::guard()));
        self::assertNotEmpty(app(AccountAdministration::class)->rolesFor(Auth::guard()));
        $bothId=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Cuenta integral','correo'=>'both@example.test','password'=>'Third-passphrase-2026','password_confirmation'=>'Third-passphrase-2026','module'=>'both','ti_role'=>'admin','roles'=>[$role],
        ]);
        self::assertSame('admin',DB::table('usuarios_sistema')->where('id',$bothId)->value('rol'));
        self::assertSame([$role],DB::table('sgi_user_roles')->where('user_id',$bothId)->pluck('role_id')->all());
        self::assertSame(3,DB::table('sgi_access_audit')->where('after_state','like','%"action":"account_created"%')->count());
        $superId=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Cuenta superadmin','correo'=>'super.new@example.test','password'=>'Super-passphrase-2026','password_confirmation'=>'Super-passphrase-2026','module'=>'ti','ti_role'=>'superadmin',
        ]);
        self::assertSame('superadmin',DB::table('usuarios_sistema')->where('id',$superId)->value('rol'));
        $this->login(1);
        $this->get(route('panel.configuracion.cuentas'))->assertOk()->assertSee('Usuarios registrados')
            ->assertSee('Cuenta SGI')->assertSee('aria-controls="app-module-panel-config"',false)
            ->assertSee('aria-current="page"',false)->assertDontSee('Acceso inicial');
        $this->login(3);
        $this->post(route('panel.configuracion.cuentas.store'),[
            'nombre'=>'Cuenta por formulario','correo'=>'form@example.test','password'=>'Fourth-passphrase-2026','password_confirmation'=>'Fourth-passphrase-2026','functional_role'=>'admin_ti',
        ])->assertRedirect(route('panel.configuracion.cuentas'));
        self::assertSame('admin',DB::table('usuarios_sistema')->where('correo','form@example.test')->value('rol'));
        $this->post(route('login.store'),['correo'=>'form@example.test','password'=>'Fourth-passphrase-2026'])->assertRedirect();
        $this->assertAuthenticatedAs(User::where('correo','form@example.test')->firstOrFail());
    }

    public function test_account_creation_rejects_cross_module_and_elevated_role_grants(): void
    {
        $this->login(3);
        try {
            app(AccountAdministration::class)->create(Auth::guard(),[
                'nombre'=>'Escalada','correo'=>'elevate@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'ti','ti_role'=>'superadmin',
            ]);
            self::fail('TI admin must not grant superadmin.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            self::assertSame(3,DB::table('usuarios_sistema')->count());
        }
        $this->post(route('panel.configuracion.cuentas.store'),[
            'nombre'=>'Escalada web','correo'=>'web-elevate@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','functional_role'=>'superadmin','module'=>'both','ti_role'=>'superadmin','roles'=>[1],
        ])->assertForbidden();
        self::assertSame(3,DB::table('usuarios_sistema')->count());

        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');$this->login(3);
        try {
            app(AccountAdministration::class)->create(Auth::guard(),[
                'nombre'=>'Escalada SGI','correo'=>'sgi-elevate@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'sgi','roles'=>[1],
            ]);
            self::fail('TI admin must not grant SGI roles.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            self::assertSame(3,DB::table('usuarios_sistema')->count());
            self::assertSame(0,DB::table('sgi_user_roles')->where('user_id','>',3)->count());
        }
        $this->login(2);
        $this->get(route('panel.configuracion.cuentas'))->assertForbidden();
        $this->post(route('panel.configuracion.cuentas.store'),[])->assertForbidden();
    }

    public function test_functional_roles_follow_actor_scope_and_superadministrator_can_access_both_modules(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        $this->login(1);
        $sgiAdmin=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Administradora SGI','correo'=>'sgi.admin@example.test',
            'password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026',
            'functional_role'=>'admin_sgi',
        ]);
        self::assertSame('usuario',DB::table('usuarios_sistema')->where('id',$sgiAdmin)->value('rol'));
        self::assertTrue(DB::table('sgi_user_roles')->where('user_id',$sgiAdmin)->exists());
        $this->login($sgiAdmin);
        $this->get(route('panel.configuracion.cuentas'))->assertOk()
            ->assertSee('Administrador SGI')->assertDontSee('value="superadmin"',false)
            ->assertDontSee('value="admin_ti"',false);
        $this->post(route('panel.configuracion.cuentas.store'),[
            'nombre'=>'Escalada','correo'=>'escalation@example.test','password'=>'Secure-passphrase-2026',
            'password_confirmation'=>'Secure-passphrase-2026','functional_role'=>'admin_ti',
        ])->assertForbidden();
        self::assertFalse(DB::table('usuarios_sistema')->where('correo','escalation@example.test')->exists());

        DB::table('usuarios_sistema')->where('id',3)->update(['rol'=>'superadmin']);
        $this->login(3);
        self::assertTrue(app(SgiAccess::class)->allows(Auth::user(),'sgi.read'));
        self::assertTrue(app(SgiAccess::class)->allows(Auth::user(),'sgi.security.manage'));
        $this->get(route('panel.configuracion.cuentas'))->assertOk()
            ->assertSee('value="superadmin"',false)
            ->assertSee('value="admin_ti"',false)
            ->assertSee('value="admin_sgi"',false);
    }

    public function test_users_modal_http_creation_and_privilege_restrictions(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        DB::table('usuarios_sistema')->where('id',3)->update(['rol'=>'superadmin']);
        $this->login(3);
        foreach (['superadmin','admin_ti','admin_sgi'] as $role) {
            $this->post(route('panel.configuracion.cuentas.store'),[
                'nombre'=>'Usuario '.$role,'correo'=>$role.'@example.test',
                'password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026',
                'functional_role'=>$role,
            ])->assertRedirect(route('panel.configuracion.cuentas'))->assertSessionHas('panel_message','Usuario creado correctamente');
            self::assertTrue(DB::table('usuarios_sistema')->where('correo',$role.'@example.test')->exists());
        }
        $this->from(route('panel.configuracion.cuentas'))->post(route('panel.configuracion.cuentas.store'),[
            'nombre'=>'Nombre conservado','correo'=>'invalid','functional_role'=>'admin_ti',
            'password'=>'Secure-passphrase-2026','password_confirmation'=>'Otra contraseña',
        ])->assertSessionHasErrors(['correo','password'])->assertSessionHasInput('nombre','Nombre conservado');
        self::assertNull(session()->getOldInput('password'));
        self::assertNull(session()->getOldInput('password_confirmation'));
        $this->get(route('panel.configuracion.cuentas'))->assertOk()->assertSee('Nombre conservado')
            ->assertSee('aria-hidden="false"',false)->assertSee('+ Crear usuario');
        $ti=DB::table('usuarios_sistema')->where('correo','admin_ti@example.test')->value('id');
        $this->login($ti);
        $this->post(route('panel.configuracion.cuentas.store'),[
            'nombre'=>'Escalada','correo'=>'escalada@example.test','functional_role'=>'superadmin',
            'password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026',
        ])->assertForbidden();
        self::assertFalse(DB::table('usuarios_sistema')->where('correo','escalada@example.test')->exists());
    }

    public function test_sgi_account_roles_cannot_exceed_the_creators_permissions(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        $this->login(1);
        $fullRole=(int)DB::table('sgi_roles')->value('id');
        $this->manager()->change(Auth::guard(),'assign',['user_id'=>2,'roles'=>[$fullRole]],'Retain another SGI administrator');
        $limitedRole=$this->manager()->change(Auth::guard(),'role',[
            'name'=>'Limited SGI administrator','permissions'=>['sgi.access','sgi.read','sgi.security.manage'],
        ],'Restrict account delegation');
        $this->manager()->change(Auth::guard(),'assign',['user_id'=>1,'roles'=>[$limitedRole]],'Restrict account delegation');
        $this->login(1);

        self::assertSame([$limitedRole],array_map(fn($role)=>(int)$role->id,app(AccountAdministration::class)->rolesFor(Auth::guard())));
        try {
            app(AccountAdministration::class)->create(Auth::guard(),[
                'nombre'=>'Cuenta fuera de alcance','correo'=>'outside.scope@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'sgi','roles'=>[$fullRole],
            ]);
            self::fail('An SGI administrator must not grant permissions they do not hold.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            self::assertSame(3,DB::table('usuarios_sistema')->count());
        }

        $id=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Cuenta dentro de alcance','correo'=>'within.scope@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'sgi','roles'=>[$limitedRole],
        ]);
        self::assertSame([$limitedRole],DB::table('sgi_user_roles')->where('user_id',$id)->pluck('role_id')->all());
    }

    public function test_account_creation_supports_legacy_identity_tables_without_eloquent_timestamps(): void
    {
        Schema::table('usuarios_sistema',function(Blueprint $table){$table->dropColumn(['created_at','updated_at']);});
        $this->login(3);
        $id=app(AccountAdministration::class)->create(Auth::guard(),[
            'nombre'=>'Cuenta legacy','correo'=>'legacy.account@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'ti','ti_role'=>'admin',
        ]);
        self::assertSame('admin',DB::table('usuarios_sistema')->where('id',$id)->value('rol'));
        self::assertSame('legacy.account@example.test',DB::table('usuarios_sistema')->where('id',$id)->value('correo'));
    }

    public function test_account_creation_rejects_duplicate_email_and_invalid_password_confirmation(): void
    {
        $this->login(3);
        $base=['nombre'=>'Cuenta inválida','correo'=>'test1@example.test','password'=>'Secure-passphrase-2026','password_confirmation'=>'Secure-passphrase-2026','module'=>'ti','ti_role'=>'admin'];
        foreach ([
            $base,
            array_replace($base,['correo'=>'valid@example.test','password_confirmation'=>'Different-passphrase-2026']),
            array_replace($base,['correo'=>'empty@example.test','password'=>'','password_confirmation'=>'']),
        ] as $input) {
            try {
                app(AccountAdministration::class)->create(Auth::guard(),$input);
                self::fail('Invalid account data must be rejected.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertNotEmpty($e->errors());
                self::assertSame(3,DB::table('usuarios_sistema')->count());
            }
        }
    }

    public function test_user_creation_accepts_short_password_and_keeps_hashing(): void
    {
        $this->login(3);
        $this->post(route('panel.configuracion.cuentas.store'),[
            'nombre'=>'Clave corta','correo'=>'short@example.test','functional_role'=>'admin_ti',
            'password'=>'x','password_confirmation'=>'x',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.configuracion.cuentas'));
        self::assertTrue(Hash::check('x',DB::table('usuarios_sistema')->where('correo','short@example.test')->value('password_hash')));
    }

    public function test_user_edit_preserves_password_checks_duplicates_and_audits(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        DB::table('usuarios_sistema')->where('id',3)->update(['rol'=>'superadmin']);$this->login(3);
        $before=DB::table('usuarios_sistema')->where('id',2)->value('password_hash');
        $input=['nombre'=>'Nombre editado','correo'=>'editado@example.test','functional_role'=>'preserve','estado'=>1,'password'=>'','password_confirmation'=>''];
        $this->get(route('panel.configuracion.cuentas',['edit'=>2]))->assertOk()->assertSee('Editar usuario')->assertDontSee($before);
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasNoErrors()->assertSessionHas('panel_message','Usuario actualizado correctamente');
        self::assertSame($before,DB::table('usuarios_sistema')->where('id',2)->value('password_hash'));
        self::assertSame('Nombre editado',DB::table('usuarios_sistema')->where('id',2)->value('nombre'));
        $input['correo']=DB::table('usuarios_sistema')->where('id',3)->value('correo');
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasErrors('correo');
        $input['correo']='editado@example.test';$input['password']='nueva';$input['password_confirmation']='nueva';
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasNoErrors();
        self::assertTrue(Hash::check('nueva',DB::table('usuarios_sistema')->where('id',2)->value('password_hash')));
        $input['password_confirmation']='distinta';
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasErrors('password');
        self::assertTrue(Hash::check('nueva',DB::table('usuarios_sistema')->where('id',2)->value('password_hash')));
        self::assertSame(2,DB::table('sgi_access_audit')->where('after_state','like','%account_updated%')->count());
    }

    public function test_user_edit_role_changes_revocation_and_last_superadmin(): void
    {
        $this->manager()->bootstrap(1,'sgi_persistence_test','Synthetic bootstrap');
        DB::table('usuarios_sistema')->where('id',3)->update(['rol'=>'superadmin']);$this->login(3);
        $input=['nombre'=>'Persona','correo'=>'cambio@example.test','functional_role'=>'admin_sgi','estado'=>1];
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasNoErrors();
        self::assertSame('usuario',DB::table('usuarios_sistema')->where('id',2)->value('rol'));
        $this->login(2);$this->get(route('panel.configuracion.cuentas'))->assertOk();
        $this->post(route('panel.configuracion.cuentas.update',3),$input)->assertForbidden();
        $this->login(3);$input['functional_role']='admin_ti';
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasNoErrors();
        self::assertSame(0,DB::table('sgi_user_roles')->where('user_id',2)->count());
        $this->login(2);$this->get('/sgi')->assertForbidden();
        $this->post(route('panel.configuracion.cuentas.update',3),$input)->assertForbidden();
        $this->login(3);$input['functional_role']='preserve';$input['estado']=0;
        $this->post(route('panel.configuracion.cuentas.update',3),array_replace($input,['correo'=>'super@example.test']))->assertSessionHasErrors('estado');
        self::assertSame(1,(int)DB::table('usuarios_sistema')->where('id',3)->value('estado'));
        $this->post(route('panel.configuracion.cuentas.update',3),array_replace($input,['estado'=>1,'functional_role'=>'admin_ti','correo'=>'super@example.test']))->assertSessionHasErrors('estado');
        self::assertSame('superadmin',DB::table('usuarios_sistema')->where('id',3)->value('rol'));
        $this->post(route('panel.configuracion.cuentas.update',2),$input)->assertSessionHasNoErrors();
        $this->login(2);$this->get(route('panel.configuracion.cuentas'))->assertForbidden();
    }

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
