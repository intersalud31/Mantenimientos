<?php
namespace Tests\Unit\Sgi;

use RuntimeException;
use DomainException;
use Illuminate;
use App\Models\User;
use App\Security\Sgi\SgiAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

final class SgiAccessTest extends TestCase
{
    public function test_live_permission_union_and_denial_defaults(): void
    {
        $db=$this->createMock(Connection::class);$q=$this->createStub(Builder::class);
        $identity=$this->createStub(Builder::class);
        $identity->method('where')->willReturnSelf();
        $identity->method('first')->willReturn((object)['estado'=>1,'rol'=>'administrador_sgi']);
        $db->method('table')->willReturnCallback(static fn ($table) => match ($table) {
            'usuarios_sistema' => $identity,
            'sgi_user_roles as m' => $q,
            default => throw new \LogicException('Unexpected permission query.'),
        });
        $q->method('join')->willReturnSelf();$q->method('where')->willReturnSelf();$q->method('lockForUpdate')->willReturnSelf();
        $q->method('pluck')->willReturnOnConsecutiveCalls(new Collection([]),new Collection(['sgi.access','sgi.read']),new Collection(['sgi.execute']),new Collection(['sgi.access','sgi.execute']),new Collection([]));
        $a=new SgiAccess($db);$u=new User();$u->id=12;$u->rol='superadmin';
        self::assertFalse($a->allows($u,'sgi.access'));
        self::assertTrue($a->allows($u,'sgi.read'));
        self::assertFalse($a->allows($u,'sgi.execute'));
        self::assertTrue($a->allows($u,'sgi.execute'));
        self::assertFalse($a->allows($u,'sgi.execute'));
        self::assertFalse($a->allows($u,'ti.admin'));
    }
    public function test_guest_cannot_supply_actor(): void
    {
        $guard=$this->createStub(Guard::class);$guard->method('user')->willReturn(null);
        $this->expectException(AuthorizationException::class);
        (new SgiAccess($this->createStub(Connection::class)))->actor($guard,'sgi.access');
    }
}
