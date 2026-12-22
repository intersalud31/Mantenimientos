<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\ElementObservationService;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;

final class ElementObservationController extends Controller
{
    public function __construct(private readonly ElementObservationService $notes, private readonly Guard $guard) {}

    public function index(Request $request, int $id)
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'execution' => ['nullable', 'integer', 'min:1']]);
        return view('sgi.element-observations', $this->notes->history($this->guard, $id, isset($data['execution']) ? (int) $data['execution'] : null));
    }

    public function store(Request $request, int $id)
    {
        $this->notes->add($this->guard, $id, $request->all());
        return redirect()->route($request->input('from_detail')==='1' ? 'sgi.spaces.element' : 'sgi.elements.observations', $id)->with('success', 'Observación guardada en el historial del activo.');
    }
}
