<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\PlanningService;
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
        return view('sgi.planning',$data+['year'=>$year,
            'activities'=>$this->planning->activities($this->guard,$year,isset($v['month'])?(int)$v['month']:null,isset($v['plan'])?(int)$v['plan']:null),
            'elementEdit'=>$data['elements']->firstWhere('id',$v['element_edit'] ?? 0),
            'planEdit'=>$data['plans']->firstWhere('id',$v['plan_edit'] ?? 0)]);
    }

    public function element(Request $request)
    {
        return $this->write(function () use ($request) {
            $this->planning->saveElement($this->guard,$request->all());
            return redirect()->route('sgi.index')->with('success','Elemento guardado.');
        });
    }

    public function plan(Request $request)
    {
        return $this->write(function () use ($request) {
            $input=$request->all();
            if (!is_array($input['rule'] ?? null)) {
                $v=$request->validate(['frequency'=>['required','in:monthly,quarterly,semiannual,annual,twice_monthly,interval,calendar,dates'],
                    'every'=>['nullable','integer','min:1','max:1200'],'unit'=>['nullable','in:days,weeks,months,years'],
                    'months'=>['nullable','string','max:40'],'slots'=>['nullable','string','max:200'],'dates'=>['nullable','string','max:32000']]);
                $input['rule']=match ($v['frequency']) {
                    'monthly'=>['unit'=>'months','every'=>1],'quarterly'=>['unit'=>'months','every'=>3],
                    'semiannual'=>['unit'=>'months','every'=>6],'annual'=>['unit'=>'years','every'=>1],
                    'twice_monthly'=>['mode'=>'calendar','months'=>range(1,12),'slots'=>[[1,15],[16,31]]],
                    'interval'=>['unit'=>$v['unit'] ?? null,'every'=>$v['every'] ?? null],
                    'dates'=>['mode'=>'dates','dates'=>preg_split('/[\s,]+/',trim($v['dates'] ?? ''),-1,PREG_SPLIT_NO_EMPTY)],
                    'calendar'=>['mode'=>'calendar','months'=>explode(',',str_replace(' ','',$v['months'] ?? '')),
                        'slots'=>array_map(fn ($s)=>explode('-',trim($s)),explode(',',$v['slots'] ?? ''))],
                };
            }
            $this->planning->savePlan($this->guard,$input);
            return redirect()->route('sgi.index')->with('success','Plan guardado. No se generaron actividades automáticamente.');
        });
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
