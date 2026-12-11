<?php
namespace App\Http\Controllers\Sgi;

use App\Http\Controllers\Controller;
use App\Security\Sgi\RoleAdministration;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use DomainException;

final class SecurityController extends Controller
{
    public function index(\App\Security\Sgi\SgiAccess $access, Guard $guard)
    {
        return $access->authorized($guard, 'sgi.security.manage', function () {
            return response()->json([
                'permissions'=>\App\Security\Sgi\SgiAccess::PERMISSIONS,
                'roles'=>\Illuminate\Support\Facades\DB::table('sgi_roles')->orderBy('id')->get(),
                'role_permissions'=>\Illuminate\Support\Facades\DB::table('sgi_role_permissions')->get(),
                'assignments'=>\Illuminate\Support\Facades\DB::table('sgi_user_roles')->get(),
            ]);
        });
    }
    public function change(Request $request, RoleAdministration $roles, Guard $guard)
    {
        $data=$request->validate([
            'action'=>['required','in:role,assign,delete'], 'reason'=>['required','string','max:1000'],
            'id'=>['required_if:action,delete','nullable','integer','min:1'], 'name'=>['required_if:action,role','string','max:100'],
            'permissions'=>['present_if:action,role','array','max:'.count(\App\Security\Sgi\SgiAccess::PERMISSIONS)],
            'permissions.*'=>['string','distinct','in:'.implode(',',\App\Security\Sgi\SgiAccess::PERMISSIONS)],
            'user_id'=>['required_if:action,assign','integer','min:1'],
            'roles'=>['present_if:action,assign','array','max:100'], 'roles.*'=>['integer','min:1','distinct'],
        ]);
        try { return response()->json(['id'=>$roles->change($guard,$data['action'],$data,$data['reason'])]); }
        catch (DomainException $e) { throw ValidationException::withMessages(['security'=>$e->getMessage()]); }
    }
}
