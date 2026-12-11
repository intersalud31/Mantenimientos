<?php

namespace App\Security\Sgi;

use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;

final class RoleAdministration
{
    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function change(Guard $guard, string $action, array $data, string $reason): int
    {
        if (trim($reason)==='' || strlen($reason)>4000) throw new DomainException('A reason of at most 4000 bytes is required.');
        return $this->access->authorized($guard, 'sgi.security.manage', function ($actor) use ($guard,$action,$data,$reason) {
            $before = null;
            if ($action === 'role') {
                $name = trim($data['name'] ?? '');
                $keys = array_values(array_unique($data['permissions'] ?? []));
                if ($name==='' || strlen($name)>100 || array_diff($keys,SgiAccess::PERMISSIONS)) throw new DomainException('Invalid role or permission.');
                // Administrators cannot grant powers they do not currently possess.
                if (array_diff($keys,$this->access->permissions($guard->user()))) throw new AuthorizationException('Cannot delegate unavailable permissions.');
                $id = (int) ($data['id'] ?? 0);
                if ($this->db->table('sgi_roles')->where('name',$name)->where('id','<>',$id)->exists()) {
                    throw new DomainException('Role name already exists.');
                }
                if ($id) {
                    $before = $this->db->table('sgi_roles')->where('id',$id)->first();
                    if (!$before) throw new DomainException('Role not found.');
                    $before = ['role'=>$before,'permissions'=>$this->db->table('sgi_role_permissions')->where('role_id',$id)->pluck('permission')->all()];
                    $this->db->table('sgi_roles')->where('id',$id)->update(['name'=>$name]);
                    $this->db->table('sgi_role_permissions')->where('role_id',$id)->delete();
                } else $id=$this->db->table('sgi_roles')->insertGetId(['name'=>$name]);
                foreach ($keys as $key) $this->db->table('sgi_role_permissions')->insert(['role_id'=>$id,'permission'=>$key]);
                $after=['action'=>'role','id'=>$id,'name'=>$name,'permissions'=>$keys];
            } elseif ($action === 'assign') {
                $id=(int)($data['user_id'] ?? 0);
                if (!$this->db->table('usuarios_sistema')->where('id',$id)->where('estado',1)->exists()) throw new DomainException('Active identity required.');
                $roles=array_values(array_unique($data['roles'] ?? []));
                if (count($roles)>100) throw new DomainException('Too many roles.');
                foreach ($roles as $role) {
                    if (!$this->db->table('sgi_roles')->where('id',$role)->exists()) throw new DomainException('Unknown role.');
                    $keys=$this->db->table('sgi_role_permissions')->where('role_id',$role)->pluck('permission')->all();
                    if (array_diff($keys,$this->access->permissions($guard->user()))) throw new AuthorizationException('Cannot delegate unavailable permissions.');
                }
                $before=$this->db->table('sgi_user_roles')->where('user_id',$id)->pluck('role_id')->all();
                $this->db->table('sgi_user_roles')->where('user_id',$id)->delete();
                foreach ($roles as $role) $this->db->table('sgi_user_roles')->insert(['user_id'=>$id,'role_id'=>$role]);
                $after=['action'=>'assign','roles'=>$roles];
            } elseif ($action === 'delete') {
                $id=(int)($data['id'] ?? 0);
                $role=$this->db->table('sgi_roles')->where('id',$id)->first();
                if (!$role) throw new DomainException('Role not found.');
                $before=['role'=>$role,
                    'permissions'=>$this->db->table('sgi_role_permissions')->where('role_id',$id)->pluck('permission')->all(),
                    'users'=>$this->db->table('sgi_user_roles')->where('role_id',$id)->pluck('user_id')->all()];
                $this->db->table('sgi_user_roles')->where('role_id',$id)->delete();
                $this->db->table('sgi_role_permissions')->where('role_id',$id)->delete();
                $this->db->table('sgi_roles')->where('id',$id)->delete();
                $after=['action'=>'delete','id'=>$id];
            } else throw new DomainException('Unknown security action.');
            if (!$this->hasAdministrator()) throw new DomainException('Cannot remove the last active SGI administrator.');
            $this->audit($id,$actor,$before,$after,$reason);
            return $id;
        });
    }

    public function bootstrap(int $userId, string $database, string $reason): void
    {
        if ($database!==$this->db->getDatabaseName() || trim($reason)==='') throw new DomainException('Explicit database and reason required.');
        $this->db->transaction(function () use ($userId,$reason) {
            $state=$this->db->table('sgi_security_state')->where('id',1)->lockForUpdate()->first();
            if (!$state) throw new DomainException('SGI schema is not initialized.');
            if ($state->bootstrapped || $this->hasAdministrator()) throw new DomainException('SGI already initialized.');
            if (!$this->db->table('usuarios_sistema')->where('id',$userId)->where('estado',1)->lockForUpdate()->first()) throw new DomainException('Active identity required.');
            $role=$this->db->table('sgi_roles')->insertGetId(['name'=>'Initial SGI administrator']);
            foreach (SgiAccess::PERMISSIONS as $key) $this->db->table('sgi_role_permissions')->insert(['role_id'=>$role,'permission'=>$key]);
            $this->db->table('sgi_user_roles')->insert(['user_id'=>$userId,'role_id'=>$role]);
            $this->db->table('sgi_security_state')->where('id',1)->update(['bootstrapped'=>true]);
            $this->audit($userId,'console:bootstrap',null,['action'=>'bootstrap','role_id'=>$role],$reason);
        },3);
    }

    private function hasAdministrator(): bool
    {
        foreach ($this->db->table('usuarios_sistema')->where('estado',1)->pluck('id') as $id) {
            $u=new User(); $u->id=$id;
            if ($this->access->allows($u,'sgi.security.manage')) return true;
        }
        return false;
    }

    private function audit(int $id, string $actor, mixed $before, array $after, string $reason): void
    {
        $this->db->table('sgi_access_audit')->insert(['subject_id'=>$id,'actor_reference'=>$actor,
            'before_state'=>$before===null ? null : json_encode($before,JSON_THROW_ON_ERROR),
            'after_state'=>json_encode($after,JSON_THROW_ON_ERROR),'reason'=>$reason,'created_at'=>now()]);
    }
}
