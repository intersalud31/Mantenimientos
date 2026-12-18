<?php

namespace App\Http\Controllers;

use App\Services\AccountAdministration;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AccountAdministrationController extends Controller
{
    public function index(Request $request, AccountAdministration $accounts, Guard $guard): View
    {
        abort_unless($accounts->canManage($guard),403);
        $rows=\Illuminate\Support\Facades\DB::table('usuarios_sistema')->orderBy('nombre')->get(['id','nombre','correo','rol','estado','ultimo_acceso']);
        $sgiPermissions=\Illuminate\Support\Facades\DB::table('sgi_user_roles as ur')
            ->join('sgi_role_permissions as p','p.role_id','=','ur.role_id')
            ->whereIn('p.permission',['sgi.access','sgi.security.manage'])
            ->select('ur.user_id','p.permission')->get()->groupBy('user_id')
            ->map(fn($items)=>$items->pluck('permission')->unique()->all());
        $canCreateSgi=$accounts->canCreateSgi($guard);
        $canCreateTi=$accounts->canCreateTi($guard);
        $isSuperadmin=$accounts->isSuperadmin($guard);
        $editId=(int)($request->validate(['edit'=>['nullable','integer','min:1']])['edit'] ?? 0);
        $editAccount=null;
        foreach ($rows as $row) {
            $row->can_edit=$accounts->canEdit($guard,$row);
            if ((int)$row->id===$editId) {
                abort_unless($row->can_edit,403);
                $editAccount=$row;
            }
            $permissions=$sgiPermissions->get($row->id,[]);
            $ti=in_array(strtolower(trim((string)$row->rol)),['admin','administrador','superadmin'],true);
            $sgi=in_array('sgi.access',$permissions,true);
            $sgiAdmin=in_array('sgi.security.manage',$permissions,true);
            $row->role_label = strtolower(trim((string)$row->rol))==='superadmin' ? 'Superadministrador'
                : ($ti && $sgi ? ($sgiAdmin ? 'Superadministrador' : 'Administrador TI y acceso SGI')
                : ($ti ? 'Administrador TI' : ($sgiAdmin ? 'Administrador SGI' : ($sgi ? 'Acceso SGI' : 'Sin rol asignado'))));
            $row->last_login_label=$row->ultimo_acceso
                ? \Illuminate\Support\Carbon::parse($row->ultimo_acceso)->format('d/m/Y H:i') : 'Sin ingresos';
        }
        abort_if($editId && !$editAccount,404);
        return view('panel.account-access',[
            'editAccount'=>$editAccount,
            'accounts'=>$rows,'canGrantSgiAdministrator'=>$accounts->canGrantSgiAdministrator($guard),
            'canCreateTi'=>$canCreateTi,
            'canCreateSgi'=>$canCreateSgi,'isSuperadmin'=>$isSuperadmin,
            'activeRoute'=>'panel.configuracion.cuentas','module'=>'config','pageTitle'=>'Usuarios',
        ]);
    }

    public function store(Request $request, AccountAdministration $accounts, Guard $guard)
    {
        $input=$request->validate([
            'nombre'=>['required','string','max:120'],
            'correo'=>['required','email','max:120'],
            'password'=>['required','string','max:128','confirmed'],
            'password_confirmation'=>['required','string'],
            'functional_role'=>['required','in:superadmin,admin_ti,admin_sgi'],
        ]);
        $accounts->create($guard,$input);
        return redirect()->route('panel.configuracion.cuentas')->with('panel_message','Usuario creado correctamente');
    }

    public function update(Request $request, int $id, AccountAdministration $accounts, Guard $guard)
    {
        try { $accounts->update($guard,$id,$request->all()); }
        catch (\DomainException $e) { throw \Illuminate\Validation\ValidationException::withMessages(['account'=>$e->getMessage()]); }
        return redirect()->route('panel.configuracion.cuentas')->with('panel_message','Usuario actualizado correctamente');
    }
}
