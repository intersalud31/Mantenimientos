<?php

namespace App\Security\Sgi;

use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/** Serializes identity changes with SGI permission changes on the same connection. */
final class IdentityProtection
{
    public function mutate(User $user, callable $write, bool $deleting = false): mixed
    {
        $db = $user->getConnection();
        if (!$db->getSchemaBuilder()->hasTable('sgi_security_state')) return $write();

        return $db->transaction(function () use ($db, $user, $write, $deleting) {
            $state = $db->table('sgi_security_state')->where('id', 1)->lockForUpdate()->first();
            if (!$state) throw new DomainException('SGI security state is missing.');
            $id = $user->getRawOriginal($user->getKeyName());
            $before = $db->table('usuarios_sistema')->where('id', $id)->lockForUpdate()->first();
            if (!$before) throw new DomainException('Identity no longer exists.');
            $access = new SgiAccess($db);
            $roles = $db->table('sgi_user_roles')->where('user_id', $id)->pluck('role_id')->all();
            $assigned = $roles !== [];
            $actor = Auth::user();
            // TI administration alone must not allow takeover of an SGI identity.
            if ($assigned && $actor && (!$actor instanceof User || !$access->allows($actor, 'sgi.security.manage'))) {
                throw new AuthorizationException('SGI identity administration requires SGI security permission.');
            }
            if ($assigned && (string) $user->getKey() !== (string) $id) {
                throw new DomainException('Cannot change an assigned identity identifier.');
            }
            $hadAdministrator = $access->hasAdministrator();
            $result = $write();
            if ($deleting && $result) {
                $db->table('sgi_user_roles')->where('user_id', $id)->delete();
            }
            if ($hadAdministrator && !$access->hasAdministrator()) {
                throw new DomainException('Cannot remove the last active SGI administrator.');
            }
            if ($assigned && $result !== false && $result !== null) {
                $db->table('sgi_access_audit')->insert([
                    'subject_id' => $id,
                    'actor_reference' => $actor ? 'usuario_sistema:'.$actor->getAuthIdentifier() : 'console:identity',
                    'before_state' => json_encode(['estado' => $before->estado, 'roles' => $roles], JSON_THROW_ON_ERROR),
                    'after_state' => json_encode(['action' => $deleting ? 'identity_deleted' : 'identity_updated',
                        'estado' => $deleting ? null : $user->estado,
                        'fields' => $deleting ? [] : array_keys($user->getChanges())], JSON_THROW_ON_ERROR),
                    'reason' => 'Protected identity mutation through User model',
                    'created_at' => now(),
                ]);
            }
            return $result;
        });
    }
}
