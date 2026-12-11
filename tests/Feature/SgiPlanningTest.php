<?php

namespace Tests\Feature;

use App\Models\User;
use App\Security\Sgi\RoleAdministration;
use App\Services\Sgi\PlanningService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

final class SgiPlanningTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('SGI_TEST_DATABASE')!=='sgi_persistence_test') throw new \RuntimeException('Isolated database required');
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32)),'database.default'=>'mysql',
            'database.connections.mysql'=>['driver'=>'mysql','host'=>'sgi-persistence-test-db','database'=>'sgi_persistence_test','username'=>'root','password'=>'isolated-test','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>''],
            'session.driver'=>'array','cache.default'=>'array']);
        DB::purge('mysql');
        self::assertSame('sgi_persistence_test',DB::selectOne('SELECT DATABASE() AS name')->name);
        self::assertSame([],DB::select('SHOW TABLES'));
        Schema::create('usuarios_sistema',function(Blueprint $t){$t->unsignedBigInteger('id')->primary();$t->string('nombre');$t->string('correo');$t->string('password_hash');$t->string('rol');$t->integer('estado');$t->timestamp('ultimo_acceso')->nullable();$t->timestamps();});
        foreach ([1,2] as $id) DB::table('usuarios_sistema')->insert(['id'=>$id,'nombre'=>'Persona sintética','correo'=>"test$id@example.test",'password_hash'=>bcrypt('test-password'),'rol'=>$id===1?'viewer':'admin','estado'=>1]);
        foreach (glob(database_path('migrations/sgi/*.php')) as $file) (require $file)->up();
        app(RoleAdministration::class)->bootstrap(1,'sgi_persistence_test','Synthetic fixture');
        $this->actingAs(User::findOrFail(1));
    }

    protected function tearDown(): void
    {
        foreach (['sgi_planning_audit','sgi_activity_context','sgi_proposals','sgi_plans','sgi_elements','sgi_quantity_events','sgi_activities',
            'sgi_user_roles','sgi_role_permissions','sgi_roles','sgi_security_state','sgi_access_audit','sgi_memberships','usuarios_sistema'] as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    private function service(): PlanningService { return app(PlanningService::class); }
    private function element(): array { return ['version'=>0,'name'=>'Botiquines de prueba','mode'=>'quantity','quantity'=>2,'active'=>1,'reason'=>'Alta sintética']; }
    private function plan(int $element): array
    {
        return ['version'=>0,'element_id'=>$element,'intervention'=>'Inspección','responsible'=>'Responsable sintético','quantity'=>2,
            'anchor'=>'2026-01-01','until'=>null,'rule'=>['mode'=>'calendar','months'=>range(1,12),'slots'=>[[1,15],[16,31]]],
            'document_policy'=>'closure','active'=>1,'reason'=>'Alta sintética'];
    }
    private function setupPlan(): int
    {
        return $this->service()->savePlan(Auth::guard(),$this->plan($this->service()->saveElement(Auth::guard(),$this->element())));
    }

    public function test_complete_http_flow_adjusts_confirms_and_reads_without_get_writes(): void
    {
        $this->get('/')->assertRedirect(route('sgi.index'));
        $this->post(route('sgi.elements.save'),$this->element())->assertRedirect();
        $p=$this->plan((int)DB::table('sgi_elements')->value('id')); unset($p['rule']); $p['frequency']='twice_monthly';
        $this->post(route('sgi.plans.save'),$p)->assertRedirect();
        $this->get('/sgi')->assertOk()->assertSee('Cronograma SGI')->assertSee('Botiquines de prueba')
            ->assertSee('Cambiar de módulo')->assertSee('Módulo SGI')->assertSee('data-app-sidebar-toggle',false)
            ->assertSee('Menú SGI')->assertSee('href="'.route('sgi.index').'#plans"',false)
            ->assertDontSee('Notificaciones</span>',false)->assertDontSee('Módulo TI</strong>',false);
        self::assertSame(0,DB::table('sgi_activities')->count());
        $response=$this->post(route('sgi.propose'),['year'=>2026])->assertRedirect();
        $id=DB::table('sgi_proposals')->value('id');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('24 ocurrencias');
        $proposal=$this->service()->proposal(Auth::guard(),$id); self::assertCount(24,$proposal->rows);
        self::assertArrayNotHasKey('rule',reset($proposal->rows)['plan']);
        $key=array_key_first($proposal->rows);
        $this->post(route('sgi.adjust',[$id,$key]),['version'=>0,'scheduled_start'=>'2026-01-02','scheduled_end'=>'2026-01-14','included'=>1,'reason'=>'Ajuste manual'])->assertRedirect();
        $this->post(route('sgi.confirm',$id),['version'=>1,'reason'=>'Revisión completa'])->assertRedirect(route('sgi.index',['year'=>2026]));
        self::assertSame(24,DB::table('sgi_activities')->count());
        self::assertSame('2026-01-01',DB::table('sgi_activities')->orderBy('id')->value('starts_on'));
        self::assertSame('2026-01-02',DB::table('sgi_activity_context')->orderBy('activity_id')->value('scheduled_start'));
        $audit=DB::table('sgi_planning_audit')->count();
        $this->get('/sgi?year=2026&month=2')->assertOk()->assertSee('2026-02-28');
        self::assertSame($audit,DB::table('sgi_planning_audit')->count());
        $again=$this->service()->propose(Auth::guard(),2026); self::assertSame([],$this->service()->proposal(Auth::guard(),$again)->rows);
        $this->post(route('sgi.confirm',$id),['version'=>1,'reason'=>'Repeated'])->assertSessionHasErrors();
    }

    public function test_stale_proposal_and_stale_catalog_update_are_rejected(): void
    {
        $plan=$this->setupPlan(); $id=$this->service()->propose(Auth::guard(),2026);
        $data=$this->plan((int)DB::table('sgi_plans')->value('element_id')); $data['id']=$plan; $data['version']=1; $data['responsible']='Otro responsable';
        $this->service()->savePlan(Auth::guard(),$data);
        $this->get(route('sgi.proposal',$id))->assertOk()->assertSee('desactualizada');
        $this->post(route('sgi.confirm',$id),['version'=>0,'reason'=>'Stale'])->assertSessionHasErrors();
        $this->post(route('sgi.plans.save'),$data)->assertSessionHasErrors();
        self::assertSame(0,DB::table('sgi_activities')->count());
    }

    public function test_duplicate_proposals_and_audit_failure_cannot_leave_partial_activities(): void
    {
        $this->setupPlan(); $id=$this->service()->propose(Auth::guard(),2026); $other=$this->service()->propose(Auth::guard(),2026);
        DB::unprepared("CREATE TRIGGER sgi_planning_fail BEFORE INSERT ON sgi_planning_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit unavailable'");
        try { $this->service()->confirm(Auth::guard(),$id,0,'Test rollback'); self::fail('Audit failure ignored'); }
        catch (\Illuminate\Database\QueryException $e) { self::assertSame(0,DB::table('sgi_activities')->count()); self::assertSame('draft',DB::table('sgi_proposals')->where('id',$id)->value('status')); }
        finally { DB::unprepared('DROP TRIGGER sgi_planning_fail'); }
        $this->service()->confirm(Auth::guard(),$id,0,'Confirm');
        $this->post(route('sgi.confirm',$other),['version'=>0,'reason'=>'Duplicate'])->assertSessionHasErrors();
        self::assertSame(24,DB::table('sgi_activity_context')->count());
    }

    public function test_permissions_revocation_csrf_and_ti_independence(): void
    {
        $this->actingAs(User::findOrFail(2));
        $this->get('/sgi')->assertForbidden(); $this->post(route('sgi.elements.save'),$this->element())->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        $role=app(RoleAdministration::class)->change(Auth::guard(),'role',['name'=>'Reader','permissions'=>['sgi.access','sgi.read']],'Reader');
        app(RoleAdministration::class)->change(Auth::guard(),'assign',['user_id'=>2,'roles'=>[$role]],'Read');
        $this->actingAs(User::findOrFail(2)); $this->get('/sgi')->assertOk();
        $this->post(route('sgi.propose'),['year'=>2026])->assertForbidden();
        $this->app['env']='local';
        try { $this->post(route('sgi.propose'),['year'=>2026])->assertStatus(419); } finally { $this->app['env']='testing'; }
        $this->actingAs(User::findOrFail(1)); app(RoleAdministration::class)->change(Auth::guard(),'assign',['user_id'=>2,'roles'=>[]],'Revoke');
        $this->actingAs(User::findOrFail(2)); $this->get('/sgi')->assertForbidden();
        Auth::logout(); $this->get('/sgi')->assertRedirect(route('login.form'));
    }

    public function test_snapshot_is_preserved_when_plan_and_element_are_updated(): void
    {
        $plan=$this->setupPlan(); $id=$this->service()->propose(Auth::guard(),2026); $this->service()->confirm(Auth::guard(),$id,0,'Confirm');
        $element=(int)DB::table('sgi_elements')->value('id');
        $v=$this->element()+['id'=>$element]; $v['version']=1; $v['name']='Nuevo nombre'; $this->service()->saveElement(Auth::guard(),$v);
        $v=$this->plan($element)+['id'=>$plan]; $v['version']=1; $v['quantity']=1; $v['responsible']='Nueva persona'; $this->service()->savePlan(Auth::guard(),$v);
        $this->get('/sgi?year=2026')->assertOk()->assertSee('Botiquines de prueba')->assertSee('Responsable sintético');
        self::assertSame(2,(int)DB::table('sgi_activities')->value('original_quantity'));
        $v['version']=2; $v['anchor']='2026-02-01';
        $this->post(route('sgi.plans.save'),$v)->assertSessionHasErrors();
    }

    public function test_invalid_rules_and_quantities_are_rejected_without_partial_writes(): void
    {
        $v=$this->element(); $v['mode']='individual';
        $this->post(route('sgi.elements.save'),$v)->assertSessionHasErrors();
        $id=$this->service()->saveElement(Auth::guard(),$this->element()); $p=$this->plan($id);
        $p['rule']['slots']=[[28,28],[31,31]];
        $this->post(route('sgi.plans.save'),$p)->assertSessionHasErrors();
        $p=$this->plan($id); $p['quantity']=3;
        $this->post(route('sgi.plans.save'),$p)->assertSessionHasErrors();
        self::assertSame(0,DB::table('sgi_plans')->count());
    }

    public function test_review_exclusion_and_stale_adjustment_preserve_original_proposal(): void
    {
        $this->setupPlan(); $id=$this->service()->propose(Auth::guard(),2026);
        $proposal=$this->service()->proposal(Auth::guard(),$id); $key=array_key_first($proposal->rows);
        $v=['version'=>0,'scheduled_start'=>'2026-01-01','scheduled_end'=>'2026-01-15','included'=>0,'reason'=>'Exclude this occurrence'];
        $this->post(route('sgi.adjust',[$id,$key]),$v)->assertRedirect();
        $this->post(route('sgi.adjust',[$id,$key]),$v)->assertSessionHasErrors();
        self::assertTrue($proposal->rows[$key]['included']);
        self::assertFalse($this->service()->proposal(Auth::guard(),$id)->rows[$key]['included']);
        self::assertSame(23,$this->service()->confirm(Auth::guard(),$id,1,'Confirm selected'));
    }

    public function test_custom_calendar_dates_edit_views_and_inactive_elements(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $p=$this->plan($element); unset($p['rule']);
        $p+=['frequency'=>'calendar','months'=>'3,9','slots'=>'1-31'];
        $this->post(route('sgi.plans.save'),$p)->assertRedirect();
        $plan=DB::table('sgi_plans')->value('id');
        $this->get('/sgi?plan_edit='.$plan)->assertOk()->assertSee('Editar plan');
        $this->get('/sgi?element_edit='.$element)->assertOk()->assertSee('Editar elemento');
        $id=$this->service()->propose(Auth::guard(),2026);
        self::assertCount(2,$this->service()->proposal(Auth::guard(),$id)->rows);
        $p['frequency']='dates'; $p['dates']='2026-12-10,2026-12-10,2026-02-01';
        $this->post(route('sgi.plans.save'),$p)->assertRedirect();
        $id=$this->service()->propose(Auth::guard(),2026);
        self::assertCount(4,$this->service()->proposal(Auth::guard(),$id)->rows);
        $v=$this->element()+['id'=>$element]; $v['version']=1; $v['active']=0;
        $this->service()->saveElement(Auth::guard(),$v);
        $id=$this->service()->propose(Auth::guard(),2026);
        self::assertSame([],$this->service()->proposal(Auth::guard(),$id)->rows);
    }

    public function test_concurrent_proposals_cannot_confirm_the_same_occurrences(): void
    {
        $this->setupPlan(); $first=$this->service()->propose(Auth::guard(),2026); $second=$this->service()->propose(Auth::guard(),2026);
        $process=null; $pipes=[];
        try {
            DB::transaction(function () use ($first,$second,&$process,&$pipes) {
                $this->service()->confirm(Auth::guard(),$first,0,'First confirmation');
                $process=proc_open([PHP_BINARY,base_path('tests/Integration/Sgi/planning-worker.php'),$second],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                stream_set_timeout($pipes[1],10); $id=(int)fgets($pipes[1]); self::assertGreaterThan(0,$id);
                $deadline=microtime(true)+10;
                do {
                    $waiting=(int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id=? AND trx_state='LOCK WAIT'",[$id])->n;
                    if ($waiting) break;
                    usleep(200000);
                } while (microtime(true)<$deadline);
                self::assertSame(1,$waiting);
            });
            self::assertSame('rejected',trim(stream_get_contents($pipes[1])));
            $errors=stream_get_contents($pipes[2]); foreach($pipes as $pipe) fclose($pipe); $pipes=[];
            self::assertSame(0,proc_close($process),$errors); $process=null;
            self::assertSame(24,DB::table('sgi_activities')->count());
            self::assertSame('draft',DB::table('sgi_proposals')->where('id',$second)->value('status'));
        } finally {
            if(is_resource($process)){proc_terminate($process);proc_close($process);}
            foreach($pipes as $pipe) if(is_resource($pipe)) fclose($pipe);
        }
    }
}
