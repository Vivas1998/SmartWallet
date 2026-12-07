<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovery_uses_only_the_configured_origin(): void
    {
        Notification::fake();
        config(['app.url' => 'http://wallet.test:8010']);
        $user = User::factory()->create();
        $this->post('http://foreign.invalid/contrasena/olvidada', ['email' => $user->email])->assertStatus(400);
        Notification::assertNothingSent();
        $this->withHeader('X-Forwarded-Host', 'foreign.invalid')
            ->post('http://localhost/contrasena/olvidada', ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;
            parse_str(parse_url($url, PHP_URL_QUERY), $params);

            return str_starts_with($url, 'http://wallet.test:8010/contrasena/restablecer/')
                && $params['email'] === $user->email;
        });
    }

    public function test_recycled_email_and_returning_to_the_old_address_cannot_reuse_a_link(): void
    {
        $pw = bin2hex(random_bytes(16));
        $user = User::factory()->create(['password' => $pw]);
        $old = $user->email;
        $token = Password::createToken($user);
        $this->actingAs($user)->patch('/perfil/correo', ['email' => 'next@example.test', 'email_current_password' => $pw])->assertSessionHasNoErrors();
        $other = User::factory()->create(['email' => $old]);
        $this->assertFalse(Password::broker()->tokenExists($other, $token));
        $other->update(['email' => 'another@example.test']);
        $this->patch('/perfil/correo', ['email' => $old, 'email_current_password' => $pw])->assertSessionHasNoErrors();
        $this->assertFalse(Password::broker()->tokenExists($user->fresh(), $token));
    }

    public function test_failed_forms_do_not_flash_passwords_or_tokens(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put('/perfil/contrasena', ['password_current_password' => 'private'])->assertSessionHasErrors()->assertSessionMissing('_old_input.password_current_password');
        $this->patch('/perfil/correo', ['email_current_password' => 'private'])->assertSessionHasErrors()->assertSessionMissing('_old_input.email_current_password');
        Auth::logout();
        $this->post('/contrasena/restablecer', ['token' => 'private'])->assertSessionHasErrors()->assertSessionMissing('_old_input.token');
    }

    public function test_one_session_revocation_invalidates_remembered_login(): void
    {
        $this->checkRevocation(false);
    }

    public function test_revoking_all_other_sessions_invalidates_remembered_login(): void
    {
        $this->checkRevocation(true);
    }

    public function test_remembered_access_can_be_revoked_even_after_session_rows_expire(): void
    {
        $user = User::factory()->create();
        Auth::login($user, true);
        $token = $user->fresh()->getRememberToken();
        $this->get('/perfil')->assertOk()->assertSee('Cerrar las demás y desactivar');
        $this->delete('/perfil/sesiones')->assertRedirect();
        $this->assertNotSame($token, $user->fresh()->getRememberToken());
        $this->assertAuthenticatedAs($user);
    }

    private function checkRevocation(bool $all): void
    {
        $user = User::factory()->create();
        Auth::login($user, true);
        $name = Auth::guard()->getRecallerName();
        $remember = Cookie::queued($name)->getValue();
        $id = bin2hex(random_bytes(20));
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->delete('/perfil/sesiones'.($all ? '' : '/'.$id))->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
        Auth::forgetGuards();
        session()->invalidate();
        Cookie::flushQueuedCookies();
        $this->withCookie($name, $remember)->get('/perfil')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
