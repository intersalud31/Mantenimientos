<?php

namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Services\Sgi\NotificationService;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function __invoke(Request $request, NotificationService $notifications, Guard $guard)
    {
        $input=$request->validate(['category'=>['required','in:overdue,upcoming,today,review']]);
        $category=$input['category'];
        $data=$notifications->collect($guard,now('America/Bogota')->format('Y-m-d'));
        $titles=['overdue'=>'Intervenciones vencidas','upcoming'=>'Próximos 7 días','today'=>'Intervenciones de hoy','review'=>'Planes por revisar'];
        return view('sgi.notifications',['rows'=>$data['groups'][$category],'category'=>$category,'title'=>$titles[$category]]);
    }
}
