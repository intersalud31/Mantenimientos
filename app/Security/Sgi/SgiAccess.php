<?php

namespace App\Security\Sgi;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;

final class SgiAccess
{
    public const PERMISSIONS = ['sgi.access', 'sgi.read', 'sgi.execute', 'sgi.plan', 'sgi.expand', 'sgi.cancel', 'sgi.reverse', 'sgi.security.manage'];

    public function __construct(private readonly Connection $db) {}

    public function permissions(User $user): array
    {
        if (!$user->getAuthIdentifier()) return [];
        $identity = $this->db->table('usuarios_sistema')->where('id', $user->getAuthIdentifier())->first(['estado', 'rol']);
        if (!$identity || (int) $identity->estado !== 1) return [];
        if (strtolower(trim((string) $identity->rol)) === 'superadmin') return self::PERMISSIONS;
        return $this->db->table('sgi_user_roles as m')
            ->join('usuarios_sistema as u', 'u.id', '=', 'm.user_id')
            ->join('sgi_role_permissions as p', 'p.role_id', '=', 'm.role_id')
            ->where('u.id', $user->getAuthIdentifier())->where('u.estado', 1)
            ->lockForUpdate()->pluck('p.permission')->unique()->values()->all();
    }

    public function allows(User $user, string $permission): bool
    {
        if (!in_array($permission, self::PERMISSIONS, true)) return false;
        $permissions = $this->permissions($user);
        return in_array('sgi.access', $permissions, true) && in_array($permission, $permissions, true);
    }

    public function hasAdministrator(): bool
    {
        foreach ($this->db->table('usuarios_sistema')->where('estado', 1)->orderBy('id')->lockForUpdate()->pluck('id') as $id) {
            $user = new User();
            $user->id = $id;
            if ($this->allows($user, 'sgi.security.manage')) return true;
        }
        return false;
    }

    public function actor(Guard $guard, string $permission): string
    {
        $user = $guard->user();
        if (!$user instanceof User || !$this->allows($user, $permission)) throw new AuthorizationException('SGI access denied.');
        return 'usuario_sistema:'.$user->getAuthIdentifier();
    }

    /** Same connection/transaction as the future write. Never perform external effects here. */
    public function authorized(Guard $guard, string $permission, callable $operation): mixed
    {
        return $this->db->transaction(function () use ($guard, $permission, $operation) {
            if (!$this->db->table('sgi_security_state')->where('id', 1)->lockForUpdate()->first()) {
                throw new AuthorizationException('SGI security is not initialized.');
            }
            return $operation($this->actor($guard, $permission));
        }, 3);
    }
}
