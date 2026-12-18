<?php

namespace App\Services;

use App\Models\User;
use App\Security\Sgi\SgiAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AccountAdministration
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $sgi) {}

    public function canManage(Guard $guard): bool
    {
        $actor=$guard->user();
        if (!$actor instanceof User) return false;
        $identity=$this->db->table('usuarios_sistema')->where('id',$actor->getAuthIdentifier())->first(['estado','rol']);
        if (!$identity || (int)$identity->estado!==1) return false;
        return $this->isTiAdministrator((string)$identity->rol) || $this->canManageSgi($actor,(string)$identity->rol);
    }

    public function canCreateSgi(Guard $guard): bool
    {
        $actor=$guard->user();
        if (!$actor instanceof User) return false;
        $identity=$this->db->table('usuarios_sistema')->where('id',$actor->getAuthIdentifier())->first(['estado','rol']);
        return $identity && (int)$identity->estado===1 && $this->canManageSgi($actor,(string)$identity->rol);
    }

    public function canCreateTi(Guard $guard): bool
    {
        $actor=$guard->user();
        if (!$actor instanceof User) return false;
        $identity=$this->db->table('usuarios_sistema')->where('id',$actor->getAuthIdentifier())->first(['estado','rol']);
        return $identity && (int)$identity->estado===1 && $this->isTiAdministrator((string)$identity->rol);
    }

    public function isSuperadmin(Guard $guard): bool
    {
        $actor=$guard->user();
        if (!$actor instanceof User) return false;
        return strtolower(trim((string)$this->db->table('usuarios_sistema')->where('id',$actor->getAuthIdentifier())->where('estado',1)->value('rol')))==='superadmin';
    }

    public function canGrantSgiAdministrator(Guard $guard): bool
    {
        return $this->administratorSgiRoles($guard) !== [];
    }

    private function administratorSgiRoles(Guard $guard): array
    {
        $eligible=[];
        foreach ($this->rolesFor($guard) as $candidate) {
            $keys=$this->db->table('sgi_role_permissions')->where('role_id',$candidate->id)->pluck('permission')->all();
            if (in_array('sgi.security.manage',$keys,true) && in_array('sgi.read',$keys,true)) {
                $eligible[]=['id'=>(int)$candidate->id,'size'=>count($keys)];
            }
        }
        usort($eligible,fn($a,$b)=>[$a['size'],$a['id']]<=>[$b['size'],$b['id']]);
        return $eligible;
    }

    private function canManageSgi(User $actor, string $role): bool
    {
        return strtolower(trim($role))==='superadmin' || $this->sgi->allows($actor,'sgi.security.manage');
    }

    private function isTiAdministrator(string $role): bool
    {
        return in_array(strtolower(trim($role)),['admin','administrador','superadmin'],true);
    }

    public function create(Guard $guard, array $input): int
    {
        if (!$this->canManage($guard)) throw new AuthorizationException();
        if (isset($input['functional_role'])) {
            [$input['module'],$input['ti_role']] = match ($input['functional_role']) {
                'superadmin' => ['ti','superadmin'],
                'admin_ti' => ['ti','admin'],
                'admin_sgi' => ['sgi',null],
                default => ['invalid',null],
            };
            unset($input['roles']);
        }
        $input['nombre']=trim((string)($input['nombre'] ?? ''));
        $input['correo']=mb_strtolower(trim((string)($input['correo'] ?? '')),'UTF-8');
        if (($input['module'] ?? null)==='sgi') unset($input['ti_role']);
        $v=Validator::make($input,[
            'nombre'=>['required','string','max:120'], 'correo'=>['required','email','max:120'],
            'password'=>['required','string','max:128','confirmed'],
            'module'=>['required','in:ti,sgi,both'], 'ti_role'=>['nullable','in:admin,superadmin'], 'roles'=>['nullable','array','max:30'],
            'functional_role'=>['nullable','in:superadmin,admin_ti,admin_sgi'],
            'roles.*'=>['integer','distinct'],
        ])->validate();
        if ($v['nombre']==='') throw ValidationException::withMessages(['nombre'=>'Escribe el nombre de la cuenta.']);
        $passwordHash=Hash::make($v['password']);

        return $this->db->transaction(function () use ($guard,$v,$passwordHash) {
            $actor=$guard->user();
            if (!$actor instanceof User) throw new AuthorizationException();
            // Follow the SGI administration lock order so grants cannot change mid-authorization.
            $securityState=$this->db->table('sgi_security_state')->where('id',1)->lockForUpdate()->first();
            $actorRow=$this->db->table('usuarios_sistema')->where('id',$actor->id)->lockForUpdate()->first(['id','estado','rol']);
            if (!$actorRow || (int)$actorRow->estado!==1) throw new AuthorizationException();
            $isTi=$this->isTiAdministrator((string)$actorRow->rol);
            $isSuper=strtolower(trim((string)$actorRow->rol))==='superadmin';
            $isSgi=$isSuper || ($securityState && $this->sgi->allows($actor,'sgi.security.manage'));
            if ((in_array($v['module'],['ti','both'],true) && !$isTi) || (in_array($v['module'],['sgi','both'],true) && !$isSgi)) throw new AuthorizationException();
            if ($v['module']==='both' && !$isSuper) throw new AuthorizationException('Solo superadministración puede conceder acceso a ambos módulos.');
            if (($v['ti_role'] ?? 'admin')==='superadmin' && !$isSuper) throw new AuthorizationException('Solo superadministración puede crear otra cuenta superadministradora.');
            if (User::query()->whereRaw('LOWER(correo) = ?',[$v['correo']])->exists()) {
                throw ValidationException::withMessages(['correo'=>'Ya existe una cuenta con ese correo.']);
            }
            $roles=array_values(array_unique(array_map('intval',$v['roles'] ?? [])));
            if (($v['functional_role'] ?? null)==='admin_sgi') {
                $eligible=$this->administratorSgiRoles($guard);
                if (!$eligible) throw ValidationException::withMessages(['functional_role'=>'No hay un rol de administrador SGI que puedas otorgar.']);
                $roles=[$eligible[0]['id']];
            }
            if ($v['module']==='ti' && $roles!==[]) throw new AuthorizationException();
            if (in_array($v['module'],['sgi','both'],true)) {
                if (!$isSgi || !$securityState) throw new AuthorizationException();
                if ($roles===[]) throw ValidationException::withMessages(['roles'=>'Selecciona al menos un rol SGI para habilitar el módulo.']);
                $delegablePermissions=$isSuper ? SgiAccess::PERMISSIONS : $this->sgi->permissions($actor);
                $hasSgiEntry=false;
                foreach ($roles as $roleId) {
                    $permissions=$this->db->table('sgi_role_permissions')->where('role_id',$roleId)->pluck('permission')->all();
                    if (!$this->db->table('sgi_roles')->where('id',$roleId)->exists() || array_diff($permissions,$delegablePermissions)) throw new AuthorizationException('No puedes delegar esos permisos SGI.');
                    $hasSgiEntry=$hasSgiEntry || in_array('sgi.access',$permissions,true);
                }
                if (!$hasSgiEntry) throw ValidationException::withMessages(['roles'=>'Selecciona un rol que permita ingresar al módulo SGI.']);
            }
            $account=new User();$account->nombre=$v['nombre'];$account->correo=$v['correo'];
            $account->password_hash=$passwordHash;
            $account->rol=in_array($v['module'],['ti','both'],true)?($v['ti_role'] ?? 'admin'):'usuario';
            $account->estado=1;
            // Legacy installations differ on Eloquent timestamp columns.
            $account->timestamps=false;
            $schema=$this->db->getSchemaBuilder();
            if ($schema->hasColumn('usuarios_sistema','created_at')) $account->created_at=now();
            if ($schema->hasColumn('usuarios_sistema','updated_at')) $account->updated_at=now();
            $account->save();$id=(int)$account->getKey();
            if (in_array($v['module'],['sgi','both'],true)) {
                foreach ($roles as $roleId) $this->db->table('sgi_user_roles')->insert(['user_id'=>$id,'role_id'=>$roleId]);
            }
            $this->db->table('sgi_access_audit')->insert(['subject_id'=>$id,'actor_reference'=>'usuario_sistema:'.$actorRow->id,
                'before_state'=>null,'after_state'=>json_encode(['action'=>'account_created','module'=>$v['module'],
                    'ti_role'=>in_array($v['module'],['ti','both'],true)?($v['ti_role']??'admin'):null,'sgi_roles'=>$roles],JSON_THROW_ON_ERROR),
                'reason'=>'Cuenta de acceso creada desde Configuración','created_at'=>now()]);
            return $id;
        },3);
    }

    public function rolesFor(Guard $guard): array
    {
        if (!$this->canCreateSgi($guard)) return [];
        $actor=$guard->user();
        $isSuper=strtolower(trim((string)$this->db->table('usuarios_sistema')->where('id',$actor->getAuthIdentifier())->value('rol')))==='superadmin';
        $allowed=$isSuper ? SgiAccess::PERMISSIONS : $this->sgi->permissions($actor);
        return $this->db->table('sgi_roles as r')->select('r.id','r.name')->whereNotExists(function($q) use($allowed) {
            $q->selectRaw('1')->from('sgi_role_permissions as p')->whereColumn('p.role_id','r.id')
                ->whereNotIn('p.permission',$allowed ?: ['__none__']);
        })->whereExists(function($q) {
            $q->selectRaw('1')->from('sgi_role_permissions as entry')->whereColumn('entry.role_id','r.id')->where('entry.permission','sgi.access');
        })->orderBy('r.name')->get()->all();
    }

    public function canEdit(Guard $guard, object $target): bool
    {
        if (!$this->canManage($guard)) return false;
        if ($this->isSuperadmin($guard)) return true;
        if (strtolower(trim((string)$target->rol))==='superadmin') return false;
        $roles=$this->db->table('sgi_user_roles')->where('user_id',$target->id)->pluck('role_id')->all();
        $ti=$this->isTiAdministrator((string)$target->rol);
        if ($ti && !$this->canCreateTi($guard)) return false;
        if ($roles!==[]) {
            if (!$this->canCreateSgi($guard)) return false;
            $allowed=$this->sgi->permissions($guard->user());
            $permissions=$this->db->table('sgi_role_permissions')->whereIn('role_id',$roles)->pluck('permission')->unique()->all();
            if (array_diff($permissions,$allowed)) return false;
        }
        return $ti || $roles!==[];
    }

    public function update(Guard $guard, int $id, array $input): void
    {
        $input['nombre']=trim((string)($input['nombre'] ?? ''));
        $input['correo']=mb_strtolower(trim((string)($input['correo'] ?? '')),'UTF-8');
        $v=Validator::make($input,[
            'nombre'=>['required','string','max:120'],'correo'=>['required','email','max:120'],
            'functional_role'=>['required','in:preserve,superadmin,admin_ti,admin_sgi'],
            'estado'=>['required','boolean'],'password'=>['nullable','string','max:128','confirmed'],
            'password_confirmation'=>['nullable','string','required_with:password'],
        ])->validate();
        if (empty($v['password']) && !empty($v['password_confirmation'])) throw ValidationException::withMessages(['password'=>'Introduce la nueva contraseña o deja ambos campos vacíos.']);
        $hash=isset($v['password']) && $v['password']!=='' ? Hash::make($v['password']) : null;
        $this->db->transaction(function () use ($guard,$id,$v,$hash) {
            $this->db->table('sgi_security_state')->where('id',1)->lockForUpdate()->first();
            $target=User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if (!$this->canEdit($guard,$target)) throw new AuthorizationException();
            $before=['nombre'=>$target->nombre,'correo'=>$target->correo,'rol'=>$target->rol,'estado'=>$target->estado,
                'sgi_roles'=>$this->db->table('sgi_user_roles')->where('user_id',$id)->pluck('role_id')->all()];
            $role=$v['functional_role'];
            if ($role==='superadmin' && !$this->isSuperadmin($guard)) throw new AuthorizationException();
            if ($role==='admin_ti' && !$this->canCreateTi($guard)) throw new AuthorizationException();
            if ($role==='admin_sgi' && !$this->canGrantSgiAdministrator($guard)) throw new AuthorizationException();
            if ($this->db->table('usuarios_sistema')->where('id','<>',$id)->whereRaw('LOWER(correo) = ?',[$v['correo']])->exists()) {
                throw ValidationException::withMessages(['correo'=>'Ya existe un usuario con ese correo.']);
            }
            $nextRole=match($role) {'superadmin'=>'superadmin','admin_ti'=>'admin','admin_sgi'=>'usuario',default=>$target->rol};
            if (strtolower(trim((string)$target->rol))==='superadmin' && (!$v['estado'] || $nextRole!=='superadmin')) {
                $others=$this->db->table('usuarios_sistema')->where('id','<>',$id)->where('estado',1)->whereRaw('LOWER(TRIM(rol)) = ?', ['superadmin'])->lockForUpdate()->get();
                if ($others->isEmpty()) throw ValidationException::withMessages(['estado'=>'No puedes modificar el rol ni desactivar al último superadministrador activo.']);
            }
            $hadAdministrator=$this->sgi->hasAdministrator();
            if ($role!=='preserve') {
                $roles=$role==='admin_sgi' ? [$this->administratorSgiRoles($guard)[0]['id']] : [];
                $this->db->table('sgi_user_roles')->where('user_id',$id)->delete();
                foreach ($roles as $roleId) $this->db->table('sgi_user_roles')->insert(['user_id'=>$id,'role_id'=>$roleId]);
            }
            $target->nombre=$v['nombre'];$target->correo=$v['correo'];$target->rol=$nextRole;$target->estado=(int)$v['estado'];
            if ($hash!==null) $target->password_hash=$hash;
            $target->timestamps=false;
            if ($this->db->getSchemaBuilder()->hasColumn('usuarios_sistema','updated_at')) $target->updated_at=now();
            $target->save();
            if ($hadAdministrator && !$this->sgi->hasAdministrator()) throw ValidationException::withMessages(['estado'=>'Debe permanecer al menos un administrador SGI activo.']);
            $after=['nombre'=>$target->nombre,'correo'=>$target->correo,'rol'=>$target->rol,'estado'=>$target->estado,
                'sgi_roles'=>$this->db->table('sgi_user_roles')->where('user_id',$id)->pluck('role_id')->all(),'password_changed'=>$hash!==null];
            $this->db->table('sgi_access_audit')->insert(['subject_id'=>$id,'actor_reference'=>'usuario_sistema:'.$guard->id(),
                'before_state'=>json_encode($before,JSON_THROW_ON_ERROR),'after_state'=>json_encode($after+['action'=>'account_updated'],JSON_THROW_ON_ERROR),
                'reason'=>'Usuario actualizado desde Configuración','created_at'=>now()]);
        },3);
    }
}
