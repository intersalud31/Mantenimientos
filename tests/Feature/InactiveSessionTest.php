<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

class InactiveSessionTest extends TestCase
{
    public function test_existing_session_is_revoked_after_deactivation(): void
    {
        DB::shouldReceive('connection')->never();
        Route::middleware(['web', 'legacy.auth', 'can:access-panel'])
            ->match(['get', 'post'], '/session-check', fn () => response('protected'));
        $user = new User();
        $user->setRawAttributes(['id' => 987654, 'estado' => 1, 'rol' => 'admin'], true);
        $provider = Mockery::mock(\Illuminate\Contracts\Auth\UserProvider::class);
        $provider->shouldReceive('retrieveById')->with($user->id)->andReturn($user);
        Auth::guard()->setProvider($provider);
        $this->withSession([Auth::guard()->getName() => $user->id]);
        $this->get('/session-check')->assertOk();

        $user->estado = 0;
        Auth::guard()->forgetUser();
        $this->post('/session-check')->assertRedirect(route('login.form'))
            ->assertSessionMissing('usuario_autenticado');
        $this->assertGuest();
        $this->get('/session-check')->assertRedirect(route('login.form'));
    }

    public function test_inactive_legacy_session_cannot_restore_access(): void
    {
        DB::shouldReceive('connection')->never();
        $user = new User();
        $user->setRawAttributes(['id' => 987654, 'estado' => 0, 'rol' => 'superadmin'], true);
        $provider = Mockery::mock(\Illuminate\Contracts\Auth\UserProvider::class);
        $provider->shouldReceive('retrieveById')->with($user->id)->andReturn($user);
        Auth::guard()->setProvider($provider);
        $this->withSession(['usuario_autenticado' => ['id' => $user->id]])
            ->get(route('panel'))->assertRedirect(route('login.form'))
            ->assertSessionMissing('usuario_autenticado');
        $this->assertGuest();
    }
}
