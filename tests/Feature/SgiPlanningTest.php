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
        foreach (['sgi_cycle_origins','sgi_execution_reversals','sgi_space_movements','sgi_space_operations','sgi_element_notes','sgi_executions','sgi_schedules','sgi_planning_audit','sgi_activity_context','sgi_proposals','sgi_plans','sgi_elements','sgi_spaces','sgi_quantity_events','sgi_activities',
            'sgi_user_roles','sgi_role_permissions','sgi_roles','sgi_security_state','sgi_access_audit','sgi_memberships','usuarios_sistema'] as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    private function spaces(): \App\Services\Sgi\SpaceService { return app(\App\Services\Sgi\SpaceService::class); }

    public function test_bulk_plan_assignment_preserves_individual_dates_and_is_idempotent(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $space=$this->newSpace('Sala asignación múltiple');
        $ids=$this->spaces()->addUnits(Auth::guard(),$this->spaceInput($space));
        $input=['request_id'=>(string)\Illuminate\Support\Str::uuid(),'element_ids'=>[$ids[0],$ids[1]],
            'versions'=>[$ids[0]=>1,$ids[1]=>1],'date_mode'=>'individual',
            'unit_dates'=>[$ids[0]=>'2026-10-10',$ids[1]=>'2026-11-12'],
            'initial_reference_type'=>'purchase','intervention'=>'Inspección','frequency'=>'monthly',
            'responsible_process'=>'Mantenimiento','provider_personnel'=>'Personal de prueba'];
        $this->get(route('sgi.index'))->assertOk()->assertSee('Asignar plan')->assertSee('data-bulk-modal',false);
        $this->post(route('sgi.plans.assign'),$input)->assertRedirect()->assertSessionHasNoErrors();
        $plans=DB::table('sgi_plans')->orderBy('element_id')->get();
        self::assertCount(2,$plans);
        self::assertSame('2026-10-10',$plans[0]->anchor);
        self::assertSame('2026-11-12',$plans[1]->anchor);
        self::assertSame([$ids[0],$ids[1]],$plans->pluck('element_id')->map(fn($id)=>(int)$id)->all());
        self::assertSame([1,1],$plans->pluck('quantity')->map(fn($n)=>(int)$n)->all());
        self::assertSame(2,DB::table('sgi_planning_audit')->where('action','plan.saved')->count());
        $this->post(route('sgi.plans.assign'),$input)->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame(2,DB::table('sgi_plans')->count());
        $input['frequency']='annual';
        $this->post(route('sgi.plans.assign'),$input)->assertSessionHasErrors();
        self::assertSame(2,DB::table('sgi_plans')->count());
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.plans.assign'),$input)->assertForbidden();
    }

    public function test_bulk_plan_assignment_rolls_back_on_existing_plan_and_invalid_data(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $space=$this->newSpace('Sala de validación');
        $ids=$this->spaces()->addUnits(Auth::guard(),$this->spaceInput($space));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($ids[1]),['quantity'=>1]));
        $input=['request_id'=>(string)\Illuminate\Support\Str::uuid(),'element_ids'=>[$ids[0],$ids[1]],
            'versions'=>[$ids[0]=>1,$ids[1]=>1],'date_mode'=>'common','anchor'=>'2026-10-10',
            'initial_reference_type'=>'maintenance','intervention'=>'Inspección','frequency'=>'monthly'];
        $this->post(route('sgi.plans.assign'),$input)->assertSessionHasErrors();
        self::assertSame(1,DB::table('sgi_plans')->count());
        self::assertSame(0,DB::table('sgi_space_operations')->where('request_id',$input['request_id'])->count());
        $input['element_ids']=[$ids[0],$ids[2]];
        $input['versions']=[$ids[0]=>1,$ids[2]=>999];
        $this->post(route('sgi.plans.assign'),$input)->assertSessionHasErrors();
        $input['versions'][$ids[2]]=1;
        $input['anchor']='2027-02-30';
        $this->post(route('sgi.plans.assign'),$input)->assertSessionHasErrors();
        self::assertSame(1,DB::table('sgi_plans')->count());
    }

    public function test_bulk_plan_accepts_future_common_and_individual_reference_dates(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $space=$this->newSpace('Sala fechas futuras');
        $ids=$this->spaces()->addUnits(Auth::guard(),$this->spaceInput($space));
        $input=['request_id'=>(string)\Illuminate\Support\Str::uuid(),'element_ids'=>[$ids[0],$ids[1]],
            'versions'=>[$ids[0]=>1,$ids[1]=>1],'date_mode'=>'common','anchor'=>'2027-01-01',
            'initial_reference_type'=>'maintenance','intervention'=>'Inspección','frequency'=>'monthly'];
        $this->post(route('sgi.plans.assign'),$input)->assertRedirect()->assertSessionHasNoErrors();
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();
        $input['element_ids']=[$ids[2]]; $input['versions']=[$ids[2]=>1]; $input['date_mode']='individual'; $input['initial_reference_type']='purchase';
        unset($input['anchor']); $input['unit_dates']=[$ids[2]=>'2027-02-01'];
        $this->post(route('sgi.plans.assign'),$input)->assertRedirect()->assertSessionHasNoErrors();
        $plans=DB::table('sgi_plans')->orderBy('element_id')->get();
        self::assertSame(['2027-01-01','2027-01-01','2027-02-01'],$plans->pluck('anchor')->all());
        $dates=$this->service()->scheduleUnitDates(Auth::guard(),$plans->keyBy('id')->all());
        self::assertSame(['2027-02-01','2027-02-01','2027-03-01'],array_column($dates,'next'));
        self::assertSame([null,null,null],array_column($dates,'last'));
    }

    public function test_sgi_notifications_include_location_activities_and_deduplicate_scheduled_today(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $space=$this->newSpace('Sala notificaciones');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1]));
        $location=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['entry_kind'=>'intervention','unit_count'=>1,'name'=>'Pintura']))[0];
        foreach ([$ids[0],$location] as $id) $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),[
            'quantity'=>1,'anchor'=>'2026-12-14','intervention'=>$id===$location ? 'Mantenimiento de la ubicación' : 'Inspección',
            'rule'=>['mode'=>'interval','unit'=>'years','every'=>1,'start_is_first'=>true],
        ]));
        $rows=collect($this->service()->upcoming(Auth::guard(),'2026-12-14'));
        self::assertCount(2,$rows);
        $this->service()->program(Auth::guard(),$rows->first()->occurrence_key,1,'2026-12-14');
        $data=app(\App\Services\Sgi\NotificationService::class)->collect(Auth::guard(),'2026-12-14');
        self::assertSame(2,$data['total']);
        self::assertCount(2,$data['groups']['upcoming']);
        self::assertCount(1,$data['groups']['today']);
        $this->get(route('sgi.notifications',['category'=>'upcoming']))->assertOk()->assertSee('Pintura')->assertSee('Aire acondicionado')->assertSee('Notificaciones');
        $this->get(route('sgi.notifications',['category'=>'today']))->assertOk()->assertSee('14/12/2026');
        $this->get(route('sgi.notifications',['category'=>'invalid']))->assertSessionHasErrors('category');
        $this->actingAs(User::findOrFail(2));
        $this->get(route('sgi.notifications',['category'=>'today']))->assertForbidden();
    }

    public function test_sgi_notification_date_boundaries_and_cancelled_access(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $space=$this->newSpace('Sala límites');
        foreach (['2026-12-13','2026-12-21','2026-12-22'] as $date) {
            $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1,'name'=>'Equipo '.$date]))[0];
            $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),['quantity'=>1,'anchor'=>$date,
                'rule'=>['mode'=>'interval','unit'=>'years','every'=>1,'start_is_first'=>true]]));
        }
        $data=app(\App\Services\Sgi\NotificationService::class)->collect(Auth::guard(),'2026-12-14');
        self::assertSame(2,$data['total']);
        self::assertCount(1,$data['groups']['overdue']);
        self::assertCount(1,$data['groups']['upcoming']);
        self::assertSame('2026-12-21',$data['groups']['upcoming'][0]['expected']);
        $this->get(route('sgi.notifications',['category'=>'overdue']))->assertOk()->assertSee('Equipo 2026-12-13')->assertDontSee('Equipo 2026-12-21');
        DB::table('usuarios_sistema')->where('id',1)->update(['estado'=>0]);
        $this->get(route('sgi.notifications',['category'=>'overdue']))->assertForbidden();
    }

    public function test_asset_summary_retains_distinct_historical_location_references(): void
    {
        foreach (['Archivo','Recepción'] as $area) {
            $this->service()->saveElement(Auth::guard(),array_replace($this->element(),[
                'name'=>'Silla','mode'=>'individual','quantity'=>1,'space_id'=>null,'area_process'=>$area,'location'=>'Sede central',
            ]));
        }
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>0,'tipo'=>'activos','ubicacion'=>'sin_asignar']))
            ->assertOk()->assertViewHas('totalQuantity',2)->assertSee('referencia histórica: Archivo · Sede central')
            ->assertSee('referencia histórica: Recepción · Sede central')
            ->assertViewHas('inventory',fn ($inventory)=>count($inventory['groups'][0]['locations'])===2);
    }

    public function test_asset_summary_counts_units_filters_locations_and_ignores_plans_and_non_assets(): void
    {
        $a=$this->newSpace('Oficina A'); $b=$this->newSpace('Oficina B');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($a),['unit_count'=>2,'name'=>'Silla']));
        $historical=$this->historicalGroup($b,3,'silla');
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($ids[0]),['quantity'=>1]));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($ids[0]),['quantity'=>1,'intervention'=>'Inspección']));
        $this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Archivador inactivo','active'=>0]));
        $this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Actividad de sala','mode'=>'space','quantity'=>1]));
        $query=['anio'=>2026,'mes'=>0,'tipo'=>'activos'];
        $response=$this->get(route('sgi.dashboard.detail',$query))->assertOk()->assertViewHas('totalQuantity',5)
            ->assertSee('unidades físicas activas en total')->assertSee('5 unidades en los resultados')
            ->assertSee('Oficina A')->assertSee('Oficina B')->assertDontSee('Archivador inactivo')->assertDontSee('Actividad de sala')
            ->assertDontSee('Fecha programada')->assertDontSee('SGI-');
        $response->assertSee('asset-locations-table',false)->assertSee('scope="rowgroup"',false)
            ->assertSee('data-panel-live-search="true"',false)->assertSee('data-panel-live-search-target="#asset-results"',false)
            ->assertSee('data-panel-filter-live-field',false)->assertSee('name="page" value="1"',false)
            ->assertViewHas('inventory',fn ($inventory)=>count($inventory['groups'])===1 && $inventory['groups'][0]['quantity']===5
                && count($inventory['groups'][0]['sites'])===1
                && array_column($inventory['groups'][0]['sites'][0]['locations'],'location')===['Oficina A','Oficina B']
                && array_column($inventory['groups'][0]['sites'][0]['locations'],'quantity')===[2,3]);
        $this->get(route('sgi.dashboard.detail',$query+['q'=>'SIL','ubicacion'=>(string)$b]))->assertOk()
            ->assertViewHas('totalQuantity',3)->assertViewHas('inventory',fn ($inventory)=>$inventory['total']===5)->assertSee('3 unidades en los resultados')
            ->assertSee('name="mes" value="0"',false);
        self::assertSame(5,$this->semesterDashboard(2026,0)['totals']['active_elements']);
        self::assertSame(3,(int)DB::table('sgi_elements')->where('id',$historical)->value('quantity'));
    }

    public function test_schedule_create_bulk_codes_first_date_and_retry(): void
    {
        $space=$this->newSpace('Sala alta nueva');
        $input=['scope'=>'schedule-create','request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'space_id'=>$space,'entry_kind'=>'units','unit_count'=>3,'unit_codes'=>['AC-1','','AC-3'],
            'name'=>'Aire acondicionado','intervention'=>'M Preventivo','frequency'=>'quarterly','initial_reference_type'=>'purchase',
            'anchor'=>'2026-12-01','document_policy'=>'optional'];
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors()->assertRedirect(route('sgi.index'));
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        self::assertSame(3,DB::table('sgi_elements')->count());
        self::assertSame(3,DB::table('sgi_plans')->count());
        self::assertSame(3,DB::table('sgi_elements')->where('space_id',$space)->count());
        self::assertSame(['AC-1',null,'AC-3'],DB::table('sgi_elements')->orderBy('id')->pluck('code')->all());
        $rows=$this->service()->upcoming(Auth::guard(),'2026-12-01');
        self::assertCount(3,$rows);
        self::assertSame('2027-03-01',$rows[0]->scheduled_start);
        self::assertSame('2027-03-01',$rows[2]->scheduled_start);
        self::assertSame(0,DB::table('sgi_schedules')->count());
        $this->get(route('sgi.index'))->assertOk()->assertSee('data-schedule-create-open',false)
            ->assertSee('Último mantenimiento o inspección')->assertDontSee('value="first_due"',false);
    }

    public function test_schedule_create_reference_date_calculates_next_due_without_inventing_execution(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-22 10:00:00','America/Bogota'));
        foreach (['purchase','maintenance'] as $kind) {
            $input=['scope'=>'schedule-create','request_id'=>(string)\Illuminate\Support\Str::uuid(),
                'entry_kind'=>'units','unit_count'=>1,'name'=>'Equipo '.$kind,'intervention'=>'M Preventivo',
                'frequency'=>'quarterly','anchor'=>'2026-12-01','initial_reference_type'=>$kind,'document_policy'=>'optional'];
            $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        }
        $rows=$this->service()->upcoming(Auth::guard(),'2026-12-22');
        self::assertCount(2,$rows);
        foreach ($rows as $row) self::assertSame('2027-03-01',$row->scheduled_start);
        self::assertSame(0,DB::table('sgi_executions')->count());
        self::assertSame(['purchase','maintenance'],DB::table('sgi_plans')->orderBy('id')->pluck('initial_reference_type')->all());
        $input['request_id']=(string)\Illuminate\Support\Str::uuid(); $input['anchor']='2027-01-01';
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasErrors('anchor');
        self::assertSame(2,DB::table('sgi_elements')->count());
        $this->travelBack();
    }

    public function test_schedule_preserves_reference_when_legacy_schema_lacks_reference_column(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-26 10:00:00','America/Bogota'));
        Schema::table('sgi_plans',fn (Blueprint $table)=>$table->dropColumn('initial_reference_type'));
        foreach (['purchase','maintenance'] as $kind) {
            $input=['scope'=>'schedule-create','request_id'=>(string)\Illuminate\Support\Str::uuid(),
                'entry_kind'=>'units','unit_count'=>3,'name'=>'Equipo '.$kind,'intervention'=>'M Preventivo',
                'frequency'=>'weekly','anchor'=>'2026-12-26','initial_reference_type'=>$kind,'document_policy'=>'optional'];
            $this->post(route('sgi.schedule.save'),$input)->assertRedirect(route('sgi.index'))->assertSessionHasNoErrors();
            $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        }
        self::assertSame(6,DB::table('sgi_elements')->count());
        self::assertSame(6,DB::table('sgi_plans')->count());
        $rules=DB::table('sgi_plans')->orderBy('id')->pluck('rule')->map(fn ($rule)=>json_decode($rule,true))->all();
        self::assertSame(['purchase','purchase','purchase','last_maintenance','last_maintenance','last_maintenance'],array_column($rules,'reference_kind'));
        $planIds=DB::table('sgi_plans')->orderBy('id')->pluck('id')->all();
        $this->get(route('sgi.index',['plan_edit'=>$planIds[0]]))->assertOk()->assertSee('Fecha de compra');
        $this->get(route('sgi.index',['plan_edit'=>$planIds[3]]))->assertOk()->assertSee('Último mantenimiento');
        self::assertSame(0,DB::table('sgi_executions')->count());
        $rows=$this->service()->upcoming(Auth::guard(),'2026-12-26');
        self::assertCount(6,$rows);
        foreach ($rows as $row) self::assertSame('2027-01-02',$row->scheduled_start);
        Schema::table('sgi_plans',fn (Blueprint $table)=>$table->string('initial_reference_type',20)->nullable());
        self::assertSame(6,DB::table('sgi_plans')->whereNull('initial_reference_type')->count());
        $this->get(route('sgi.index',['plan_edit'=>$planIds[3]]))->assertOk()->assertSee('Último mantenimiento');
        $rows=$this->service()->upcoming(Auth::guard(),'2026-12-26');
        self::assertCount(6,$rows);
        foreach ($rows as $row) self::assertSame('2027-01-02',$row->scheduled_start);
        $this->travelBack();
    }

    public function test_schedule_create_rejects_corrective_and_location_types_for_equipment(): void
    {
        $input=['scope'=>'schedule-create','request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'entry_kind'=>'units','unit_count'=>1,'name'=>'Equipo de prueba','frequency'=>'monthly',
            'anchor'=>'2026-01-01','initial_reference_type'=>'purchase','document_policy'=>'optional'];
        foreach (['M Correctivo','Mantenimiento de la ubicación'] as $intervention) {
            $this->post(route('sgi.schedule.save'),$input+['intervention'=>$intervention])->assertSessionHasErrors('intervention');
        }
        self::assertSame(0,DB::table('sgi_elements')->count());
        $response=$this->get(route('sgi.index'))->assertOk();
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(0,$xpath->query('//div[@data-schedule-create-modal]//select[@name="intervention"]/option[@value="M Correctivo"]')->length);
        self::assertSame(0,$xpath->query('//div[@data-schedule-create-modal]//select[@name="intervention"]/option[@value="Mantenimiento de la ubicación"]')->length);
    }

    public function test_schedule_create_empty_codes_invalid_plan_and_authorization(): void
    {
        $input=['scope'=>'schedule-create','request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'entry_kind'=>'units','unit_count'=>2,'unit_codes'=>['',''],
            'name'=>'Equipo sin código','intervention'=>'M Preventivo','frequency'=>'monthly','initial_reference_type'=>'purchase',
            'anchor'=>'2026-01-31','document_policy'=>'optional'];
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        self::assertSame(2,DB::table('sgi_elements')->whereNull('code')->count());
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();$input['intervention']='No permitido';
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasErrors();
        self::assertSame(2,DB::table('sgi_elements')->count());self::assertSame(2,DB::table('sgi_plans')->count());
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.schedule.save'),$input)->assertForbidden();
    }

    public function test_schedule_uses_purchase_or_last_maintenance_as_initial_reference(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-23 10:00:00','America/Bogota'));
        $input=['scope'=>'schedule-create','request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'entry_kind'=>'units','unit_count'=>1,'name'=>'Equipo A','intervention'=>'Inspección',
            'frequency'=>'monthly','anchor'=>'2026-12-01','initial_reference_type'=>'purchase','document_policy'=>'optional',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]];
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();$input['name']='Equipo B';$input['initial_reference_type']='maintenance';
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        self::assertSame(['purchase','maintenance'],DB::table('sgi_plans')->orderBy('id')->pluck('initial_reference_type')->all());
        self::assertSame(['2027-01-01','2027-01-01'],collect($this->service()->upcoming(Auth::guard(),'2026-12-23'))->pluck('scheduled_start')->all());
        self::assertSame(0,DB::table('sgi_executions')->count());
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();$input['anchor']='2026-12-24';
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasErrors('anchor');
        unset($input['initial_reference_type']);$input['anchor']='2026-12-01';
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasErrors('initial_reference_type');
        self::assertSame(2,DB::table('sgi_elements')->count());
        $this->travelBack();
    }

    public function test_legacy_reference_kind_remains_effective_when_column_is_null(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-23 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $plan=$this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true,'reference_kind'=>'last_maintenance'],
        ]));
        self::assertNull(DB::table('sgi_plans')->where('id',$plan)->value('initial_reference_type'));
        $cycle=app(\App\Services\Sgi\CycleReconciliation::class)->inspect(Auth::guard(),$plan,'2027-03-01','2026-12-23');
        self::assertSame('2027-01-01',$cycle['cycle']['proposed'][0]['start']);
        self::assertSame(0,DB::table('sgi_executions')->count());
        $this->travelBack();
    }

    public function test_first_date_rule_preserves_legacy_and_calendar_behavior(): void
    {
        $generator=new \App\Services\Sgi\ActivityGenerator();
        $rule=['mode'=>'interval','unit'=>'months','every'=>1];
        $legacy=$generator->generate('old','2026-01-31','2026-01-01','2026-04-30',$rule,afterAnchor:true);
        self::assertSame(['2026-02-28','2026-03-31','2026-04-30'],array_column($legacy,'start'));
        $new=$generator->generate('new','2026-01-31','2026-01-01','2026-04-30',$rule+['start_is_first'=>true],afterAnchor:true);
        self::assertSame(['2026-01-31','2026-02-28','2026-03-31','2026-04-30'],array_column($new,'start'));
        $calendar=$generator->generate('calendar','2026-01-10','2026-01-01','2026-02-28',
            ['mode'=>'calendar','months'=>[1,2],'slots'=>[[1,15],[16,31]],'start_is_first'=>true],afterAnchor:true);
        self::assertSame('2026-01-10',$calendar[0]['start']);self::assertSame('2026-01-16',$calendar[1]['start']);
    }

    private function newSpace(string $name): int
    {
        return $this->spaces()->save(Auth::guard(),['name'=>$name,'site'=>'Sede de prueba','request_id'=>(string)\Illuminate\Support\Str::uuid()]);
    }

    private function spaceInput(int $space): array
    {
        return ['request_id'=>(string)\Illuminate\Support\Str::uuid(),'source_space'=>$space,'entry_kind'=>'units','unit_count'=>3,
            'name'=>'Aire acondicionado','quantity'=>1,'reason'=>'Alta de prueba','with_plan'=>0];
    }

    private function historicalGroup(int $space, int $quantity, string $name = 'Aire acondicionado'): int
    {
        return $this->service()->saveElement(Auth::guard(),['version'=>0,'space_id'=>$space,'name'=>$name,
            'mode'=>'quantity','quantity'=>$quantity,'active'=>1,'reason'=>'Registro histórico sintético']);
    }

    public function test_integrated_detail_history_and_location_activity_permissions(): void
    {
        $space=$this->newSpace('Sala historial integrado');
        $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1]))[0];
        $this->get(route('sgi.spaces.element',$id))->assertOk()->assertSee('Observaciones e historial')->assertSee('Historial de traslados')->assertDontSee('Actividades pendientes de revisión');
        $this->post(route('sgi.elements.observations.store',$id),['request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'category'=>'general','body'=>'Observación sintética','from_detail'=>'1'])->assertRedirect(route('sgi.spaces.element',$id));
        $this->get(route('sgi.spaces.element',$id))->assertOk()->assertSee('Observación sintética');
        $location=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['entry_kind'=>'intervention','unit_count'=>1,'name'=>'Pintura sintética']))[0];
        $this->get(route('sgi.spaces.element',$location))->assertOk()->assertDontSee('Historial de traslados')->assertDontSee('Trasladar equipo/activo');
        $this->actingAs(User::findOrFail(2));
        $this->get(route('sgi.spaces.element',$id))->assertForbidden();
        $this->post(route('sgi.elements.observations.store',$id),['request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'category'=>'general','body'=>'No autorizado','from_detail'=>'1'])->assertForbidden();
        self::assertSame(1,DB::table('sgi_element_notes')->where('element_id',$id)->count());
    }

    public function test_schedule_creates_location_activity_visible_in_inventory(): void
    {
        $space=$this->newSpace('Sala central');
        $input=array_replace($this->spaceInput($space),['scope'=>'schedule-create','space_id'=>$space,'entry_kind'=>'intervention',
            'name'=>'Pintura','frequency'=>'annual','anchor'=>'2026-12-18','plan_version'=>0,'plan_active'=>1,'document_policy'=>'optional']);
        $this->post(route('sgi.schedule.save'),$input)->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('sgi.spaces.show',$space))->assertOk()->assertSee('Pintura')->assertDontSee('Añadir elemento');
        self::assertSame('space',DB::table('sgi_elements')->where('name','Pintura')->value('mode'));
    }

    public function test_inventory_names_are_normalized_and_similar_names_remain_allowed(): void
    {
        $space=$this->newSpace('Sala nombres');
        $input=array_replace($this->spaceInput($space),['name'=>'Silla','unit_count'=>2]);
        self::assertCount(2,$this->spaces()->addUnits(Auth::guard(),$input));
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();$input['name']='  Silla   ';
        self::assertCount(2,$this->spaces()->addUnits(Auth::guard(),$input));
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();$input['name']='Sillla';
        self::assertCount(2,$this->spaces()->addUnits(Auth::guard(),$input));
        self::assertSame(2,DB::table('sgi_elements')->where('name','Sillla')->count());
    }

    public function test_location_activity_form_saves_observation_and_is_not_counted_as_physical_inventory(): void
    {
        $space=$this->newSpace('Sala de pintura');
        $input=array_replace($this->spaceInput($space),['scope'=>'schedule-create','space_id'=>$space,'entry_kind'=>'intervention','unit_count'=>1,
            'name'=>'Pintura','frequency'=>'annual','anchor'=>'2026-12-18','location_observations'=>'Revisar paredes',
            'plan_version'=>0,'plan_active'=>1,'document_policy'=>'optional']);
        $this->post(route('sgi.schedule.save'),$input)->assertRedirect()->assertSessionHasNoErrors();
        $element=DB::table('sgi_elements')->where('name','Pintura')->first();
        self::assertSame('space',$element->mode);
        self::assertSame('Mantenimiento de la ubicación',DB::table('sgi_plans')->where('element_id',$element->id)->value('intervention'));
        self::assertSame('Revisar paredes',DB::table('sgi_element_notes')->where('element_id',$element->id)->value('body'));
        self::assertSame(0,app(\App\Services\Sgi\SemesterDashboardService::class)->summary(Auth::guard(),2027,2)['totals']['active_elements']);
    }

    public function test_schedule_separates_location_interventions_and_filters_both_tables(): void
    {
        $space=$this->newSpace('Oficina prueba');
        $equipment=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1,'name'=>'Aire prueba']))[0];
        $location=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'entry_kind'=>'intervention','unit_count'=>1,'name'=>'Pintura prueba']))[0];
        $response=$this->get(route('sgi.index'))->assertOk()->assertSee('Mantenimientos e inspecciones de ubicaciones');
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(1,$xpath->query('(//table)[1]//td[contains(text(),"Aire prueba")]')->length);
        self::assertSame(0,$xpath->query('(//table)[1]//td[contains(text(),"Pintura prueba")]')->length);
        self::assertSame(1,$xpath->query('(//table)[2]//td[contains(text(),"Pintura prueba")]')->length);
        $response->assertSee(route('sgi.spaces.element',$equipment))->assertSee(route('sgi.spaces.element',$location));
        $this->get(route('sgi.index',['q'=>'Pintura prueba']))->assertOk()->assertViewHas('displayRows',fn($rows)=>count($rows)===1 && $rows[0]['row']['element']->name==='Pintura prueba');
    }

    public function test_location_inventory_separates_activities_from_equipment(): void
    {
        $space=$this->newSpace('Archivo');
        $equipment=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1,'name'=>'Equipo prueba']))[0];
        $activity=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'entry_kind'=>'intervention','unit_count'=>1,'name'=>'Pintura prueba']))[0];
        $response=$this->get(route('sgi.spaces.show',$space))->assertOk()->assertSee('Sin plan')
            ->assertSee(route('sgi.index',['element_edit'=>$activity]),false);
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(1,$xpath->query('(//table)[1]//td[contains(text(),"Equipo prueba")]')->length);
        self::assertSame(0,$xpath->query('(//table)[1]//td[contains(text(),"Pintura prueba")]')->length);
        self::assertSame(1,$xpath->query('(//table)[2]//td[contains(text(),"Pintura prueba")]')->length);
        $this->get(route('sgi.spaces.show',[$space,'q'=>'Pintura prueba']))->assertOk()
            ->assertViewHas('spaceElements',fn($items)=>$items->count()===1 && $items->first()->id===$activity);
    }

    public function test_location_edit_requires_plan_and_sets_intervention_automatically(): void
    {
        $space=$this->newSpace('Archivo');
        $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['entry_kind'=>'intervention','unit_count'=>1,'name'=>'Pintura']))[0];
        DB::table('sgi_elements')->where('id',$id)->update(['code'=>'LEGACY-CODE']);
        $response=$this->get(route('sgi.index',['element_edit'=>$id]))->assertOk();
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(0,$xpath->query('//div[@data-user-create-modal]//input[@name="with_plan"]')->length);
        self::assertSame(0,$xpath->query('//div[@data-user-create-modal]//select[@name="intervention"]')->length);
        self::assertSame(0,$xpath->query('//div[@data-user-create-modal]//input[@name="code"]')->length);
        self::assertSame('row',$xpath->query('//div[@data-user-create-modal]//input[@name="scope"]')->item(0)->getAttribute('value'));
        $input=['scope'=>'row','id'=>$id,'version'=>1,'name'=>'Pintura','active'=>1,'plan_version'=>0,'plan_active'=>1,
            'frequency'=>'annual','anchor'=>'2026-12-01','document_policy'=>'optional'];
        $this->post(route('sgi.schedule.save'),array_diff_key($input,['anchor'=>true]))->assertSessionHasErrors();
        self::assertSame(0,DB::table('sgi_plans')->count());
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasNoErrors();
        self::assertSame('Mantenimiento de la ubicación',DB::table('sgi_plans')->where('element_id',$id)->value('intervention'));
        self::assertSame('LEGACY-CODE',DB::table('sgi_elements')->where('id',$id)->value('code'));
        $this->post(route('sgi.schedule.save'),['scope'=>'element','id'=>$id,'version'=>2,'name'=>'Pintura','active'=>1])->assertSessionHasErrors();
    }

    public function test_location_maintenance_projects_annually_after_anchor(): void
    {
        $space=$this->newSpace('Sala de pintura');
        $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['entry_kind'=>'intervention','unit_count'=>1,'name'=>'Pintura']))[0];
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),['quantity'=>1,'intervention'=>'Mantenimiento de la ubicación',
            'anchor'=>'2026-12-18','rule'=>['mode'=>'interval','unit'=>'years','every'=>1]]));
        $this->travelTo(\Carbon\Carbon::parse('2027-10-01','America/Bogota'));
        $rows=$this->service()->upcoming(Auth::guard(),'2027-10-01','Pintura');
        self::assertCount(1,$rows);
        self::assertSame('2027-12-18',$rows[0]->scheduled_start);
        $this->travelBack();
    }

    public function test_space_single_form_keeps_equipment_and_location_intervention_distinct(): void
    {
        $space=$this->newSpace('Sala de prueba unificada');
        $this->get(route('sgi.spaces.show',$space))->assertOk()->assertSee('Sala de prueba unificada');
        $this->get(route('sgi.index'))->assertOk()->assertSee('¿Qué deseas registrar?')->assertSee('Mantenimiento de la ubicación');
        $input=array_replace($this->spaceInput($space),['scope'=>'schedule-create','space_id'=>$space,'entry_kind'=>'intervention',
            'unit_count'=>1,'name'=>'Pintura','frequency'=>'annual','anchor'=>'2026-12-18','document_policy'=>'optional']);
        $this->post(route('sgi.schedule.save'),$input)->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame('space',DB::table('sgi_elements')->where('name','Pintura')->value('mode'));
        self::assertSame(1,DB::table('sgi_plans')->count());
    }

    public function test_schedule_displays_plural_groups_and_singular_units_without_changing_assets(): void
    {
        $space=$this->newSpace('Sala nombres');
        foreach ([['Sillas','Sillas','Silla 1'],['Aire acondicionado','Aires acondicionados','Aire acondicionado 1'],['UPS','UPS','Unidad 1 · UPS']] as [$name,$group,$unit]) {
            $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>2,'name'=>$name]));
            $response=$this->get(route('sgi.index',['q'=>$name]))->assertOk();
            $response->assertSee($group)->assertSee($unit);
            self::assertSame([$name,$name],DB::table('sgi_elements')->whereIn('id',$ids)->orderBy('id')->pluck('name')->all());
            foreach ($ids as $id) $response->assertSee(e(route('sgi.spaces.element',[$id,'q'=>$name,'from'=>'cronograma'])),false);
        }
    }

    public function test_schedule_groups_matching_assets_with_individual_actions_and_search(): void
    {
        $space=$this->newSpace('Sala de prueba');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>3]));
        DB::table('sgi_elements')->where('id',$ids[0])->update(['code'=>'AC-PRUEBA-01']);
        foreach ($ids as $id) $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),['quantity'=>1]));
        $response=$this->get(route('sgi.index'))->assertOk();
        $response->assertViewHas('displayRows',fn($rows)=>count($rows)===1 && count($rows[0]['members'])===3 && $rows[0]['quantity']===3);
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(1,$xpath->query('//button[@data-sgi-units-toggle and @aria-expanded="false"]')->length);
        self::assertSame(3,$xpath->query('//tr[@data-sgi-units-row and @hidden]//div[contains(@class,"sgi-unit-row")]')->length);
        self::assertSame(0,$xpath->query('//dialog')->length);
        $response->assertSee('Último mantenimiento / inspección')->assertSee('Próxima intervención')->assertSee('AC-PRUEBA-01')->assertSee('Sin código físico');
        foreach ($ids as $id) {
            $response->assertSee(route('sgi.spaces.element',[$id,'from'=>'cronograma']),false);
            $plan=DB::table('sgi_plans')->where('element_id',$id)->first();
            $response->assertSee(route('sgi.index',['plan_edit'=>$plan->id]),false);
        }
        $code=DB::table('sgi_elements')->where('id',$ids[0])->value('code');
        $this->get(route('sgi.index',['q'=>$code]))->assertOk()
            ->assertViewHas('displayRows',fn($rows)=>count($rows)===1 && $rows[0]['quantity']===1 && (int)$rows[0]['members'][0]['element']->id===(int)$ids[0]);
        $this->get(route('sgi.spaces.element',[$ids[0],'from'=>'cronograma','q'=>$code]))->assertOk()
            ->assertSee(route('sgi.index',['q'=>$code]),false)->assertSee('Volver al cronograma')->assertDontSee('SGI-00000');
        DB::table('sgi_plans')->where('element_id',$ids[1])->update(['provider_personnel'=>'Otro proveedor']);
        $this->get(route('sgi.index'))->assertOk()->assertViewHas('displayRows',fn($rows)=>count($rows)===2 && array_sum(array_column($rows,'quantity'))===3);
    }

    public function test_historical_group_rejects_added_units_without_changing_plans(): void
    {
        $space=$this->newSpace('Sala ampliación');
        $id=$this->historicalGroup($space,4);
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),['quantity'=>4]));
        $before=DB::table('sgi_elements')->where('id',$id)->first();
        $plans=DB::table('sgi_plans')->get()->toJson();
        $input=['request_id'=>(string)\Illuminate\Support\Str::uuid(),'version'=>1,'units_to_add'=>2,'reason'=>'Dos sillas nuevas'];
        $this->post(route('sgi.spaces.quantity',$id),$input)->assertSessionHasErrors('quantity');
        self::assertEquals($before,DB::table('sgi_elements')->where('id',$id)->first());
        self::assertSame($plans,DB::table('sgi_plans')->get()->toJson());
        self::assertSame(0,DB::table('sgi_planning_audit')->where('action','plan.inventory_expanded')->count());
        $this->get(route('sgi.spaces.element',$id))->assertOk()->assertSee('Conjunto histórico pendiente de individualización')
            ->assertSee('4 unidades')->assertDontSee('Agregar unidades al conjunto')->assertDontSee('name="units_to_add"',false);
        $this->get(route('sgi.spaces.show',$space))->assertOk()->assertDontSee('Ajustar cantidad');
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.spaces.quantity',$id),$input)->assertForbidden();
    }

    public function test_only_active_superadmin_can_remove_unplanned_asset_and_preserve_audit(): void
    {
        $space=$this->newSpace('Sala retiro');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>2]));
        $this->get(route('sgi.index'))->assertOk()->assertDontSee(route('sgi.spaces.remove',$ids[0]),false);
        $this->post(route('sgi.spaces.remove',$ids[0]),['version'=>1,'confirm'=>1])->assertForbidden();
        DB::table('usuarios_sistema')->where('id',1)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail(1));
        $this->get(route('sgi.index'))->assertOk()->assertSee(route('sgi.spaces.remove',$ids[0]),false);
        $this->post(route('sgi.spaces.remove',$ids[0]),['version'=>1])->assertSessionHasErrors('confirm');
        $this->post(route('sgi.spaces.remove',$ids[0]),['version'=>2,'confirm'=>1])->assertSessionHasErrors('element');
        $this->post(route('sgi.spaces.remove',$ids[0]),['version'=>1,'confirm'=>1,'q'=>'Aire'])->assertRedirect(route('sgi.index',['q'=>'Aire']));
        self::assertSame(0,(int)DB::table('sgi_elements')->where('id',$ids[0])->value('active'));
        self::assertSame(1,DB::table('sgi_planning_audit')->where('subject',(string)$ids[0])->where('action','element.removed')->count());
        $this->get(route('sgi.index'))->assertOk()->assertViewHas('displayRows',fn ($rows)=>count($rows)===1 && (int)$rows[0]['row']['element']->id===(int)$ids[1]);
        $this->get(route('sgi.spaces.show',$space))->assertOk()->assertViewHas('spaceElements',fn ($elements)=>$elements->count()===1);
        $this->post(route('sgi.spaces.remove',$ids[0]),['version'=>1,'confirm'=>1])->assertSessionHasErrors('element');
        DB::table('usuarios_sistema')->where('id',1)->update(['estado'=>0]);
        $this->post(route('sgi.spaces.remove',$ids[1]),['version'=>1,'confirm'=>1])->assertForbidden();
        self::assertSame(1,(int)DB::table('sgi_elements')->where('id',$ids[1])->value('active'));
    }

    public function test_asset_removal_rejects_plans_notes_movements_and_historical_groups(): void
    {
        $space=$this->newSpace('Sala con historial');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>3]));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($ids[0]),['quantity'=>1]));
        $this->post(route('sgi.elements.observations.store',$ids[1]),['request_id'=>(string)\Illuminate\Support\Str::uuid(),'category'=>'general','body'=>'Observación conservada'])->assertRedirect();
        $destination=$this->newSpace('Otra sala');
        $this->spaces()->move(Auth::guard(),$ids[2],['request_id'=>(string)\Illuminate\Support\Str::uuid(),'version'=>1,'space_id'=>$destination,'moved_on'=>now('America/Bogota')->format('Y-m-d'),'reason'=>'Traslado']);
        $group=$this->historicalGroup($space,4);
        DB::table('usuarios_sistema')->where('id',1)->update(['rol'=>'superadmin']);
        $this->actingAs(User::findOrFail(1));
        foreach ([$ids[0]=>1,$ids[1]=>1,$ids[2]=>2,$group=>1] as $id=>$version) {
            $this->post(route('sgi.spaces.remove',$id),['version'=>$version,'confirm'=>1])->assertSessionHasErrors('element');
            self::assertSame(1,(int)DB::table('sgi_elements')->where('id',$id)->value('active'));
        }
        self::assertSame(0,DB::table('sgi_planning_audit')->where('action','element.removed')->count());
    }

    public function test_expanded_schedule_shows_each_units_actual_cycle_dates(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $space=$this->newSpace('Sala fechas');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>2]));
        foreach ($ids as $id) $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),[
            'quantity'=>1,'anchor'=>'2026-12-01','rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true],
        ]));
        $rows=collect($this->service()->upcoming(Auth::guard(),'2026-12-14'));
        $first=$rows->first(fn ($row)=>(int)$row->snapshot['element']['id']===(int)$ids[0]);
        $schedule=$this->service()->program(Auth::guard(),$first->occurrence_key,1,'2026-12-14');
        $this->service()->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']);
        $plans=DB::table('sgi_plans')->whereIn('element_id',$ids)->pluck('id','element_id');
        $this->get(route('sgi.index'))->assertOk()->assertViewHas('unitDates',function ($dates) use ($plans,$ids) {
            return $dates[$plans[$ids[0]]]['last']==='2026-12-14'
                && $dates[$plans[$ids[0]]]['next']==='2027-01-14'
                && $dates[$plans[$ids[1]]]['last']===null
                && $dates[$plans[$ids[1]]]['next']==='2026-12-01';
        });
    }

    public function test_schedule_rejects_new_groups_and_preserves_historical_records(): void
    {
        $space=$this->newSpace('Sala de conjuntos');
        $input=array_replace($this->spaceInput($space),['scope'=>'schedule-create','space_id'=>$space,
            'entry_kind'=>'group','unit_count'=>1,'quantity'=>4,'intervention'=>'Inspección','initial_reference_type'=>'purchase',
            'frequency'=>'monthly','anchor'=>'2026-12-01','document_policy'=>'optional']);
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasErrors('entry_kind');
        self::assertSame(0,DB::table('sgi_elements')->count());
        $this->historicalGroup($space,4);
        $before=DB::table('sgi_elements')->get()->toJson();
        $this->post(route('sgi.schedule.save'),$input)->assertSessionHasErrors('entry_kind');
        self::assertSame($before,DB::table('sgi_elements')->get()->toJson());
        $this->get(route('sgi.index'))->assertOk()->assertDontSee('Conjunto por cantidad')
            ->assertViewHas('displayRows',fn ($rows)=>count($rows)===1 && $rows[0]['quantity']===4);
        self::assertSame(1,DB::table('sgi_elements')->count());
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.schedule.save'),$input)->assertForbidden();
        self::assertSame(1,DB::table('sgi_elements')->count());
    }

    public function test_historical_group_rejects_absolute_quantity_changes_and_preserves_history(): void
    {
        $space=$this->newSpace('Sala histórica');
        $id=$this->historicalGroup($space,11,'Sillas');
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($id),['quantity'=>10]));
        $before=DB::table('sgi_elements')->where('id',$id)->first();
        $plans=DB::table('sgi_plans')->get()->toJson();
        foreach ([10,12] as $quantity) {
            $this->post(route('sgi.spaces.quantity',$id),['request_id'=>(string)\Illuminate\Support\Str::uuid(),
                'version'=>1,'quantity'=>$quantity,'reason'=>'Intento de ajuste'])->assertSessionHasErrors('quantity');
        }
        self::assertEquals($before,DB::table('sgi_elements')->where('id',$id)->first());
        self::assertSame($plans,DB::table('sgi_plans')->get()->toJson());
        self::assertSame(0,DB::table('sgi_planning_audit')->where('action','element.quantity_adjusted')->count());
        self::assertSame(0,DB::table('sgi_space_operations')->where('action','element.quantity_adjusted')->count());
    }

    public function test_space_quantity_adjustment_rejects_individual_equipment(): void
    {
        $space=$this->newSpace('Sala individual');
        $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1]))[0];
        $this->get(route('sgi.spaces.element',$id))->assertOk()->assertDontSee('Ajustar cantidad del conjunto');
        $this->post(route('sgi.spaces.quantity',$id),[
            'request_id'=>(string)\Illuminate\Support\Str::uuid(),'version'=>1,'quantity'=>2,'reason'=>'Intento inválido',
        ])->assertSessionHasErrors('quantity');
        self::assertSame(1,(int)DB::table('sgi_elements')->where('id',$id)->value('quantity'));
    }

    public function test_space_form_adds_equipment_without_requiring_a_plan(): void
    {
        $space=$this->newSpace('Sala sin plan');
        $ids=$this->spaces()->addUnits(Auth::guard(),$this->spaceInput($space));
        self::assertCount(3,$ids);
        self::assertSame(3,DB::table('sgi_elements')->count());
        self::assertSame(0,DB::table('sgi_plans')->count());
        self::assertSame(0,DB::table('sgi_activities')->count());
        $this->get(route('sgi.spaces.show',$space))->assertOk()->assertSee('Aire acondicionado');
    }

    public function test_cronograma_shows_no_plan_when_only_inactive_plans_exist_and_allows_a_new_one(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Equipo sin plan vigente','mode'=>'individual','quantity'=>1]));
        $old=$this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'active'=>0]));
        $this->get(route('sgi.index',['q'=>'Equipo sin plan vigente']))->assertOk()
            ->assertViewHas('displayRows',fn($rows)=>count($rows)===1 && $rows[0]['row']['plan']===null && $rows[0]['row']['frequency']==='Sin plan')
            ->assertDontSee('Plan inactivo');
        $response=$this->get(route('sgi.index',['element_edit'=>$element]))->assertOk();
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame('',$xpath->query('//div[@data-user-create-modal]//input[@name="plan_id"]')->item(0)?->getAttribute('value'));
        $this->post(route('sgi.schedule.save'),['scope'=>'row','id'=>$element,'version'=>1,'name'=>'Equipo sin plan vigente',
            'active'=>1,'plan_version'=>0,'plan_active'=>1,'intervention'=>'Inspección','frequency'=>'monthly',
            'anchor'=>'2026-01-01','document_policy'=>'optional'])->assertSessionHasNoErrors();
        self::assertSame(2,DB::table('sgi_plans')->where('element_id',$element)->count());
        self::assertSame(0,(int)DB::table('sgi_plans')->where('id',$old)->value('active'));
        $this->get(route('sgi.index',['q'=>'Equipo sin plan vigente']))->assertOk()
            ->assertViewHas('displayRows',fn($rows)=>count($rows)===1 && $rows[0]['row']['plan']!==null && (int)$rows[0]['row']['plan']->id!==$old);
    }

    public function test_unplanned_equipment_can_be_edited_without_a_plan_then_planned_separately(): void
    {
        $space=$this->newSpace('Sala opcional');
        $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1]))[0];
        $response=$this->get(route('sgi.index',['element_edit'=>$id]))->assertOk()
            ->assertSee('Editar equipo/activo')->assertDontSee('Inventario:');
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent());
        $xpath=new \DOMXPath($dom);
        self::assertSame('element',$xpath->query('//div[@data-user-create-modal]//input[@name="scope"]')->item(0)?->getAttribute('value'));
        self::assertSame(1,$xpath->query('//div[@data-user-create-modal]//input[@name="id"]')->length);

        $this->post(route('sgi.schedule.save'),['scope'=>'element','id'=>$id,'version'=>1,'name'=>'Equipo sin plan editado','active'=>1])
            ->assertSessionHasNoErrors();
        self::assertSame(0,DB::table('sgi_plans')->count());
        $this->post(route('sgi.schedule.save'),['scope'=>'row','id'=>$id,'version'=>2,'name'=>'Equipo sin plan editado',
            'active'=>1,'plan_version'=>0,'plan_active'=>1,'intervention'=>'Inspección','frequency'=>'monthly',
            'anchor'=>'2026-12-01','document_policy'=>'optional'])->assertSessionHasNoErrors();
        self::assertSame(1,DB::table('sgi_plans')->count());
        self::assertSame(1,(int)DB::table('sgi_plans')->value('quantity'));
    }

    public function test_cronograma_cannot_create_inventory_or_change_its_kind_or_quantity(): void
    {
        $space=$this->newSpace('Sala inventario');
        $id=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($space),['unit_count'=>1]))[0];
        $before=DB::table('sgi_elements')->where('id',$id)->first();
        $base=['scope'=>'element','id'=>$id,'version'=>$before->version,'name'=>'Equipo revisado','active'=>1];

        $this->post(route('sgi.schedule.save'),['scope'=>'element','version'=>0,'name'=>'Alta indebida','mode'=>'individual','quantity'=>1,'active'=>1])
            ->assertSessionHasErrors('id');
        $this->post(route('sgi.schedule.save'),$base+['quantity'=>2])->assertSessionHasErrors('quantity');
        $this->post(route('sgi.schedule.save'),$base+['mode'=>'quantity'])->assertSessionHasErrors('mode');
        self::assertSame(1,DB::table('sgi_elements')->count());
        self::assertSame((array)$before,(array)DB::table('sgi_elements')->where('id',$id)->first());

        $this->post(route('sgi.schedule.save'),$base)->assertSessionHasNoErrors();
        $after=DB::table('sgi_elements')->where('id',$id)->first();
        self::assertSame('Equipo revisado',$after->name);
        self::assertSame($before->mode,$after->mode);
        self::assertSame($before->quantity,$after->quantity);
        self::assertSame($before->space_id,$after->space_id);
    }

    public function test_unlocated_assets_show_original_location_and_can_be_searched_without_assigning_spaces(): void
    {
        $id=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),[
            'area_process'=>'Oficina CAAS','location'=>'Sede Norte',
        ]));

        $this->get(route('sgi.spaces.index'))->assertOk()->assertSee('1 elementos sin ubicación asignada');
        $this->get(route('sgi.spaces.show',[0,'q'=>'sede norte']))->assertOk()
            ->assertSee('Oficina CAAS')->assertSee('Sede Norte')->assertSee('Revisar y asignar');
        self::assertSame(0,$this->spaces()->detail(Auth::guard(),0,'otra sede')['spaceElements']->count());
        self::assertNull(DB::table('sgi_elements')->where('id',$id)->value('space_id'));
        self::assertSame(0,DB::table('sgi_space_movements')->count());
    }

    public function test_spaces_bulk_units_share_catalog_and_keep_independent_identity_without_duplicate_requests(): void
    {
        $space=$this->newSpace('Sala de prueba');$input=$this->spaceInput($space);
        $ids=$this->spaces()->addUnits(Auth::guard(),$input);
        self::assertCount(3,array_unique($ids));
        self::assertSame($ids,$this->spaces()->addUnits(Auth::guard(),$input));
        self::assertSame(3,DB::table('sgi_elements')->count());
        self::assertSame(0,DB::table('sgi_plans')->count());
        self::assertSame(0,DB::table('sgi_schedules')->count());
        self::assertSame(3,$this->service()->catalog(Auth::guard())['elements']->count());
        self::assertSame(3,$this->spaces()->detail(Auth::guard(),$space)['spaceElements']->count());
        $this->get(route('sgi.spaces.show',$space))->assertOk()->assertSee('Aire acondicionado')
            ->assertDontSee('Identificador SGI')->assertDontSee('SGI-'.str_pad((string)$ids[0],6,'0',STR_PAD_LEFT))
            ->assertSee(route('sgi.spaces.element',$ids[0]),false);
        $this->get(route('sgi.index'))->assertOk()->assertSee('Sala de prueba');
        try { $this->spaces()->addUnits(Auth::guard(),array_replace($input,['unit_count'=>4]));self::fail('Reused request expected'); }
        catch (\DomainException) { self::assertSame(3,DB::table('sgi_elements')->count()); }
    }

    public function test_spaces_creation_rollback_covers_units_plans_and_idempotency_record(): void
    {
        $space=$this->newSpace('Sala atómica');$input=$this->spaceInput($space);
        $input=array_merge($input,['with_plan'=>1,'intervention'=>'Inspección','anchor'=>'2026-01-01','rule'=>['unit'=>'months','every'=>3],
            'document_policy'=>'optional','plan_active'=>1,'plan_version'=>0]);
        $ids=$this->spaces()->addUnits(Auth::guard(),$input);
        self::assertCount(3,$ids);self::assertSame(3,DB::table('sgi_plans')->count());
        self::assertSame(0,DB::table('sgi_activities')->count());
        $input['request_id']=(string)\Illuminate\Support\Str::uuid();$input['anchor']='not-a-date';
        try { $this->spaces()->addUnits(Auth::guard(),$input);self::fail('Invalid plan expected'); }
        catch (\Illuminate\Validation\ValidationException) { self::assertSame(3,DB::table('sgi_elements')->count()); }
        self::assertSame(3,DB::table('sgi_plans')->count());
        self::assertFalse(DB::table('sgi_space_operations')->where('request_id',$input['request_id'])->exists());
    }

    public function test_spaces_transfer_preserves_schedule_snapshot_and_rejects_stale_edits(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $a=$this->newSpace('Sala A');$b=$this->newSpace('Sala B');
        $ids=$this->spaces()->addUnits(Auth::guard(),array_replace($this->spaceInput($a),['unit_count'=>1]));$id=$ids[0];
        $plan=array_replace($this->plan($id),['quantity'=>1,'anchor'=>'2026-12-01','rule'=>['mode'=>'dates','dates'=>['2026-12-14']],'document_policy'=>'optional']);
        $this->service()->savePlan(Auth::guard(),$plan);
        $row=$this->service()->upcoming(Auth::guard(),'2026-12-14')[0];
        $this->service()->program(Auth::guard(),$row->occurrence_key,1,'2026-12-14');
        $before=DB::table('sgi_schedules')->get()->toJson();$plans=DB::table('sgi_plans')->get()->toJson();
        $move=['request_id'=>(string)\Illuminate\Support\Str::uuid(),'version'=>1,'space_id'=>$b,'moved_on'=>'2026-12-14','reason'=>'Traslado de prueba'];
        $movement=$this->spaces()->move(Auth::guard(),$id,$move);
        self::assertSame($movement,$this->spaces()->move(Auth::guard(),$id,$move));
        self::assertSame($before,DB::table('sgi_schedules')->get()->toJson());self::assertSame($plans,DB::table('sgi_plans')->get()->toJson());
        self::assertSame(0,$this->spaces()->detail(Auth::guard(),$a)['spaceElements']->count());
        self::assertSame(1,$this->spaces()->detail(Auth::guard(),$b)['spaceElements']->count());
        self::assertCount(1,$this->spaces()->element(Auth::guard(),$id)['schedules']);
        $this->get(route('sgi.spaces.element',$id))->assertOk()->assertSee('Sala A')->assertSee('Sala B');
        $move['request_id']=(string)\Illuminate\Support\Str::uuid();$move['space_id']=0;
        try {$this->spaces()->move(Auth::guard(),$id,$move);self::fail('Stale movement expected');}
        catch (\DomainException) {self::assertSame(1,DB::table('sgi_space_movements')->count());}
        $move['version']=2;$this->spaces()->move(Auth::guard(),$id,$move);
        self::assertSame(1,$this->spaces()->detail(Auth::guard(),0)['spaceElements']->count());
        $this->travelBack();
    }

    public function test_spaces_reconciliation_preserves_quantities_original_texts_and_is_idempotent(): void
    {
        $id=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['area_process'=>'Oficina Conabilidad','location'=>'Sede']));
        $before=(array)DB::table('sgi_elements')->where('id',$id)->first();
        $manifest=[['element_id'=>$id,'original_area'=>'Oficina Conabilidad','site'=>'Sede','space_name'=>'Oficina Contabilidad']];
        self::assertSame(1,$this->spaces()->reconcile(Auth::guard(),$manifest));self::assertSame(0,$this->spaces()->reconcile(Auth::guard(),$manifest));
        $after=(array)DB::table('sgi_elements')->where('id',$id)->first();unset($before['space_id'],$after['space_id']);self::assertSame($before,$after);
        self::assertSame('Oficina Contabilidad',$this->service()->catalog(Auth::guard())['elements']->first()->area_process);
        self::assertSame(2,(int)DB::table('sgi_elements')->where('id',$id)->value('quantity'));
    }

    public function test_spaces_backend_denies_ti_admin_without_sgi_and_rechecks_revocation(): void
    {
        $space=$this->newSpace('Sala permisos');$input=$this->spaceInput($space);
        $this->actingAs(User::findOrFail(2));
        $this->get(route('sgi.spaces.index'))->assertForbidden();
        $this->post(route('sgi.schedule.save'),$input+['scope'=>'space'])->assertForbidden();
        $this->actingAs(User::findOrFail(1));DB::table('sgi_user_roles')->where('user_id',1)->delete();
        $this->get(route('sgi.spaces.show',$space))->assertForbidden();
        self::assertSame(0,DB::table('sgi_elements')->count());
    }

    public function test_spaces_concurrent_retries_use_independent_connections_without_duplicate_units(): void
    {
        $space=$this->newSpace('Sala concurrencia');$input=$this->spaceInput($space);
        $workers=[];
        try {
            DB::beginTransaction();DB::table('sgi_security_state')->where('id',1)->lockForUpdate()->first();
            foreach ([1,2] as $unused) {
                $process=proc_open([PHP_BINARY,base_path('tests/Support/sgi-space-worker.php'),base64_encode(json_encode($input))],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                self::assertIsResource($process);stream_set_timeout($pipes[1],20);fclose($pipes[0]);
                $connection=trim(fgets($pipes[1]));self::assertNotSame('', $connection);
                $workers[]=[$process,$pipes,$connection];
            }
            self::assertNotSame($workers[0][2],$workers[1][2]);
            self::assertNotSame((string)DB::selectOne('SELECT CONNECTION_ID() id')->id,$workers[0][2]);
            DB::commit();$results=[];
            foreach ($workers as [$process,$pipes,$connection]) {
                $out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
                fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($process),$errors);
                $results[]=json_decode($out,true,512,JSON_THROW_ON_ERROR);
            }
            $workers=[];self::assertSame($results[0],$results[1]);
            self::assertSame(3,DB::table('sgi_elements')->count());
            self::assertSame(1,DB::table('sgi_space_operations')->where('action','space.units_added')->count());
        } finally {
            if(DB::transactionLevel()) DB::rollBack();
            foreach ($workers as [$process,$pipes]) { if(is_resource($process)) proc_terminate($process); }
        }
    }

    private function service(): PlanningService { return app(PlanningService::class); }

    private function notes(): \App\Services\Sgi\ElementObservationService
    {
        return app(\App\Services\Sgi\ElementObservationService::class);
    }

    public function test_element_notes_are_append_only_audited_and_idempotent(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $input=['body'=>"Falla detectada\nRevisar cierre.",'category'=>'falla','request_id'=>(string)\Illuminate\Support\Str::uuid(),
            'actor_reference'=>'usuario_sistema:999','actor_name'=>'Suplantado','created_at'=>'2000-01-01'];
        $this->post(route('sgi.elements.observations.store',$element),$input)->assertRedirect(route('sgi.elements.observations',$element));
        $this->post(route('sgi.elements.observations.store',$element),$input)->assertRedirect();
        $this->post(route('sgi.elements.observations.store',$element),array_replace($input,['body'=>'Aclaración posterior','request_id'=>(string)\Illuminate\Support\Str::uuid()]))->assertRedirect();
        self::assertSame(2,DB::table('sgi_element_notes')->count());
        self::assertSame(2,DB::table('sgi_planning_audit')->where('action','element.note_added')->count());
        $first=DB::table('sgi_element_notes')->orderBy('id')->first();
        self::assertSame($input['body'],$first->body);
        self::assertSame('usuario_sistema:1',$first->actor_reference);
        self::assertSame(User::findOrFail(1)->nombre,$first->actor_name);
        self::assertStringNotContainsString('2000-01-01',$first->created_at);
        self::assertSame(0,DB::table('sgi_executions')->count());
        self::assertSame(0,DB::table('sgi_schedules')->count());
        $id=$first->id;
        $this->put(route('sgi.elements.observations',$element),['id'=>$id,'body'=>'Cambio'])->assertStatus(405);
        $this->delete(route('sgi.elements.observations',$element),['id'=>$id])->assertStatus(405);
        self::assertSame($input['body'],DB::table('sgi_element_notes')->where('id',$id)->value('body'));
    }

    public function test_notes_validate_text_length_category_and_reused_requests(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $url=route('sgi.elements.observations.store',$element);
        $input=['body'=>'Texto válido','category'=>'general','request_id'=>(string)\Illuminate\Support\Str::uuid()];
        foreach ([['body'=>'   '],['body'=>str_repeat('a',16001)],['category'=>'invalid'],['request_id'=>'bad']] as $invalid) {
            $this->postJson($url,array_replace($input,$invalid))->assertUnprocessable();
        }
        self::assertSame(0,DB::table('sgi_element_notes')->count());
        $this->postJson($url,array_replace($input,['body'=>str_repeat('á',16000)]))->assertRedirect();
        $this->postJson($url,$input)->assertUnprocessable();
        $other=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Otro activo']));
        $this->postJson(route('sgi.elements.observations.store',$other),$input)->assertUnprocessable();
        self::assertSame(1,DB::table('sgi_element_notes')->count());
    }

    public function test_history_reuses_execution_notes_without_copying_and_escapes_long_text(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-14','rule'=>['mode'=>'dates','dates'=>['2026-12-14']],
        ]));
        $row=$this->service()->upcoming(Auth::guard(),'2026-12-14')[0];
        $schedule=$this->service()->program(Auth::guard(),$row->occurrence_key,1,'2026-12-14');
        $text="<script>alert('x')</script>\n".str_repeat('Observación extensa. ',100).'FINAL_COMPLETO';
        $execution=$this->service()->executeSchedule(Auth::guard(),[
            'schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Técnico externo','observaciones'=>$text,
        ]);
        $this->notes()->add(Auth::guard(),$element,['body'=>'Comentario independiente','category'=>'revision','request_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $before=DB::table('sgi_planning_audit')->count();
        $this->get(route('sgi.elements.observations',$element))->assertOk()->assertSee('Leer observación completa')
            ->assertSee('FINAL_COMPLETO')->assertSee('Comentario independiente')->assertSee('Técnico externo')
            ->assertSee('&lt;script&gt;',false)->assertDontSee('<script>alert(',false);
        $response=$this->get(route('sgi.executed'))->assertOk()->assertSee('Ver detalle')
            ->assertSee('data-sgi-execution-modal',false)->assertSee('data-sgi-execution-detail',false)
            ->assertSee('FINAL_COMPLETO')->assertSee('&lt;script&gt;',false)->assertDontSee('<script>alert(',false);
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(0,$xpath->query('//table/tbody/tr/td[1]//a')->length);
        self::assertSame(0,$xpath->query('//div[contains(@class,"sgi-note-preview")]//a')->length);
        self::assertSame(1,$xpath->query('//table/tbody/tr/td[last()]//*[@data-panel-action-menu-trigger]')->length);
        self::assertSame(1,$xpath->query('//table/tbody/tr/td[last()]//a[@role="menuitem"]')->length);
        $response->assertDontSee('Historial del activo');
        $response=$this->get(route('sgi.index'))->assertOk();
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        self::assertSame(0,$xpath->query('//table/tbody/tr/td[1]//a')->length);
        self::assertSame(1,$xpath->query('//table/tbody/tr/td[last()]//*[@data-panel-action-menu-trigger]')->length);
        $this->get(route('sgi.elements.observations',['id'=>$element,'execution'=>$execution]))->assertOk()
            ->assertSee('FINAL_COMPLETO')->assertDontSee('Comentario independiente')->assertDontSee('Ver todo el historial')
            ->assertSee('Detalle del mantenimiento')->assertSee('Técnico externo')->assertSee('14/12/2026');
        self::assertSame($text,DB::table('sgi_executions')->where('id',$execution)->value('observations'));
        self::assertSame(1,DB::table('sgi_element_notes')->count());
        self::assertSame($before,DB::table('sgi_planning_audit')->count());
        $other=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Otro activo']));
        $this->get(route('sgi.elements.observations',['id'=>$other,'execution'=>$execution]))->assertNotFound();
        $this->travelBack();
    }

    public function test_execution_detail_is_available_without_observations_and_rejects_other_assets(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-14','rule'=>['mode'=>'dates','dates'=>['2026-12-14']],
        ]));
        $row=$this->service()->upcoming(Auth::guard(),'2026-12-14')[0];
        $schedule=$this->service()->program(Auth::guard(),$row->occurrence_key,1,'2026-12-14');
        $execution=$this->service()->executeSchedule(Auth::guard(),[
            'schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Responsable',
        ]);
        $this->get(route('sgi.elements.observations',['id'=>$element,'execution'=>$execution]))->assertOk()
            ->assertSee('Responsable')->assertSee('Sin observaciones registradas')->assertSee('Sin constancia adjunta.')
            ->assertDontSee('Ver todo el historial');
        $other=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Otro activo']));
        $this->get(route('sgi.elements.observations',['id'=>$other,'execution'=>$execution]))->assertNotFound();
        $this->travelBack();
    }

    public function test_notes_history_is_paginated_preserved_on_inactivation_and_read_only(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        for($i=0;$i<16;$i++) $this->notes()->add(Auth::guard(),$element,[
            'body'=>'Nota '.$i,'category'=>'general','request_id'=>(string)\Illuminate\Support\Str::uuid(),
        ]);
        $this->service()->saveElement(Auth::guard(),array_replace($this->element(),['id'=>$element,'version'=>1,'active'=>0]));
        $before=DB::table('sgi_planning_audit')->count();
        $this->get(route('sgi.elements.observations',$element))->assertOk()->assertSee('Activo inactivo')
            ->assertViewHas('entries',fn($entries)=>$entries->total()===16 && $entries->count()===15);
        $this->get(route('sgi.elements.observations',['id'=>$element,'page'=>2]))->assertOk()
            ->assertViewHas('entries',fn($entries)=>$entries->count()===1);
        self::assertSame(16,DB::table('sgi_element_notes')->count());
        self::assertSame($before,DB::table('sgi_planning_audit')->count());
        $this->get(route('sgi.elements.observations',['id'=>$element,'page'=>0]))->assertSessionHasErrors('page');
        $this->get(route('sgi.elements.observations',999999))->assertNotFound();
    }

    public function test_notes_require_independent_sgi_permissions_and_recheck_revocation(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $input=['body'=>'Comentario','category'=>'general','request_id'=>(string)\Illuminate\Support\Str::uuid()];
        $this->actingAs(User::findOrFail(2));
        $this->get(route('sgi.elements.observations',$element))->assertForbidden();
        $this->postJson(route('sgi.elements.observations.store',$element),$input)->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        DB::table('sgi_role_permissions')->where('permission','sgi.execute')->delete();
        $this->get(route('sgi.elements.observations',$element))->assertOk()->assertDontSee('Guardar observación');
        $this->postJson(route('sgi.elements.observations.store',$element),$input)->assertForbidden();
        DB::table('usuarios_sistema')->where('id',1)->update(['estado'=>0]);
        $this->get(route('sgi.elements.observations',$element))->assertForbidden();
        self::assertSame(0,DB::table('sgi_element_notes')->count());
        Auth::logout();
        $this->get(route('sgi.elements.observations',$element))->assertRedirect(route('login.form'));
    }

    public function test_note_and_audit_rollback_together_on_failure(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $fail=true;
        DB::connection()->beforeExecuting(function ($query) use (&$fail) {
            if ($fail && str_starts_with($query,'insert into `sgi_planning_audit`')) throw new \RuntimeException('Synthetic audit failure');
        });
        try {
            $this->notes()->add(Auth::guard(),$element,['body'=>'No persistir','category'=>'general','request_id'=>(string)\Illuminate\Support\Str::uuid()]);
            self::fail('Expected audit failure');
        } catch (\RuntimeException $error) {
            self::assertSame('Synthetic audit failure',$error->getMessage());
        } finally { $fail=false; }
        self::assertSame(0,DB::table('sgi_element_notes')->count());
        self::assertSame(0,DB::table('sgi_planning_audit')->where('action','element.note_added')->count());
    }

    public function test_history_handles_pending_activation_without_losing_existing_data(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        Schema::drop('sgi_element_notes');
        $this->get(route('sgi.elements.observations',$element))->assertOk()->assertSee('pendientes de activar')
            ->assertDontSee('Guardar observación');
        $this->postJson(route('sgi.elements.observations.store',$element),[
            'body'=>'No guardar','category'=>'general','request_id'=>(string)\Illuminate\Support\Str::uuid(),
        ])->assertStatus(503);
    }

    private function dashboard(): array
    {
        return app(\App\Services\Sgi\DashboardService::class)->overview(Auth::guard(), '2026-12-14');
    }

    private function semesterDashboard(int $year = 2026, int $semester = 2): array
    {
        return app(\App\Services\Sgi\SemesterDashboardService::class)->summary(Auth::guard(), $year, $semester);
    }

    public function test_sgi_monthly_indicators_separate_due_month_and_actual_execution(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-02-20 10:00:00','America/Bogota'));
        $service=$this->service();
        for ($i=1; $i<=5; $i++) {
            $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1,'name'=>'Indicador '.$i]));
            $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-01-01',
                'rule'=>['mode'=>'dates','dates'=>[$i===5 ? '2026-02-20' : '2026-01-15']]]));
        }
        $rows=collect($service->upcoming(Auth::guard(),'2026-02-20'))->keyBy(fn ($row)=>$row->snapshot['element']['name']);
        $executions=[];
        foreach ([1=>'2026-01-15',2=>'2026-02-02',5=>'2026-02-19'] as $i=>$date) {
            $row=$rows['Indicador '.$i];
            $schedule=$service->program(Auth::guard(),$row->occurrence_key,1,'2026-02-02');
            $executions[$i]=$service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>$date,'performed_by'=>'Prueba']);
        }
        $beforeAudit=DB::table('sgi_planning_audit')->count();
        $report=app(\App\Services\Sgi\SemesterDashboardService::class);
        $january=$report->summary(Auth::guard(),2026,0,1)['indicators'];
        self::assertSame([4,2,1,1,0,50,25],array_values(array_intersect_key($january,array_flip(['required','scheduled','on_time','performed','late','scheduling_rate','compliance_rate']))));
        $february=$report->summary(Auth::guard(),2026,0,2)['indicators'];
        self::assertSame(1,$february['required']);
        self::assertSame(1,$february['on_time']);
        self::assertSame(2,$february['performed']);
        self::assertSame(1,$february['late']);
        $annual=$report->summary(Auth::guard(),2026,0,0);
        self::assertSame(5,$annual['indicators']['required']);
        self::assertSame(3,$annual['indicators']['scheduled']);
        self::assertSame(2,$annual['indicators']['on_time']);
        self::assertSame(3,$annual['indicators']['performed']);
        self::assertSame(40,$annual['indicators']['compliance_rate']);
        self::assertCount(12,$annual['monthly']);
        $annualPage=$this->get(route('sgi.dashboard',['anio'=>2026,'mes'=>0]))->assertOk()->assertSee('Resumen anual de 2026')->assertSee('Cumplimiento a tiempo')->assertSee('40%')->assertSee('Detalle por mes')
            ->assertDontSee('Consultar semestre')->assertDontSee('Semestre (si no hay mes)');
        $annualPage->assertSee('data-semester-count="executed"',false)->assertSee('Intervenciones previstas que fueron ejecutadas.');
        foreach (['activos','activos_sin_intervencion','required','scheduled','on_time','performed','late','executed','programmed','pending','cancelled'] as $type) {
            $annualPage->assertSee('href="'.e(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>0,'tipo'=>$type])).'"',false);
        }
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>0,'tipo'=>'performed']))->assertOk()->assertViewHas('totalQuantity',3);
        $this->get(route('sgi.dashboard'))->assertOk()->assertViewHas('report',fn ($value)=>$value['month']===2 && $value['indicators']['performed']===2);
        foreach (['activos'=>5,'no_exigibles'=>4,'required'=>1,'scheduled'=>1,'on_time'=>1,'performed'=>2,'late'=>1,
            'executed'=>1,'programmed'=>0,'pending'=>0,'cancelled'=>0] as $type=>$quantity) {
            $response=$this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>2,'tipo'=>$type]))->assertOk()
                ->assertViewHas('totalQuantity',$quantity)->assertSee('Volver al resumen');
            if ($type==='late') $response->assertSee('Indicador 2')->assertSee('15/01/2026')->assertSee('02/02/2026')->assertDontSee('Indicador 5');
        }
        $this->getJson(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>2,'tipo'=>'invalido']))->assertUnprocessable();
        $this->getJson(route('sgi.dashboard',['mes'=>13]))->assertUnprocessable();
        self::assertSame($beforeAudit,DB::table('sgi_planning_audit')->count());
        $service->reverseExecution(Auth::guard(),$executions[2],'Correccion de prueba');
        $reversed=$report->summary(Auth::guard(),2026,0,2)['indicators'];
        self::assertSame(1,$reversed['performed']);
        self::assertSame(0,$reversed['late']);
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>2,'tipo'=>'late']))->assertOk()->assertViewHas('totalQuantity',0);
        $this->actingAs(User::findOrFail(2));
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>2,'tipo'=>'late']))->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        DB::table('usuarios_sistema')->where('id',1)->update(['estado'=>0]);
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>2,'tipo'=>'late']))->assertForbidden();
        Auth::logout();
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>2,'tipo'=>'late']))->assertRedirect(route('login.form'));
        $this->travelBack();
    }

    public function test_sgi_dashboard_prioritizes_selected_period_and_links_to_its_detail(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        foreach (['2026-12-01','2026-12-05','2026-12-10','2026-12-14','2026-12-15','2026-12-16','2026-12-17'] as $i=>$date) {
            $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1,'name'=>'Activo '.($i+1)]));
            $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-01-01',
                'rule'=>['mode'=>'dates','dates'=>[$date]]]));
        }
        $upcoming=collect($service->upcoming(Auth::guard(),'2026-12-14'))->keyBy('scheduled_end');
        $service->program(Auth::guard(),$upcoming['2026-12-05']->occurrence_key,1,'2026-12-14');
        $done=$service->program(Auth::guard(),$upcoming['2026-12-17']->occurrence_key,1,'2026-12-14');
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$done,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Prueba']);
        $before=DB::table('sgi_planning_audit')->count();
        $response=$this->get(route('sgi.dashboard',['anio'=>2026,'mes'=>12]))->assertOk()
            ->assertSee('Diciembre de 2026')->assertSee('1 al 31 de diciembre de 2026')->assertSee('Por programar')
            ->assertSee('Intervenciones por atender')->assertSee('Actividad reciente')->assertSee('reportes-distribution-chart',false)
            ->assertSee('Vencida · Programada')->assertDontSee('Seguimiento de las intervenciones SGI');
        $response->assertViewHas('report',function ($report) use ($upcoming) {
            $rows=$report['priority'];
            return count($rows)===5 && array_column($rows,'end')===['2026-12-01','2026-12-05','2026-12-10','2026-12-14','2026-12-15']
                && $rows[1]['type']==='programmed' && $rows[1]['overdue'] && !$rows[3]['overdue']
                && $rows[1]['key']===$upcoming['2026-12-05']->occurrence_key;
        });
        $key=$upcoming['2026-12-05']->occurrence_key;
        $link=route('sgi.dashboard.detail',['anio'=>2026,'mes'=>12,'tipo'=>'programmed','page'=>1]).'#intervencion-'.sha1($key);
        $response->assertDontSee('Ver detalle')->assertDontSee('<th>Acción</th>',false);
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>12,'tipo'=>'programmed','page'=>1]))->assertOk()
            ->assertSee('id="intervencion-'.sha1($key).'"',false)->assertSee('Activo 2');
        $this->get(route('sgi.dashboard',['anio'=>2027,'mes'=>1]))->assertOk()
            ->assertViewHas('report',fn ($report)=>$report['priority']===[])->assertSee('No hay intervenciones pendientes en este período.');
        $this->get(route('sgi.dashboard',['anio'=>2026,'semestre'=>2,'mes'=>'']))->assertOk()
            ->assertViewHas('report',fn ($report)=>$report['month']===null && $report['from']==='2026-07-01')
            ->assertDontSee('name="semestre"',false)->assertSee('data-legacy-semester',false)->assertSee('Segundo semestre');
        self::assertSame($before,DB::table('sgi_planning_audit')->count());
        self::assertSame(2,DB::table('sgi_schedules')->count());
        $this->travelBack();
    }

    public function test_annual_dashboard_includes_both_semesters(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['quantity'=>1,'mode'=>'individual']));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'quantity'=>1,'anchor'=>'2025-12-01','rule'=>['mode'=>'calendar','months'=>[3,9],'slots'=>[[1,15]]],
        ]));
        $annual=$this->semesterDashboard(2026,0);
        self::assertSame('2026-01-01',$annual['from']);
        self::assertSame('2026-12-31',$annual['until']);
        self::assertSame($this->semesterDashboard(2026,1)['totals']['required']+$this->semesterDashboard(2026,2)['totals']['required'],$annual['totals']['required']);
        self::assertGreaterThan(0,$annual['totals']['required']);
        $this->get(route('sgi.dashboard',['anio'=>2026,'semestre'=>0]))->assertOk()->assertSee('Todo el año');
        $period=app(\App\Services\SemestreService::class)->desdeRequest(\Illuminate\Http\Request::create('/panel/reportes','GET',['anio'=>2026,'semestre'=>0]));
        self::assertSame('2026-01-01',$period['inicio']);
        self::assertSame('2026-12-31',$period['fin']);
    }

    public function test_sgi_indicators_handle_year_boundary_and_empty_months(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-20 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'dates','dates'=>['2026-12-31']]]));
        $row=$service->upcoming(Auth::guard(),'2027-01-20')[0];
        $schedule=$service->program(Auth::guard(),$row->occurrence_key,1,'2027-01-04');
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2027-01-04','performed_by'=>'Prueba']);
        $dashboard=app(\App\Services\Sgi\SemesterDashboardService::class);
        $december=$dashboard->summary(Auth::guard(),2026,0,12)['indicators'];
        self::assertSame(1,$december['required']);
        self::assertSame(0,$december['on_time']);
        self::assertSame(0,$december['performed']);
        $january=$dashboard->summary(Auth::guard(),2027,0,1)['indicators'];
        self::assertSame(0,$january['required']);
        self::assertNull($january['compliance_rate']);
        self::assertSame(1,$january['performed']);
        self::assertSame(1,$january['late']);
        self::assertSame(1,$dashboard->summary(Auth::guard(),2027,0,0)['indicators']['performed']);
        $this->get(route('sgi.dashboard',['anio'=>2027,'mes'=>1]))->assertOk()->assertSee('Sin intervenciones previstas');
        $this->travelBack();
    }

    public function test_semester_dashboard_uses_independent_occurrences_and_read_only_totals(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['quantity'=>1,'mode'=>'individual']));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'quantity'=>1,'anchor'=>'2026-11-30','rule'=>['mode'=>'calendar','months'=>[12],'slots'=>[[1,15],[16,31]]],
        ]));
        $upcoming=$this->service()->upcoming(Auth::guard(),'2026-12-14');
        $schedule=$this->service()->program(Auth::guard(),$upcoming[0]->occurrence_key,1,'2026-12-14');
        $this->service()->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Prueba']);
        $before=[];
        foreach(DB::select('SHOW TABLES') as $table) {
            $name=array_values((array)$table)[0];$before[$name]=DB::table($name)->get()->toJson();
        }
        $report=$this->semesterDashboard();
        self::assertSame(2,$report['totals']['required']);
        self::assertSame(1,$report['totals']['executed']);
        self::assertSame(1,$report['totals']['pending']);
        self::assertSame(0,$report['totals']['programmed']);
        self::assertSame(50,$report['compliance']);
        self::assertCount(2,$report['rows']);
        self::assertCount(2,$report['recent']);
        $this->get(route('sgi.dashboard',['anio'=>2026,'semestre'=>2]))->assertOk()
            ->assertSee('Periodo')->assertSee('50%')->assertSee('Estado de las intervenciones')->assertSee('Actividad reciente')
            ->assertSee('sgi-metric-grid',false)->assertSee('reportes-distribution-chart',false);
        foreach($before as $table=>$values)self::assertSame($values,DB::table($table)->get()->toJson(),$table);
        $this->travelBack();
    }

    public function test_semester_dashboard_projects_individual_interval_from_real_execution(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        $schedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']);
        $first=$this->semesterDashboard(2026,2);
        self::assertSame(1,$first['totals']['required']);
        self::assertSame(1,$first['totals']['executed']);
        $next=$this->semesterDashboard(2027,1);
        self::assertSame(1,$next['totals']['required']);
        self::assertSame(1,$next['totals']['pending']);
        self::assertSame('2027-01-14',$next['rows'][0]['end']);
        self::assertSame([],$next['reviewPlans']);
        $plan=(int) DB::table('sgi_plans')->value('id');
        $window=(new \App\Services\Sgi\ActivityGenerator())->generate('sgi-plan:'.$plan,'2026-12-01','2026-12-01','2027-02-01',
            ['mode'=>'dates','dates'=>['2027-02-01']])[0];
        (new \App\Infrastructure\Sgi\ActivityStore(DB::connection()))->create('sgi-plan:'.$plan,$window,1);
        $review=$this->semesterDashboard(2027,1);
        self::assertSame([$plan],$review['reviewPlans']);
        $this->get(route('sgi.dashboard',['anio'=>2027,'semestre'=>1]))->assertOk()->assertSee('ciclos pendientes de revisión');
        self::assertSame(2,DB::table('sgi_activities')->count());
        $this->travelBack();
    }

    public function test_semester_dashboard_reconciles_partial_quantities_and_reversals_without_double_counting(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['quantity'=>10]));
        $plan=$this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'quantity'=>10,'anchor'=>'2026-12-01','rule'=>['mode'=>'dates','dates'=>['2026-12-15']],
        ]));
        $window=(new \App\Services\Sgi\ActivityGenerator())->generate('sgi-plan:'.$plan,'2026-12-01','2026-12-01','2026-12-31',['mode'=>'dates','dates'=>['2026-12-15']])[0];
        $store=new \App\Infrastructure\Sgi\ActivityStore(DB::connection());
        $activity=$store->create('sgi-plan:'.$plan,$window,10);
        $store->append($activity,0,'partial','execute',3,'Ejecución parcial','usuario_sistema:1');
        $store->append($activity,1,'extra','expand',2,'Ampliación','usuario_sistema:1');
        $store->append($activity,2,'cancel','cancel',2,'Cancelación','usuario_sistema:1');
        $report=$this->semesterDashboard();
        self::assertSame(10,$report['totals']['required']);
        self::assertSame(3,$report['totals']['executed']);
        self::assertSame(3,$report['indicators']['undated']);
        self::assertSame(0,$report['indicators']['on_time']);
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'semestre'=>2,'tipo'=>'executed']))->assertOk()->assertViewHas('totalQuantity',3);
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'semestre'=>2,'tipo'=>'cancelled']))->assertOk()->assertViewHas('totalQuantity',2);
        self::assertSame(7,$report['totals']['pending']);
        self::assertSame(2,$report['totals']['cancelled']);
        self::assertSame(30,$report['compliance']);
        self::assertCount(1,$report['rows']);
        $store->append($activity,3,'undo','reverse',null,'Reversión','usuario_sistema:1',[], 'cancel');
        $report=$this->semesterDashboard();
        self::assertSame(12,$report['totals']['required']);
        self::assertSame(9,$report['totals']['pending']);
        self::assertSame(0,$report['totals']['cancelled']);
        self::assertSame(25,$report['compliance']);
    }

    public function test_semester_dashboard_separates_due_period_from_execution_date_and_active_catalog(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-04 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-01','rule'=>['mode'=>'dates','dates'=>['2026-12-31','2027-01-15','2027-07-01']],
        ]));
        $upcoming=$this->service()->upcoming(Auth::guard(),'2026-12-14');
        $schedule=$this->service()->program(Auth::guard(),$upcoming[0]->occurrence_key,1,'2027-01-04');
        $this->service()->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2027-01-04','performed_by'=>'Prueba']);
        $first=$this->semesterDashboard(2026,2);
        self::assertSame(2,$first['totals']['required']);
        self::assertSame(2,$first['totals']['executed']);
        self::assertSame(100,$first['compliance']);
        $second=$this->semesterDashboard(2027,1);
        self::assertSame(2,$second['totals']['required']);
        self::assertSame(0,$second['totals']['executed']);
        self::assertSame(2,$second['totals']['pending']);
        self::assertCount(1,$second['rows']);
        $this->service()->saveElement(Auth::guard(),array_replace($this->element(),['id'=>$element,'version'=>1,'active'=>0]));
        $first=$this->semesterDashboard(2026,2);
        self::assertSame(0,$first['totals']['active_elements']);
        self::assertSame(2,$first['totals']['executed']);
        self::assertSame(2,$first['totals']['required']);
        $this->travelBack();
    }

    public function test_semester_dashboard_distinguishes_unscheduled_future_and_unplanned_assets(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-14','rule'=>['mode'=>'interval','unit'=>'years','every'=>1],
        ]));
        $this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Sin plan']));
        $location=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Actividad de ubicación','mode'=>'space','quantity'=>1]));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($location),[
            'quantity'=>1,'anchor'=>'2026-12-14','rule'=>['mode'=>'interval','unit'=>'years','every'=>1],
        ]));
        $report=$this->semesterDashboard();
        self::assertSame(4,$report['totals']['active_elements']);
        self::assertSame(2,$report['totals']['not_required']);
        self::assertSame(1,$report['totals']['not_required_assets']);
        self::assertSame(1,$report['totals']['without_plan']);
        self::assertSame(0,$report['totals']['required']);
        self::assertSame(0,$report['compliance']);
        $this->get(route('sgi.dashboard',['anio'=>2026,'semestre'=>2,'detalle'=>'no_exigibles']))->assertOk()
            ->assertViewHas('detailRows',fn($rows)=>$rows->total()===2);
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'semestre'=>2,'tipo'=>'activos_sin_intervencion']))
            ->assertOk()->assertViewHas('totalQuantity',1)->assertDontSee('Actividad de ubicación');
        $this->getJson(route('sgi.dashboard',['semestre'=>3]))->assertUnprocessable();
        $this->getJson(route('sgi.dashboard',['detalle_page'=>0]))->assertUnprocessable();
        $this->getJson(route('sgi.dashboard',['anio'=>2199]))->assertUnprocessable();
    }

    public function test_semester_dashboard_keeps_programmed_and_pending_quantities_disjoint(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-01','rule'=>['mode'=>'dates','dates'=>['2026-12-15','2026-12-31']],
        ]));
        $upcoming=$this->service()->upcoming(Auth::guard(),'2026-12-14');
        $this->service()->program(Auth::guard(),$upcoming[0]->occurrence_key,1,'2026-12-15');
        $report=$this->semesterDashboard();
        self::assertSame(4,$report['totals']['required']);
        self::assertSame(2,$report['totals']['programmed']);
        self::assertSame(2,$report['totals']['pending']);
        self::assertSame(0,$report['totals']['executed']);
        self::assertSame($report['totals']['required'],$report['totals']['executed']+$report['totals']['programmed']+$report['totals']['pending']);
        $this->get(route('sgi.dashboard',['anio'=>2026,'semestre'=>2,'detalle'=>'programados']))->assertOk()
            ->assertViewHas('detailRows',fn($rows)=>$rows->total()===1);
    }

    public function test_dashboard_is_read_only_and_distinguishes_plans_from_occurrences(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-14','rule'=>['mode'=>'dates','dates'=>['2026-12-14','2026-12-21']],
        ]));
        $before=[];
        foreach(DB::select('SHOW TABLES') as $table) {
            $name=array_values((array)$table)[0]; $before[$name]=DB::table($name)->get()->toJson();
        }
        $summary=$this->dashboard();
        self::assertSame(['active_plans'=>1,'sin_programar'=>1,'programados'=>0,'ejecutados'=>0],$summary['totals']);
        self::assertSame(['upcoming'=>2,'programmed'=>0,'executed'=>0],$summary['activities']);
        foreach($before as $table=>$values) self::assertSame($values,DB::table($table)->get()->toJson(),$table);
        $this->get(route('sgi.dashboard'))->assertOk()->assertSee('Resumen de intervenciones')->assertSee('Actividad reciente');
    }

    public function test_dashboard_tracks_programming_execution_and_repeated_plan_without_double_counting(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-14','rule'=>['mode'=>'dates','dates'=>['2026-12-14','2026-12-21']],
        ]));
        $row=$this->service()->upcoming(Auth::guard(),'2026-12-14')[0];
        $id=$this->service()->program(Auth::guard(),$row->occurrence_key,1,'2026-12-14');
        self::assertSame(['active_plans'=>1,'sin_programar'=>0,'programados'=>1,'ejecutados'=>0],$this->dashboard()['totals']);
        $this->service()->executeSchedule(Auth::guard(),['schedule_id'=>$id,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona sintética']);
        self::assertSame(['active_plans'=>1,'sin_programar'=>0,'programados'=>0,'ejecutados'=>1],$this->dashboard()['totals']);
        $next=$this->service()->upcoming(Auth::guard(),'2026-12-14')[0];
        $this->service()->program(Auth::guard(),$next->occurrence_key,1,'2026-12-21');
        $summary=$this->dashboard();
        self::assertSame(['active_plans'=>1,'sin_programar'=>0,'programados'=>1,'ejecutados'=>1],$summary['totals']);
        self::assertSame(['upcoming'=>0,'programmed'=>1,'executed'=>1],$summary['activities']);
        $this->travelBack();
    }

    public function test_dashboard_separates_future_plans_and_elements_without_plan(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Sin plan']));
        $plan=$this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'anchor'=>'2026-12-14','rule'=>['mode'=>'interval','unit'=>'years','every'=>1],
        ]));
        $summary=$this->dashboard();
        self::assertSame(1,$summary['totals']['sin_programar']);
        self::assertSame(0,$summary['activities']['upcoming']);
        self::assertSame(1,$summary['withoutPlan']);
        DB::table('sgi_plans')->where('id',$plan)->update(['active'=>0]);
        self::assertSame(0,$this->dashboard()['totals']['active_plans']);
        self::assertSame(2,$this->dashboard()['withoutPlan']);
    }

    public function test_dashboard_filters_paginate_and_never_grant_ti_role_sgi_access(): void
    {
        for($i=0;$i<21;$i++) {
            $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Equipo '.$i]));
            $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),['anchor'=>'2026-12-14']));
        }
        $this->get(route('sgi.dashboard',['estado'=>'sin_programar','q'=>'Equipo','page'=>2]))->assertOk()
            ->assertViewHas('rows',fn($rows)=>$rows->count()===1 && $rows->total()===21);
        $this->get(route('sgi.dashboard',['estado'=>'programados']))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===0);
        $this->get(route('sgi.dashboard',['q'=>'inexistente']))->assertOk()->assertViewHas('rows',fn($rows)=>$rows->total()===0);
        $this->getJson(route('sgi.dashboard',['estado'=>'invalid']))->assertUnprocessable();
        $this->getJson(route('sgi.dashboard',['page'=>0]))->assertUnprocessable();
        $this->actingAs(User::findOrFail(2));
        $this->get(route('sgi.dashboard'))->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        DB::table('usuarios_sistema')->where('id',1)->update(['estado'=>0]);
        $this->get(route('sgi.dashboard'))->assertForbidden();
        Auth::logout();
        $this->get(route('sgi.dashboard'))->assertRedirect(route('login.form'));
    }
    private function element(): array { return ['version'=>0,'name'=>'Botiquines de prueba','mode'=>'quantity','quantity'=>2,'active'=>1,'reason'=>'Alta sintética']; }
    private function plan(int $element): array
    {
        return ['version'=>0,'element_id'=>$element,'intervention'=>'Inspección','responsible'=>'Responsable sintético','quantity'=>2,
            'anchor'=>'2026-01-01','until'=>null,'rule'=>['mode'=>'calendar','months'=>range(1,12),'slots'=>[[1,15],[16,31]]],
            'document_policy'=>'closure','active'=>1,'reason'=>'Alta sintética'];
    }

    public function test_individual_interval_execution_reanchors_only_its_own_plan(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $first=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1,'name'=>'Equipo A']));
        $second=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1,'name'=>'Equipo B']));
        foreach ([$first,$second] as $element) {
            $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
                'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        }
        $rows=collect($service->upcoming(Auth::guard(),'2026-12-14'));
        self::assertCount(2,$rows);
        $a=$rows->first(fn ($row) => $row->snapshot['element']['id']===$first);
        $b=$rows->first(fn ($row) => $row->snapshot['element']['id']===$second);
        self::assertSame('2026-12-01',$a->scheduled_start);
        $schedule=$service->program(Auth::guard(),$a->occurrence_key,1,'2026-12-14');
        self::assertNull(DB::table('sgi_cycle_origins')->where('schedule_id',$schedule)->value('origin_execution_id'));
        $execution=$service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']);
        self::assertSame('execution:'.$execution,DB::table('sgi_quantity_events')->where('type','execute')->value('request_id'));
        $rows=collect($service->upcoming(Auth::guard(),'2026-12-14'));
        $next=$rows->first(fn ($row) => $row->snapshot['element']['id']===$first);
        self::assertSame('2027-01-14',$next->scheduled_start);
        self::assertNotNull($rows->firstWhere('occurrence_key',$b->occurrence_key));
        $proposal=$service->propose(Auth::guard(),2027);
        $proposalRows=$service->proposal(Auth::guard(),$proposal)->rows;
        self::assertArrayHasKey($next->occurrence_key,$proposalRows);
        self::assertSame('execution:'.$execution,$proposalRows[$next->occurrence_key]['window']['origin_execution_id']);
        $service->confirm(Auth::guard(),$proposal,0,'Confirmación sintética');
        $nextSchedule=$service->program(Auth::guard(),$next->occurrence_key,1,'2027-01-14');
        self::assertSame($execution,(int)DB::table('sgi_cycle_origins')->where('schedule_id',$nextSchedule)->value('origin_execution_id'));
        self::assertSame(1,DB::table('sgi_quantity_events')->where('type','execute')->count());
        $this->travelTo(\Carbon\Carbon::parse('2027-01-14 10:00:00','America/Bogota'));
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$nextSchedule,'fecha_ejecucion'=>'2027-01-14','performed_by'=>'Persona']);
        $rows=collect($service->upcoming(Auth::guard(),'2027-01-14'));
        self::assertSame('2027-02-14',$rows->first(fn ($row) => $row->snapshot['element']['id']===$first)->scheduled_start);
        self::assertCount(2,$service->executed(Auth::guard(),''));
        $this->travelBack();
    }

    public function test_individual_cycle_rejects_duplicates_and_rolls_back_execution_and_pdf(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        \Illuminate\Support\Facades\Storage::fake('local');
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $input=array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-14',
            'rule'=>['mode'=>'dates','dates'=>['2026-12-14']]]);
        $plan=$service->savePlan(Auth::guard(),$input);
        $row=$service->upcoming(Auth::guard(),'2026-12-14')[0];
        $this->get(route('sgi.index',['plan_edit'=>$plan]))->assertOk()->assertViewHas('planDateLocked',false);
        $schedule=$service->program(Auth::guard(),$row->occurrence_key,1,'2026-12-14');
        $response=$this->get(route('sgi.index',['plan_edit'=>$plan]))->assertOk()->assertViewHas('planDateLocked',true);
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent());
        $xpath=new \DOMXPath($dom);
        self::assertSame(1,$xpath->query('//div[@data-user-create-modal]//input[@name="anchor"][@readonly]')->length);
        try { $service->program(Auth::guard(),$row->occurrence_key,1,'2026-12-14'); self::fail('Duplicate schedule accepted.'); }
        catch (\DomainException $e) { self::assertSame(1,DB::table('sgi_schedules')->count()); }
        try { $service->savePlan(Auth::guard(),array_replace($input,['id'=>$plan,'version'=>1,'anchor'=>'2026-12-15'])); self::fail('Scheduled plan changed.'); }
        catch (\DomainException $e) { self::assertSame('2026-12-14',DB::table('sgi_plans')->where('id',$plan)->value('anchor')); }
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.execute'),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona'])->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        DB::unprepared("CREATE TRIGGER sgi_cycle_audit_fail BEFORE INSERT ON sgi_planning_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit failure'");
        try {
            $pdf=\Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\nsynthetic");
            $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona'],$pdf);
            self::fail('Audit failure ignored.');
        } catch (\Illuminate\Database\QueryException $e) {
            self::assertSame(0,DB::table('sgi_executions')->count());
            self::assertSame(0,DB::table('sgi_activities')->count());
            self::assertSame([],\Illuminate\Support\Facades\Storage::disk('local')->allFiles('sgi/constancias'));
        } finally { DB::unprepared('DROP TRIGGER sgi_cycle_audit_fail'); }
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']);
        try { $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']); self::fail('Duplicate execution accepted.'); }
        catch (\DomainException $e) { self::assertSame(1,DB::table('sgi_executions')->count()); }
        $this->travelBack();
    }

    public function test_individual_dates_remain_fixed_after_early_execution(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'dates','dates'=>['2026-12-21','2027-01-18']]]));
        $rows=collect($service->upcoming(Auth::guard(),'2026-12-14'));
        self::assertSame(['2026-12-21','2027-01-18'],$rows->pluck('scheduled_start')->all());
        $schedule=$service->program(Auth::guard(),$rows[0]->occurrence_key,1,'2026-12-14');
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']);
        $rows=$service->upcoming(Auth::guard(),'2026-12-14');
        self::assertCount(1,$rows);
        self::assertSame('2027-01-18',$rows[0]->scheduled_start);
        $this->travelBack();
    }

    public function test_cycle_reconciliation_replays_reversal_and_reexecution_in_registration_order(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $plan=$service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        $schedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        $first=$service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-10','performed_by'=>'Persona']);
        $activity=DB::table('sgi_activities')->first();
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.reverse',$first),['reason'=>'Corrección'])->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        $this->post(route('sgi.reverse',$first),['reason'=>''])->assertSessionHasErrors('reason');
        self::assertNull(DB::table('sgi_executions')->where('id',$first)->value('reversed_at'));
        DB::unprepared("CREATE TRIGGER sgi_reverse_fail BEFORE INSERT ON sgi_execution_reversals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='reverse failure'");
        try { $service->reverseExecution(Auth::guard(),$first,'Corrección'); self::fail('Expected failure'); }
        catch (\Illuminate\Database\QueryException $e) { self::assertSame(1,DB::table('sgi_quantity_events')->count()); }
        finally { DB::unprepared('DROP TRIGGER sgi_reverse_fail'); }
        self::assertNull(DB::table('sgi_executions')->where('id',$first)->value('reversed_at'));
        $this->post(route('sgi.reverse',$first),['reason'=>'Corrección'])->assertRedirect(route('sgi.executed'));
        self::assertCount(1,$service->programmed(Auth::guard(),''));
        $this->post(route('sgi.reverse',$first),['reason'=>'Otra vez'])->assertSessionHasErrors('planning');
        $cycle=app(\App\Services\Sgi\CycleReconciliation::class)->inspect(Auth::guard(),$plan,'2027-12-31','2026-12-14')['cycle'];
        self::assertTrue($cycle['history']['executions']['execution:'.$first]['reversed']);
        self::assertEmpty($cycle['history']['active']);
        $second=$service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']);
        $cycle=app(\App\Services\Sgi\CycleReconciliation::class)->inspect(Auth::guard(),$plan,'2027-12-31','2026-12-14')['cycle'];
        self::assertSame('execution:'.$second,$cycle['history']['active'][$activity->occurrence_key]);
        self::assertSame('2027-01-14',$cycle['proposed'][0]['start']);
        self::assertCount(2,$service->executed(Auth::guard(),''));
        $this->get(route('sgi.executed'))->assertOk()->assertSee('Revertida el')->assertSee('Corrección');
        $this->travelBack();
    }

    public function test_retiring_plan_rolls_back_if_audit_fails(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $plan=$service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'dates','dates'=>['2026-12-14']]]));
        $schedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        $enabled=true;
        DB::listen(function ($query) use (&$enabled) {
            if ($enabled && str_contains($query->sql,'insert into `sgi_planning_audit`')) throw new \RuntimeException('Audit failure');
        });
        try {
            $service->retirePlan(Auth::guard(),$element,$plan,['version'=>1,'reason'=>'Prueba','confirm'=>1]);
            self::fail('Audit failure was ignored');
        } catch (\RuntimeException $exception) {
            self::assertSame('Audit failure',$exception->getMessage());
        } finally {
            $enabled=false;
        }
        self::assertSame(1,(int)DB::table('sgi_plans')->where('id',$plan)->value('active'));
        self::assertSame(0,DB::table('sgi_planning_audit')->where('action','schedule.cancelled')->count());
        self::assertSame(0,DB::table('sgi_activities')->count());
        self::assertSame($schedule,$service->programmed(Auth::guard(),'')[0]->id);
        $this->travelBack();
    }

    public function test_retiring_location_plan_cancels_all_its_schedules_without_affecting_another_plan(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'space','quantity'=>1]));
        $plan=$service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'intervention'=>'Mantenimiento de la ubicación','anchor'=>'2026-12-01',
            'rule'=>['mode'=>'dates','dates'=>['2026-12-14','2026-12-21']]]));
        $other=$service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'intervention'=>'Inspección','anchor'=>'2026-12-01',
            'rule'=>['mode'=>'dates','dates'=>['2026-12-22']]]));
        $rows=collect($service->upcoming(Auth::guard(),'2026-12-14'))->filter(fn($row)=>(int)$row->snapshot['plan']['id']===$plan)->values();
        self::assertCount(2,$rows);
        foreach ($rows as $row) $service->program(Auth::guard(),$row->occurrence_key,1,$row->scheduled_start);
        $this->get(route('sgi.spaces.element',$element))->assertOk()->assertSee('Retirar plan');
        $this->post(route('sgi.plans.retire',['id'=>$element,'plan'=>$plan]),['version'=>1,'reason'=>'Actividad finalizada','confirm'=>1])->assertRedirect();
        self::assertSame(2,DB::table('sgi_planning_audit')->where('action','schedule.cancelled')->count());
        self::assertSame(1,(int)DB::table('sgi_plans')->where('id',$other)->value('active'));
        self::assertSame(0,count($service->programmed(Auth::guard(),'')));
        self::assertSame(1,count($service->upcoming(Auth::guard(),'2026-12-14')));
        $this->get(route('sgi.spaces.element',$element))->assertOk()->assertSee('Programaciones canceladas (2)')->assertSee('Actividad finalizada');
        $this->travelBack();
    }

    public function test_retiring_a_plan_cancels_pending_schedules_and_preserves_executions_and_evidence(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $disk=\Illuminate\Support\Facades\Storage::fake('local');
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $plan=$service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        $firstSchedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        $execution=$service->executeSchedule(Auth::guard(),['schedule_id'=>$firstSchedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona'],
            \Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\nfixture"));
        $path=DB::table('sgi_executions')->where('id',$execution)->value('evidence_path');
        $nextSchedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2027-01-14');
        $url=route('sgi.plans.retire',['id'=>$element,'plan'=>$plan]);
        $input=['version'=>1,'reason'=>'Cambio de procedimiento','confirm'=>1];
        $other=$service->saveElement(Auth::guard(),array_replace($this->element(),['name'=>'Otro','mode'=>'individual','quantity'=>1]));
        $this->post(route('sgi.plans.retire',['id'=>$other,'plan'=>$plan]),$input)->assertNotFound();
        $this->post($url,array_replace($input,['version'=>99]))->assertSessionHasErrors();
        $this->post($url,array_replace($input,['reason'=>'   ']))->assertSessionHasErrors();
        self::assertSame(0,DB::table('sgi_planning_audit')->where('action','schedule.cancelled')->count());
        $role=DB::table('sgi_user_roles')->where('user_id',1)->value('role_id');
        DB::table('sgi_role_permissions')->where('role_id',$role)->where('permission','sgi.cancel')->delete();
        $this->post($url,$input)->assertForbidden();
        DB::table('sgi_role_permissions')->insert(['role_id'=>$role,'permission'=>'sgi.cancel']);
        $this->actingAs(User::findOrFail(2))->post($url,$input)->assertForbidden();
        $this->actingAs(User::findOrFail(1))->post($url,$input)->assertRedirect();
        self::assertSame(0,(int)DB::table('sgi_plans')->where('id',$plan)->value('active'));
        self::assertSame(1,DB::table('sgi_planning_audit')->where('action','plan.retired')->where('subject',(string)$plan)->count());
        self::assertSame(1,DB::table('sgi_planning_audit')->where('action','schedule.cancelled')->where('subject',(string)$nextSchedule)->count());
        self::assertSame([], $service->programmed(Auth::guard(),''));
        $disk->assertExists($path);
        $this->get(route('sgi.evidence',$execution))->assertOk();
        $this->get(route('sgi.spaces.element',$element))->assertOk()->assertSee('Plan retirado')->assertSee('Cambio de procedimiento')->assertSee('Programaciones canceladas');
        $this->get(route('sgi.index',['q'=>'Botiquines de prueba']))->assertOk()
            ->assertViewHas('displayRows',fn($rows)=>count($rows)===1 && $rows[0]['row']['plan']===null && $rows[0]['row']['frequency']==='Sin plan');
        $dashboard=$this->semesterDashboard(2027,0);
        self::assertSame(1,$dashboard['totals']['cancelled']);
        self::assertSame(0,$dashboard['totals']['programmed']);
        try { $service->executeSchedule(Auth::guard(),['schedule_id'=>$nextSchedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona']); self::fail('Cancelled schedule accepted'); }
        catch (\DomainException $e) { self::assertStringContainsString('cancelada',$e->getMessage()); }
        $this->post($url,$input)->assertSessionHasErrors();
        self::assertSame(1,DB::table('sgi_planning_audit')->where('action','plan.retired')->where('subject',(string)$plan)->count());
        $service->reverseExecution(Auth::guard(),$execution,'Corrección posterior');
        self::assertSame([], $service->programmed(Auth::guard(),''));
        $disk->assertExists($path);
        self::assertSame(1,DB::table('sgi_planning_audit')->where('action','schedule.cancelled')->where('subject',(string)$firstSchedule)->count());
        $this->travelBack();
    }

    public function test_sgi_cleans_partial_upload_when_storage_fails(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $disk=\Illuminate\Support\Facades\Storage::fake('local');
        $disk->put('sgi/constancias/historic.pdf','%PDF-1.4 historic');
        $adapter=\Mockery::mock($disk)->makePartial();
        $adapter->shouldReceive('putFileAs')->once()->andReturnUsing(function ($directory,$file,$name) use ($disk) {
            $disk->put($directory.'/'.$name,'partial');
            return false;
        });
        \Illuminate\Support\Facades\Storage::set('local',$adapter);
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        $schedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        try {
            $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona'],
                \Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\nnew"));
            self::fail('A failed upload was accepted.');
        } catch (\RuntimeException $exception) {
            self::assertSame('No fue posible guardar el PDF.',$exception->getMessage());
        } finally {
            $this->travelBack();
        }
        self::assertSame(['sgi/constancias/historic.pdf'],$disk->allFiles('sgi/constancias'));
        self::assertSame('%PDF-1.4 historic',$disk->get('sgi/constancias/historic.pdf'));
        self::assertSame(0,DB::table('sgi_executions')->where('schedule_id',$schedule)->count());
    }

    public function test_sgi_refuses_to_overwrite_existing_evidence_on_name_collision(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $disk=\Illuminate\Support\Facades\Storage::fake('local');
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        $schedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        $uuid=\Ramsey\Uuid\Uuid::fromString('11111111-1111-4111-8111-111111111111');
        $path='sgi/constancias/'.$uuid.'.pdf';
        $disk->put($path,'%PDF-1.4 historical');
        \Illuminate\Support\Str::createUuidsUsing(fn ()=>$uuid);
        try {
            $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona'],
                \Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\nnew"));
            self::fail('A pre-existing evidence path was overwritten.');
        } catch (\RuntimeException $exception) {
            self::assertSame('La ruta de evidencia ya existe.', $exception->getMessage());
        } finally {
            \Illuminate\Support\Str::createUuidsNormally();
            $this->travelBack();
        }
        self::assertSame('%PDF-1.4 historical',$disk->get($path));
        self::assertSame(0,DB::table('sgi_executions')->where('schedule_id',$schedule)->count());
    }

    public function test_individual_reversal_preserves_evidence_and_blocks_active_dependents(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        \Illuminate\Support\Facades\Storage::fake('local');
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-12-01',
            'rule'=>['mode'=>'interval','unit'=>'months','every'=>1,'start_is_first'=>true]]));
        $schedule=$service->program(Auth::guard(),$service->upcoming(Auth::guard(),'2026-12-14')[0]->occurrence_key,1,'2026-12-14');
        $pdf=\Illuminate\Http\UploadedFile::fake()->createWithContent('prueba.pdf',"%PDF-1.4\nsynthetic");
        $first=$service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-14','performed_by'=>'Persona'],$pdf);
        $path=DB::table('sgi_executions')->where('id',$first)->value('evidence_path');
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($path);
        $expectedName=\App\Support\EvidenceName::sgi('Inspección', $this->element()['name'], $this->element()['code'] ?? null, '2026-12-14', $path);
        $this->get(route('sgi.evidence',$first))->assertOk()->assertDownload($expectedName);
        $next=$service->upcoming(Auth::guard(),'2026-12-14')[0];
        $nextSchedule=$service->program(Auth::guard(),$next->occurrence_key,1,'2027-01-14');
        $this->travelTo(\Carbon\Carbon::parse('2027-01-14 10:00:00','America/Bogota'));
        $second=$service->executeSchedule(Auth::guard(),['schedule_id'=>$nextSchedule,'fecha_ejecucion'=>'2027-01-14','performed_by'=>'Persona']);
        try { $service->reverseExecution(Auth::guard(),$first,'Corrección'); self::fail('Active dependent accepted.'); }
        catch (\DomainException $e) { self::assertNull(DB::table('sgi_executions')->where('id',$first)->value('reversed_at')); }
        $service->reverseExecution(Auth::guard(),$second,'Corrección dependiente');
        $service->reverseExecution(Auth::guard(),$first,'Corrección');
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($path);
        self::assertSame($path,DB::table('sgi_executions')->where('id',$first)->value('evidence_path'));
        self::assertSame(2,DB::table('sgi_execution_reversals')->count());
        $plan=(int) DB::table('sgi_plans')->value('id');
        $cycle=app(\App\Services\Sgi\CycleReconciliation::class)->inspect(Auth::guard(),$plan,'2027-12-31','2027-01-14')['cycle'];
        self::assertTrue($cycle['requires_review']);
        self::assertSame([],$cycle['proposed']);
        $this->get(route('sgi.upcoming'))->assertOk()->assertViewHas('reviewPlans',fn ($rows)=>collect($rows)->contains('plan_id',$plan));
        $pending=collect($service->programmed(Auth::guard(),''))->firstWhere('id',$nextSchedule);
        self::assertNotNull($pending->origin_reversed_at);
        $this->get(route('sgi.programmed'))->assertOk()->assertSee('Requiere revisión: se revirtió la ejecución de origen.');
        try {
            $service->executeSchedule(Auth::guard(),['schedule_id'=>$nextSchedule,'fecha_ejecucion'=>'2027-01-14','performed_by'=>'Persona']);
            self::fail('No debe ejecutarse una programación con origen revertido.');
        } catch (\DomainException $e) {
            self::assertSame(2,DB::table('sgi_executions')->count());
        }
        $this->travelBack();
    }

    public function test_new_plan_does_not_require_or_invent_internal_responsible(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $input=$this->plan($element); unset($input['responsible']);
        $id=$this->service()->savePlan(Auth::guard(),$input);
        self::assertSame('',DB::table('sgi_plans')->where('id',$id)->value('responsible'));
        $this->get(route('sgi.index'))->assertOk()->assertDontSee('name="responsible"',false);
    }

    public function test_monthly_inspections_show_single_due_dates_and_execute_independently(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1]));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),[
            'quantity'=>1,'anchor'=>'2026-11-30',
        ]));
        $rows=collect($service->upcoming(Auth::guard(),'2026-12-14'));
        $first=$rows->firstWhere('scheduled_end','2026-12-15');
        $second=$rows->firstWhere('scheduled_end','2026-12-31');
        self::assertNotNull($first); self::assertNotNull($second);
        self::assertNotSame($first->occurrence_key,$second->occurrence_key);
        $before=DB::table('sgi_planning_audit')->count();
        $this->get(route('sgi.upcoming'))->assertOk()
            ->assertSee('<time datetime="2026-12-15">15/12/2026</time>',false)
            ->assertSee('<time datetime="2026-12-31">31/12/2026</time>',false)
            ->assertSee('data-maintenance-suggested-date="2026-12-15"',false)
            ->assertDontSee('Fecha o periodo previsto');
        self::assertSame($before,DB::table('sgi_planning_audit')->count());
        $schedule=$service->program(Auth::guard(),$first->occurrence_key,1,'2026-12-15');
        $this->get(route('sgi.programmed'))->assertOk()
            ->assertSee('<time datetime="2026-12-15">15/12/2026</time>',false);
        $stored=DB::table('sgi_schedules')->where('id',$schedule)->first();
        self::assertSame('2026-12-01',$stored->expected_start);
        self::assertSame('2026-12-15',$stored->expected_end);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 10:00:00','America/Bogota'));
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>'2026-12-15','performed_by'=>'Persona sintética']);
        $pending=collect($service->upcoming(Auth::guard(),'2026-12-15'));
        self::assertNull($pending->firstWhere('occurrence_key',$first->occurrence_key));
        self::assertSame(1,$pending->firstWhere('occurrence_key',$second->occurrence_key)->totals['pending']);
        self::assertSame(1,DB::table('sgi_executions')->count());
        self::assertSame(1,DB::table('sgi_quantity_events')->where('type','execute')->count());
        $this->travelBack();
    }

    public function test_upcoming_filters_one_month_preserving_individual_dates_and_search(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1,'code'=>'EQ-1']));
        $service->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-01-01',
            'rule'=>['mode'=>'dates','dates'=>['2026-11-30','2026-12-21','2026-12-15','2027-01-15']]]));
        $before=DB::table('sgi_planning_audit')->count();
        $this->get(route('sgi.upcoming'))->assertOk()->assertSee('Mes previsto')->assertSee('Noviembre 2026',false)
            ->assertSee('15/12/2026')->assertSee('21/12/2026')->assertDontSee('30/11/2026')->assertDontSee('SGI-');
        $response=$this->get(route('sgi.upcoming',['mes'=>'2027-01','q'=>'EQ-1']))->assertOk()
            ->assertSee('15/01/2027')->assertDontSee('15/12/2026')->assertSee('name="mes" value="2027-01"',false);
        $response->assertViewHas('rows',fn ($rows)=>$rows->total()===1);
        $this->get(route('sgi.upcoming',['mes'=>'2026-11']))->assertOk()->assertSee('30/11/2026')->assertSee('Vencida')
            ->assertDontSee('Selecciona su mes para revisarlas.');
        $this->get(route('sgi.upcoming',['mes'=>'2027-02']))->assertOk()->assertSee('No hay intervenciones por programar para los filtros');
        $this->get(route('sgi.upcoming',['mes'=>'todos','q'=>'EQ-1']))->assertOk()
            ->assertSee('30/11/2026')->assertSee('15/12/2026')->assertSee('15/01/2027')
            ->assertSee('value="todos" selected',false)->assertDontSee('Diciembre 2026 (')
            ->assertDontSee('Incluye vencidas y previstas hasta');
        $this->get(route('sgi.upcoming',['mes'=>'todos','q'=>'sin coincidencias']))->assertOk()
            ->assertViewHas('rows',fn ($rows)=>$rows->total()===0);
        $this->get(route('sgi.upcoming',['mes'=>'2027-13']))->assertSessionHasErrors('mes');
        self::assertSame($before,DB::table('sgi_planning_audit')->count());
        self::assertSame(0,DB::table('sgi_schedules')->count());
        $row=collect($service->upcoming(Auth::guard(),'2026-12-14'))->firstWhere('scheduled_end','2026-12-15');
        $token=\Illuminate\Support\Facades\Crypt::encryptString(json_encode(['key'=>$row->occurrence_key,'version'=>1],JSON_THROW_ON_ERROR));
        $this->post(route('sgi.program'),['occurrence_token'=>$token,'fecha_programada'=>'2026-12-15','mes'=>'2026-12','q'=>'EQ-1'])
            ->assertRedirect(route('sgi.upcoming',['mes'=>'2026-12','q'=>'EQ-1']))->assertSessionHasNoErrors();
        $this->travelBack();
    }

    public function test_upcoming_paginates_within_selected_month(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),array_replace($this->element(),['mode'=>'individual','quantity'=>1,'code'=>'EQ-2']));
        $dates=array_map(fn ($day)=>sprintf('2026-12-%02d',$day),range(1,26));
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),['quantity'=>1,'anchor'=>'2026-01-01',
            'rule'=>['mode'=>'dates','dates'=>$dates]]));
        $this->get(route('sgi.upcoming',['mes'=>'2026-12','q'=>'EQ-2']))->assertOk()
            ->assertViewHas('rows',fn ($rows)=>$rows->total()===26 && $rows->count()===25 && str_contains($rows->nextPageUrl(),'mes=2026-12'))
            ->assertDontSee('26/12/2026');
        $this->get(route('sgi.upcoming',['mes'=>'2026-12','q'=>'EQ-2','page'=>2]))->assertOk()
            ->assertViewHas('rows',fn ($rows)=>$rows->total()===26 && $rows->count()===1)->assertSee('26/12/2026')->assertDontSee('01/12/2026');
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>12,'tipo'=>'required']))->assertOk()
            ->assertViewHas('totalQuantity',26)->assertViewHas('rows',fn ($rows)=>$rows->total()===26 && $rows->count()===20 && str_contains($rows->nextPageUrl(),'mes=12'));
        $this->get(route('sgi.dashboard.detail',['anio'=>2026,'mes'=>12,'tipo'=>'required','page'=>2]))->assertOk()
            ->assertViewHas('rows',fn ($rows)=>$rows->count()===6)->assertSee('26/12/2026');
        $this->travelBack();
    }

    public function test_calendar_due_date_clamps_to_february_without_merging_occurrences(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-02-01 10:00:00','America/Bogota'));
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $this->service()->savePlan(Auth::guard(),array_replace($this->plan($element),['anchor'=>'2027-01-31']));
        $rows=collect($this->service()->upcoming(Auth::guard(),'2027-02-01'));
        self::assertNotSame($rows->firstWhere('scheduled_end','2027-02-15')->occurrence_key,$rows->firstWhere('scheduled_end','2027-02-28')->occurrence_key);
        $this->get(route('sgi.upcoming'))->assertOk()->assertSee('<time datetime="2027-02-28">28/02/2027</time>',false);
        $this->travelBack();
    }

    public function test_plan_edit_without_retired_field_preserves_historical_responsible(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $id=$this->service()->savePlan(Auth::guard(),$this->plan($element));
        $input=$this->plan($element); unset($input['responsible']);
        $this->service()->savePlan(Auth::guard(),array_replace($input,['id'=>$id,'version'=>1]));
        self::assertSame('Responsable sintético',DB::table('sgi_plans')->where('id',$id)->value('responsible'));
    }
    public function test_upcoming_projects_dated_plans_and_reconciles_confirmed_pending_scope(): void
    {
        $service=$this->service();
        $element=$service->saveElement(Auth::guard(),$this->element());
        $service->savePlan(Auth::guard(),array_merge($this->plan($element),[
            'anchor'=>'2026-01-01','rule'=>['mode'=>'dates','dates'=>['2026-01-01','2026-01-15','2026-04-15','2026-04-16']],
        ]));
        self::assertCount(3,$service->upcoming(Auth::guard(),'2026-01-15'));
        $proposal=$service->propose(Auth::guard(),2026);
        $service->confirm(Auth::guard(),$proposal,0,'Confirm synthetic schedule');
        $rows=$service->upcoming(Auth::guard(),'2026-01-15');
        self::assertCount(3,$rows);
        self::assertTrue($rows[0]->overdue);
        self::assertFalse($rows[1]->overdue);
        self::assertSame('2026-04-15',$rows[2]->scheduled_start);
        app(\App\Infrastructure\Sgi\ActivityStore::class)->append($rows[0]->id,0,'complete-upcoming','execute',2,'Synthetic execution','usuario_sistema:1');
        self::assertCount(2,$service->upcoming(Auth::guard(),'2026-01-15'));
        self::assertSame([],$service->upcoming(Auth::guard(),'2026-01-15','unknown asset'));
    }

    public function test_scheduled_execution_allows_no_pdf_and_moves_to_history(): void
    {
        $service=$this->service();$today=now('America/Bogota')->format('Y-m-d');
        $element=$service->saveElement(Auth::guard(),$this->element());
        $service->savePlan(Auth::guard(),array_merge($this->plan($element),[
            'anchor'=>$today,'rule'=>['mode'=>'dates','dates'=>[$today]],
        ]));
        $row=$service->upcoming(Auth::guard(),$today)[0];
        $schedule=$service->program(Auth::guard(),$row->occurrence_key,(int)$row->snapshot['plan']['version'],'2026-12-21');
        $execution=$service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>$today,'performed_by'=>'Responsable sintético']);
        self::assertFalse(collect($service->programmed(Auth::guard(),''))->contains('id',$schedule));
        self::assertTrue(collect($service->executed(Auth::guard(),''))->contains('id',$execution));
        self::assertNull(DB::table('sgi_executions')->where('id',$execution)->value('evidence_path'));
        self::assertSame(1,DB::table('sgi_quantity_events')->where('type','execute')->count());
        $this->expectException(\DomainException::class);
        $service->executeSchedule(Auth::guard(),['schedule_id'=>$schedule,'fecha_ejecucion'=>$today,'performed_by'=>'Responsable sintético']);
    }

    private function setupPlan(): int
    {
        return $this->service()->savePlan(Auth::guard(),$this->plan($this->service()->saveElement(Auth::guard(),$this->element())));
    }

    public function test_complete_http_flow_adjusts_confirms_and_reads_without_get_writes(): void
    {
        $this->get('/')->assertRedirect(route('sgi.index'));
        $this->service()->saveElement(Auth::guard(),$this->element());
        $p=$this->plan((int)DB::table('sgi_elements')->value('id')); unset($p['rule']); $p['frequency']='twice_monthly';
        $this->post(route('sgi.plans.save'),$p)->assertRedirect();
        $this->get('/sgi')->assertOk()->assertSee('Cronograma')->assertSee('Botiquines de prueba')
            ->assertSee('Navegación principal')->assertSee('Mantenimiento e inspección SGI')->assertSee('data-app-sidebar-toggle',false)
            ->assertSee('Ocultar opciones')->assertSee('href="'.route('sgi.upcoming').'"',false)
            ->assertSee('Notificaciones</span>',false)->assertDontSee('Módulo TI</strong>',false);
        self::assertSame(0,DB::table('sgi_activities')->count());
        $response=$this->post(route('sgi.propose'),['year'=>2026])->assertRedirect();
        $id=DB::table('sgi_proposals')->value('id');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('23 ocurrencias');
        $proposal=$this->service()->proposal(Auth::guard(),$id); self::assertCount(23,$proposal->rows);
        self::assertArrayNotHasKey('rule',reset($proposal->rows)['plan']);
        $key=array_key_first($proposal->rows);
        $this->post(route('sgi.adjust',[$id,$key]),['version'=>0,'scheduled_start'=>'2026-01-02','scheduled_end'=>'2026-01-14','included'=>1,'reason'=>'Ajuste manual'])->assertRedirect();
        $this->post(route('sgi.confirm',$id),['version'=>1,'reason'=>'Revisión completa'])->assertRedirect(route('sgi.index',['year'=>2026]));
        self::assertSame(23,DB::table('sgi_activities')->count());
        self::assertSame('2026-01-16',DB::table('sgi_activities')->orderBy('id')->value('starts_on'));
        self::assertSame('2026-01-02',DB::table('sgi_activity_context')->orderBy('activity_id')->value('scheduled_start'));
        $audit=DB::table('sgi_planning_audit')->count();
        $this->get('/sgi?year=2026&month=2')->assertOk();
        self::assertTrue($this->service()->activities(Auth::guard(),2026,2,null)->contains('scheduled_end','2026-02-28'));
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
        self::assertSame(23,DB::table('sgi_activity_context')->count());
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
        $snapshot=$this->service()->activities(Auth::guard(),2026,null,null)->first()->snapshot;
        self::assertSame('Botiquines de prueba',$snapshot['element']['name']);
        self::assertSame('Responsable sintético',$snapshot['plan']['responsible']);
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
        self::assertSame(22,$this->service()->confirm(Auth::guard(),$id,1,'Confirm selected'));
    }

    public function test_custom_calendar_dates_edit_views_and_inactive_elements(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        $p=$this->plan($element); unset($p['rule']);
        $p+=['frequency'=>'calendar','months'=>'3,9','slots'=>'1-31'];
        $this->post(route('sgi.plans.save'),$p)->assertRedirect();
        $plan=DB::table('sgi_plans')->value('id');
        $this->get('/sgi?plan_edit='.$plan)->assertOk()->assertSee('Editar plan');
        $this->get('/sgi?element_edit='.$element)->assertOk()->assertSee('Editar equipo/activo');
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
            self::assertSame(23,DB::table('sgi_activities')->count());
            self::assertSame('draft',DB::table('sgi_proposals')->where('id',$second)->value('status'));
        } finally {
            if(is_resource($process)){proc_terminate($process);proc_close($process);}
            foreach($pipes as $pipe) if(is_resource($pipe)) fclose($pipe);
        }
    }

    public function test_workbook_fields_round_trip_are_audited_and_remain_in_confirmed_snapshots(): void
    {
        $e=$this->element()+['area_process'=>'Proceso sintético','location'=>'Sede de prueba'];
        $element=$this->service()->saveElement(Auth::guard(),$e);
        $p=$this->plan($element)+['responsible_process'=>'Compras de prueba','provider_personnel'=>'Proveedor sintético'];
        $p['intervention']='M Preventivo';
        $plan=$this->service()->savePlan(Auth::guard(),$p);
        $this->get('/sgi')->assertOk()->assertSee('Área / Proceso')->assertSee('Ubicación / Modalidad')
            ->assertSee('Proceso responsable')->assertSee('Proveedor / Personal')->assertSee('Compras de prueba')->assertSee('Sede de prueba');
        $audit=json_decode(DB::table('sgi_planning_audit')->where('action','plan.saved')->value('after_state'),true);
        self::assertSame('Proveedor sintético',$audit['provider_personnel']);
        $id=$this->service()->propose(Auth::guard(),2026);
        $this->service()->confirm(Auth::guard(),$id,0,'Confirmación sintética');
        $e['id']=$element; $e['version']=1; $e['area_process']='Otro proceso'; $e['location']=null;
        $this->service()->saveElement(Auth::guard(),$e);
        $p['id']=$plan; $p['version']=1; $p['provider_personnel']='Otro proveedor';
        $this->service()->savePlan(Auth::guard(),$p);
        $snapshot=json_decode(DB::table('sgi_activity_context')->value('snapshot'),true);
        self::assertSame('Proceso sintético',$snapshot['element']['area_process']);
        self::assertSame('Sede de prueba',$snapshot['element']['location']);
        self::assertSame('Proveedor sintético',$snapshot['plan']['provider_personnel']);
        self::assertNull(DB::table('sgi_elements')->value('location'));
    }

    public function test_intervention_choices_and_frequencies_are_validated_in_backend(): void
    {
        $element=$this->service()->saveElement(Auth::guard(),$this->element());
        foreach (['Inspección','M Preventivo','M Correctivo'] as $type) {
            $p=$this->plan($element); unset($p['rule']); $p['intervention']=$type; $p['frequency']='bimonthly';
            $this->post(route('sgi.plans.save'),$p)->assertRedirect()->assertSessionHasNoErrors();
        }
        $p['intervention']='Tipo inventado';
        $this->post(route('sgi.plans.save'),$p)->assertSessionHasErrors();
        $p['intervention']='Inspección'; $p['frequency']='unknown';
        $this->post(route('sgi.plans.save'),$p)->assertSessionHasErrors('frequency');
        self::assertSame(3,DB::table('sgi_plans')->count());
        $id=$this->service()->propose(Auth::guard(),2026);
        self::assertCount(15,$this->service()->proposal(Auth::guard(),$id)->rows);
        $this->app['session']->forget('_old_input'); // Consult the saved plan, not the preceding rejected frequency.
        $this->get('/sgi?plan_edit='.DB::table('sgi_plans')->value('id'))->assertOk()
            ->assertSee('value="bimonthly" selected',false)->assertSee('Bimestral (cada dos meses)');
    }

    public function test_legacy_description_is_preserved_without_allowing_new_unlisted_interventions(): void
    {
        $plan=$this->setupPlan();
        DB::table('sgi_plans')->where('id',$plan)->update(['intervention'=>'Descripción anterior']);
        $this->get('/sgi?plan_edit='.$plan)->assertOk()->assertSee('Descripción anterior (registro anterior)');
        $p=$this->plan((int)DB::table('sgi_plans')->value('element_id'));
        $p['id']=$plan; $p['version']=1; $p['intervention']='Descripción anterior';
        $this->service()->savePlan(Auth::guard(),$p);
        self::assertSame('Descripción anterior',DB::table('sgi_plans')->value('intervention'));
        unset($p['id']); $p['version']=0;
        $this->post(route('sgi.plans.save'),$p)->assertSessionHasErrors();
        self::assertSame(1,DB::table('sgi_plans')->count());
    }

    public function test_complete_row_http_save_is_atomic_and_edit_fields_are_in_the_same_form(): void
    {
        $space=$this->newSpace('Sala de cronograma');
        $elementId=$this->historicalGroup($space,2);
        $initialAuditCount=DB::table('sgi_planning_audit')->count();
        $p=array_replace($this->element(),['id'=>$elementId,'version'=>1,'plan_version'=>0,'plan_active'=>1,'intervention'=>'Inspección',
            'responsible'=>'Seguimiento sintético','responsible_process'=>'Proceso sintético',
            'provider_personnel'=>'Proveedor sintético','frequency'=>'monthly','anchor'=>'2026-01-01','document_policy'=>'optional']);
        $this->post(route('sgi.schedule.save'),$p)->assertRedirect()->assertSessionHasNoErrors();
        $element=DB::table('sgi_elements')->first(); $plan=DB::table('sgi_plans')->first();
        self::assertSame(2,(int)$plan->quantity);
        $response=$this->get('/sgi?element_edit='.$element->id)->assertOk();
        $dom=new \DOMDocument(); @$dom->loadHTML($response->getContent()); $xpath=new \DOMXPath($dom);
        foreach (['intervention','responsible_process','provider_personnel','frequency'] as $field) {
            self::assertSame(1,$xpath->query('//div[@data-user-create-modal]//form//*[@name="'.$field.'"]')->length);
        }
        $p['plan_id']=$plan->id; $p['version']=2; $p['plan_version']=1;
        $p['name']='No debe guardarse'; $p['intervention']='Inválido';
        $this->post(route('sgi.schedule.save'),$p)->assertSessionHasErrors();
        self::assertSame($element->name,DB::table('sgi_elements')->value('name'));
        self::assertSame(1,DB::table('sgi_plans')->count());
        self::assertSame($initialAuditCount+2,DB::table('sgi_planning_audit')->count());
        $this->actingAs(User::findOrFail(2));
        $this->post(route('sgi.schedule.save'),$p)->assertForbidden();
    }
}
