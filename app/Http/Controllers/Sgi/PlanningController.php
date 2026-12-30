<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\PlanningService;
use App\Services\Sgi\PlanningOptions;
use App\Services\Sgi\ActivityGenerator;
use DomainException;
use InvalidArgumentException;
use OverflowException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PlanningController extends Controller
{
    public function __construct(private readonly PlanningService $planning, private readonly Guard $guard) {}

    public function index(Request $request)
    {
        $v=$request->validate(['year'=>['nullable','integer','between:1900,2199'],'month'=>['nullable','integer','between:1,12'],
            'plan'=>['nullable','integer','min:1'],'element_edit'=>['nullable','integer','min:1'],'plan_edit'=>['nullable','integer','min:1']]);
        $year=(int)($v['year'] ?? date('Y')); $data=$this->planning->catalog($this->guard);
        $query=$request->validate(['q'=>['nullable','string','max:200']])['q'] ?? '';
        if (trim($query)!=='') {
            $needle=mb_strtolower(trim($query),'UTF-8');
            $data['scheduleRows']=array_values(array_filter($data['scheduleRows'],static function ($row) use ($needle) {
                $element=$row['element'];
                return str_contains(mb_strtolower(implode(' ',[$element->name,$element->code,$element->area_process,$element->location]),'UTF-8'),$needle);
            }));
        }
        $grouped=[];
        foreach ($data['scheduleRows'] as $row) {
            $element=$row['element']; $plan=$row['plan'];
            // Historical quantity records and location activities retain their own identity.
            $key=$element->mode==='individual' ? json_encode([
                $element->name, $element->space_id, $element->area_process, $element->location, $element->active,
                $plan?->intervention, $plan?->responsible_process, $plan?->provider_personnel,
                $row['frequency'], $plan?->active,
            ], JSON_THROW_ON_ERROR) : 'element:'.$element->id.':'.($plan?->id ?? 'none');
            // A second matching plan of the same asset is still a separate row.
            while (isset($grouped[$key]) && in_array($element->id, array_column(array_column($grouped[$key]['members'], 'element'), 'id'), true)) {
                $key.=':additional';
            }
            if (!isset($grouped[$key])) {
                $grouped[$key]=['row'=>$row,'members'=>[],'quantity'=>0];
            }
            $grouped[$key]['members'][]=$row;
            $grouped[$key]['quantity']+=(int)$element->quantity;
        }
        $data['displayRows']=array_values($grouped);
        $unitPlans=[];
        foreach ($data['displayRows'] as $display) {
            if (count($display['members'])<2) continue;
            foreach ($display['members'] as $member) if ($member['plan']) $unitPlans[$member['plan']->id]=$member['plan'];
        }
        $data['unitDates']=$this->planning->scheduleUnitDates($this->guard,$unitPlans);
        $planEdit=$data['plans']->firstWhere('id',$v['plan_edit'] ?? 0);
        $elementEdit=$data['elements']->firstWhere('id',$planEdit?->element_id ?? $v['element_edit'] ?? 0);
        if (!$planEdit && $elementEdit) {
            $matching=$data['plans']->where('element_id',$elementEdit->id)->where('active',1);
            if ($matching->count()===1) $planEdit=$matching->first();
        }
        $editRule=$planEdit ? json_decode($planEdit->rule,true,512,JSON_THROW_ON_ERROR) : [];
        return view('sgi.planning',$data+['year'=>$year,
            'activities'=>$this->planning->activities($this->guard,$year,isset($v['month'])?(int)$v['month']:null,isset($v['plan'])?(int)$v['plan']:null),
            'elementEdit'=>$elementEdit,
            'planEdit'=>$planEdit,'editRule'=>$editRule,
            'planDateLocked'=>$planEdit ? $this->planning->planHasCommitments($this->guard,(int)$planEdit->id) : false,
            'editFrequency'=>$planEdit ? PlanningOptions::frequency($editRule) : 'monthly']);
    }

    public function element(Request $request)
    {
        return $this->write(function () use ($request) {
            $this->planning->saveElement($this->guard,$this->existingInventoryInput($request->all()));
            return redirect()->route('sgi.index')->with('success','Elemento guardado.');
        });
    }

    public function upcoming(Request $request)
    {
        $v=$request->validate(['q'=>['nullable','string','max:200'],'page'=>['nullable','integer','min:1'],
            'mes'=>['nullable','regex:/^(todos|(?:19|20|21)\d{2}-(?:0[1-9]|1[0-2]))$/']]);
        $today=now('America/Bogota')->format('Y-m-d');
        $rows=$this->planning->upcoming($this->guard,$today,$v['q'] ?? '');
        $allRows=trim($v['q'] ?? '')==='' ? $rows : $this->planning->upcoming($this->guard,$today);
        $until=\Carbon\CarbonImmutable::parse($today,'America/Bogota')->addMonthsNoOverflow(3);
        $monthCounts=[];
        foreach ($allRows as $row) {
            $key=substr($row->scheduled_end,0,7);
            $monthCounts[$key]=($monthCounts[$key] ?? 0)+1;
        }
        for ($cursor=\Carbon\CarbonImmutable::parse($today,'America/Bogota')->startOfMonth(); $cursor->format('Y-m')<=$until->format('Y-m'); $cursor=$cursor->addMonth()) {
            $monthCounts[$cursor->format('Y-m')] ??=0;
        }
        $selectedMonth=$v['mes'] ?? substr($today,0,7);
        if ($selectedMonth!=='todos') {
            $monthCounts[$selectedMonth] ??=0;
        }
        ksort($monthCounts);
        $months=[];
        foreach ($monthCounts as $key=>$count) {
            $months[]=['value'=>$key,'label'=>\Carbon\CarbonImmutable::createFromFormat('!Y-m',$key,'America/Bogota')->locale('es')->translatedFormat('F Y'),'count'=>$count];
        }
        $overdueCount=count(array_filter($allRows,fn ($row) => $row->overdue));
        if ($selectedMonth!=='todos') {
            $rows=array_values(array_filter($rows,fn ($row)=>substr($row->scheduled_end,0,7)===$selectedMonth));
        }
        usort($rows,static fn ($a,$b)=>[$a->scheduled_end,$a->scheduled_start,$a->occurrence_key]<=>[$b->scheduled_end,$b->scheduled_start,$b->occurrence_key]);
        $page=new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows,((int)($v['page'] ?? 1)-1)*25,25),count($rows),25,
            (int)($v['page'] ?? 1),['path'=>route('sgi.upcoming'),'query'=>array_merge($request->query(),['mes'=>$selectedMonth])]);
        return view('sgi.upcoming',['rows'=>$page,'months'=>$months,'selectedMonth'=>$selectedMonth,'overdueCount'=>$overdueCount,'reviewPlans'=>$this->planning->cyclesRequiringReview($this->guard,$today),'today'=>$today,'until'=>$until->format('Y-m-d'),
            'festivosCalendario'=>app(\App\Services\Legacy\PeriodicidadMantenimientoService::class)->festivosEntre((int)substr($today,0,4)-10,(int)substr($today,0,4)+10)]);
    }

    public function program(Request $request)
    {
        $v=$request->validate(['occurrence_token'=>['required','string','max:4000'],'fecha_programada'=>['required','date_format:Y-m-d'],
            'mes'=>['nullable','regex:/^(todos|(?:19|20|21)\d{2}-(?:0[1-9]|1[0-2]))$/'],'q'=>['nullable','string','max:200']]);
        try { $token=\Illuminate\Support\Facades\Crypt::decryptString($v['occurrence_token']);$data=json_decode($token,true,512,JSON_THROW_ON_ERROR); }
        catch (\Throwable $e) { throw ValidationException::withMessages(['occurrence_token'=>'La actividad no es válida. Actualice el listado.']); }
        return $this->write(function () use ($data,$v) {
            $this->planning->program($this->guard,$data['key'],(int)$data['version'],$v['fecha_programada']);
            return redirect()->route('sgi.upcoming',array_filter(['mes'=>$v['mes'] ?? null,'q'=>$v['q'] ?? null],fn ($value)=>$value!==null && $value!==''))->with('success','Actividad programada.');
        });
    }

    public function programmed(Request $request)
    {
        $v=$request->validate(['q'=>['nullable','string','max:200'],'page'=>['nullable','integer','min:1']]);
        $rows=$this->planning->programmed($this->guard,$v['q'] ?? '');
        $page=new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows,((int)($v['page'] ?? 1)-1)*25,25),count($rows),25,
            (int)($v['page'] ?? 1),['path'=>route('sgi.programmed'),'query'=>$request->query()]);
        return view('sgi.programmed',['rows'=>$page]);
    }

    public function plan(Request $request)
    {
        return $this->write(function () use ($request) {
            $input=$this->planInput($request);
            $this->planning->savePlan($this->guard,$input);
            return redirect()->route('sgi.index')->with('success','Plan guardado. No se generaron actividades automáticamente.');
        });
    }

    public function assignPlans(Request $request, \App\Services\Sgi\SpaceService $spaces)
    {
        $context=$request->validate(['q'=>['nullable','string','max:200']]);
        return $this->write(function () use ($request,$spaces,$context) {
            $ids=$spaces->assignPlans($this->guard,$request->all());
            return redirect()->route('sgi.index',array_filter($context,fn($value)=>$value!==null && $value!==''))
                ->with('success',count($ids).' planes individuales asignados.');
        });
    }

    public function schedule(Request $request)
    {
        return $this->write(function () use ($request) {
            if ($request->input('scope')==='schedule-create') {
                $input=$this->planInput($request);
                if ($request->input('entry_kind')==='intervention') {
                    $input['rule']['start_is_first']=true;
                } else {
                    $request->validate(['initial_reference_type'=>['required','in:purchase,maintenance'],
                        'anchor'=>['required','date_format:Y-m-d','before_or_equal:'.now('America/Bogota')->format('Y-m-d')]]);
                    unset($input['rule']['start_is_first']);
                }
                $input['with_plan']=1;
                $input['source_space']=$request->input('space_id',0) ?: 0;
                if ($request->input('entry_kind')==='intervention') { $input['intervention']='Mantenimiento de la ubicación'; $input['unit_count']=1; }
                elseif (!in_array($input['intervention'] ?? null,['Inspección','M Preventivo'],true)) {
                    throw ValidationException::withMessages(['intervention'=>'Selecciona una inspección o mantenimiento preventivo.']);
                }
                $ids=app(\App\Services\Sgi\SpaceService::class)->addUnits($this->guard,$input);
                return redirect()->route('sgi.index')->with('success',count($ids).' equipo(s)/activo(s) registrado(s) correctamente.');
            }
            if ($request->input('scope')==='element') {
                $elementInput=$this->existingInventoryInput($request->all());
                if ($elementInput['mode']==='space') throw ValidationException::withMessages(['planning'=>'Completa el plan de la actividad.']);
                $this->planning->saveElement($this->guard,$elementInput);
                return redirect()->route('sgi.index')->with('success','Activo guardado; sus planes se conservan.');
            }
            $this->planning->saveScheduleRow($this->guard,$this->existingInventoryInput($this->planInput($request)));
            return redirect()->route('sgi.index')->with('success','Fila guardada: activo y plan de intervención.');
        });
    }

    public function execute(Request $request)
    {
        return $this->write(function () use ($request) {
            $this->planning->executeSchedule($this->guard,$request->all(),$request->file('constancia_pdf'));
            return redirect()->route('sgi.programmed')->with('success','Actividad marcada como hecha.');
        });
    }

    public function executed(Request $request)
    {
        $v=$request->validate(['q'=>['nullable','string','max:200'],'page'=>['nullable','integer','min:1']]);
        $rows=$this->planning->executed($this->guard,$v['q'] ?? '');
        $page=new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows,((int)($v['page'] ?? 1)-1)*25,25),count($rows),25,
            (int)($v['page'] ?? 1),['path'=>route('sgi.executed'),'query'=>$request->query()]);
        return view('sgi.executed',['rows'=>$page]);
    }

    public function reverse(Request $request, int $id)
    {
        $v=$request->validate(['reason'=>['required','string','max:1000']]);
        return $this->write(function () use ($id,$v) {
            $this->planning->reverseExecution($this->guard,$id,$v['reason']);
            return redirect()->route('sgi.executed')->with('success','Ejecución revertida; su historial se conserva.');
        });
    }

    public function evidence(int $id)
    {
        $evidence=$this->planning->executionEvidence($this->guard,$id);
        $path=$evidence['path'];
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($path),404);
        return \Illuminate\Support\Facades\Storage::disk('local')->download($path,$evidence['name'],['Content-Type'=>'application/pdf','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }

    private function planInput(Request $request): array
    {
            $input=$request->all();
            if ($request->input('frequency')==='preserve') {
                $catalog=$this->planning->catalog($this->guard);
                $existing=$catalog['plans']->firstWhere('id',(int)($input['plan_id'] ?? $input['id'] ?? 0));
                if (!$existing) throw ValidationException::withMessages(['frequency'=>'No se encontró el plan existente.']);
                $input['rule']=json_decode($existing->rule,true,512,JSON_THROW_ON_ERROR);
            }
            if (!is_array($input['rule'] ?? null)) {
                $v=$request->validate(['frequency'=>['required',\Illuminate\Validation\Rule::in(array_keys(PlanningOptions::FREQUENCIES))],
                    'every'=>['nullable','integer','min:1','max:1200'],'unit'=>['nullable','in:days,weeks,months,years'],
                    'months'=>['nullable','string','max:40'],'slots'=>['nullable','string','max:200'],'dates'=>['nullable','string','max:32000']]);
                $input['rule']=PlanningOptions::PRESETS[$v['frequency']] ?? match ($v['frequency']) {
                    'interval'=>['unit'=>$v['unit'] ?? null,'every'=>$v['every'] ?? null],
                    'dates'=>['mode'=>'dates','dates'=>preg_split('/[\s,]+/',trim($v['dates'] ?? ''),-1,PREG_SPLIT_NO_EMPTY)],
                    'calendar'=>['mode'=>'calendar','months'=>explode(',',str_replace(' ','',$v['months'] ?? '')),
                        'slots'=>array_map(fn ($s)=>explode('-',trim($s)),explode(',',$v['slots'] ?? ''))],
                };
            }
            return $input;
    }

    private function existingInventoryInput(array $input): array
    {
        $id=filter_var($input['id'] ?? null,FILTER_VALIDATE_INT);
        if (!$id || $id<1) {
            throw ValidationException::withMessages(['id'=>'Registra el equipo o activo desde Espacios.']);
        }
        $element=$this->planning->catalog($this->guard)['elements']->firstWhere('id',$id);
        if (!$element) {
            throw ValidationException::withMessages(['id'=>'El equipo o activo no existe.']);
        }
        foreach (['mode','quantity'] as $field) {
            if (array_key_exists($field,$input) && (string)$input[$field] !== (string)$element->$field) {
                throw ValidationException::withMessages([$field=>'Modifica el inventario desde Espacios.']);
            }
        }
        $input['mode']=$element->mode;
        $input['quantity']=$element->quantity;
        return $input;
    }

    public function propose(Request $request)
    {
        $v=$request->validate(['year'=>['required','integer','between:1900,2199']]);
        return $this->write(fn () => redirect()->route('sgi.proposal',$this->planning->propose($this->guard,(int)$v['year'])));
    }

    public function show(Request $request, string $id)
    {
        return $this->write(function () use ($request,$id) {
            $v=$request->validate(['page'=>['nullable','integer','min:1']]); $p=$this->planning->proposal($this->guard,$id);
            $rows=new \Illuminate\Pagination\LengthAwarePaginator(array_slice($p->rows,((int)($v['page'] ?? 1)-1)*20,20,true),count($p->rows),20,
                (int)($v['page'] ?? 1),['path'=>route('sgi.proposal',$id)]);
            return view('sgi.proposal',['proposal'=>$p,'rows'=>$rows]);
        });
    }

    public function adjust(Request $request, string $id, string $key)
    {
        return $this->write(function () use ($request,$id,$key) {
            $this->planning->adjust($this->guard,$id,$key,$request->all());
            return redirect()->route('sgi.proposal',[$id,'page'=>$request->integer('page',1)])->with('success','Ajuste guardado; la ventana original se conserva.');
        });
    }

    public function confirm(Request $request, string $id)
    {
        $v=$request->validate(['version'=>['required','integer','min:0'],'reason'=>['required','string','max:1000']]);
        return $this->write(function () use ($id,$v) {
            $proposal=$this->planning->proposal($this->guard,$id);
            $count=$this->planning->confirm($this->guard,$id,(int)$v['version'],$v['reason']);
            return redirect()->route('sgi.index',['year'=>$proposal->year])->with('success',"Se confirmaron $count actividades.");
        });
    }

    private function write(callable $operation)
    {
        try { return $operation(); }
        catch (DomainException|InvalidArgumentException|OverflowException $e) {
            throw ValidationException::withMessages(['planning'=>$e->getMessage()]);
        }
    }
}
