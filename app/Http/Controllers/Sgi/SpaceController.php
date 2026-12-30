<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\SpaceService;
use DomainException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SpaceController extends Controller
{
    public function __construct(private readonly SpaceService $spaces, private readonly Guard $guard) {}

    public function index(Request $request)
    {
        $v=$request->validate(['q'=>['nullable','string','max:200']]);
        return view('sgi.spaces.index',$this->spaces->catalog($this->guard,$v['q'] ?? '',(int)$request->session()->get('created_space_id',0)));
    }

    public function show(Request $request, int $id)
    {
        $v=$request->validate(['q'=>['nullable','string','max:200']]);
        return view('sgi.spaces.show',$this->spaces->detail($this->guard,$id,$v['q'] ?? '')+[
            'elementEdit'=>null,'planEdit'=>null,'editFrequency'=>'monthly','editRule'=>[],
        ]);
    }

    public function store(Request $request)
    {
        $context=$request->validate(['q'=>['nullable','string','max:200']]);
        try { $id=$this->spaces->save($this->guard,$request->all()); }
        catch (DomainException $e) { throw ValidationException::withMessages(['space'=>$e->getMessage()]); }
        return redirect()->route('sgi.spaces.index',array_filter(['q'=>$context['q'] ?? '']))
            ->with('success','Ubicación registrada correctamente')->with('created_space_id',$id);
    }

    public function element(Request $request, int $id)
    {
        $context=$request->validate(['from'=>['nullable','in:cronograma'],'q'=>['nullable','string','max:200']]);
        $data=$this->spaces->element($this->guard,$id);
        $history=app(\App\Services\Sgi\ElementObservationService::class)->history($this->guard,$id);
        return view('sgi.spaces.element',$data+['entries'=>$history['entries'],'categories'=>$history['categories'],'notesReady'=>$history['ready'],'scheduleContext'=>$context]);
    }

    public function move(Request $request, int $id)
    {
        try { $this->spaces->move($this->guard,$id,$request->all()); }
        catch (DomainException $e) { throw ValidationException::withMessages(['movement'=>$e->getMessage()]); }
        return redirect()->route('sgi.spaces.element',$id)->with('success','Traslado registrado. Revisa las actividades pendientes; sus fechas se conservaron.');
    }

    public function removeAsset(Request $request, int $id)
    {
        $context=$request->validate(['q'=>['nullable','string','max:200']]);
        try { $this->spaces->removeAsset($this->guard,$id,$request->all()); }
        catch (DomainException $e) { throw ValidationException::withMessages(['element'=>$e->getMessage()]); }
        return redirect()->route('sgi.index',array_filter(['q'=>$context['q'] ?? null]))->with('success','Equipo retirado correctamente.');
    }

    public function retirePlan(Request $request, int $id, int $plan, \App\Services\Sgi\PlanningService $planning)
    {
        $context=$request->validate(['from'=>['nullable','in:cronograma'],'q'=>['nullable','string','max:200']]);
        try { $planning->retirePlan($this->guard,$id,$plan,$request->all()); }
        catch (DomainException $e) { throw ValidationException::withMessages(['plan'=>$e->getMessage()]); }
        return redirect()->route('sgi.spaces.element',array_filter(['id'=>$id]+$context))->with('success','Plan retirado y programaciones pendientes canceladas.');
    }

    public function updateQuantity(Request $request, int $id)
    {
        try { $this->spaces->updateQuantity($this->guard,$id,$request->all()); }
        catch (DomainException $e) { throw ValidationException::withMessages(['quantity'=>$e->getMessage()]); }
        return redirect()->route('sgi.spaces.element',$id)->with('success','Inventario actualizado. Las unidades agregadas se incorporaron a los planes activos; las actividades anteriores se conservaron.');
    }
}
