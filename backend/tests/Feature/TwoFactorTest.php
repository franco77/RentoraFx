<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Organization;
use App\Models\User;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rental();
        $this->travelTo('2026-06-15 10:00:00');
    }

    public function test_generated_codes_follow_the_published_totp_standard(): void
    {
        // Vectores de RFC 6238 (SHA-1), recortados a los 6 dígitos que usan las aplicaciones.
        $totp = new Google2FA;
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, $totp->oathTotp($secret, intdiv($time, 30)));
        }
    }

    public function test_setup_requires_the_password_and_only_protects_after_confirming(): void
    {
        $user = $this->user('owner');
        $this->as($user)->postJson('/api/v1/auth/me/two-factor', ['current_password' => 'incorrecta'])->assertUnprocessable();

        $setup = $this->postJson('/api/v1/auth/me/two-factor', ['current_password' => 'ValidPassword!123'])->assertCreated()->json('data');
        $this->assertStringStartsWith('otpauth://totp/', $setup['otpauth_url']);
        $this->assertStringContainsString('<svg', base64_decode(Str::after($setup['qr_data_url'], 'base64,')));
        $this->assertStringNotContainsString($setup['secret'], DB::table('users')->where('id', $user->id)->value('two_factor_secret'));

        // Una configuración a medias no puede dejar a nadie fuera de su cuenta.
        $this->assertArrayHasKey('access_token', $this->openSession($user));

        $this->postJson('/api/v1/auth/me/two-factor/confirm', ['code' => '000000'])->assertUnprocessable();
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $result = $this->postJson('/api/v1/auth/me/two-factor/confirm', ['code' => $this->code($user)])->assertOk()
            ->assertJsonPath('user.two_factor_enabled', true)->json();
        $this->assertCount(8, array_unique($result['recovery_codes']));
        $this->assertStringNotContainsString($result['recovery_codes'][0], DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes'));

        // La sesión anterior se cierra; la devuelta sigue abierta.
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withToken($result['access_token'])->getJson('/api/v1/auth/me')->assertOk()->assertJsonMissing(['two_factor_secret']);
        $this->postJson('/api/v1/auth/me/two-factor', ['current_password' => 'ValidPassword!123'])->assertConflict();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.two_factor_enabled', 'actor_id' => $user->id]);
    }

    public function test_login_needs_the_second_step(): void
    {
        $user = $this->user('admin');
        $this->protect($user);

        $first = $this->login($user);
        $first->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('access_token')->assertJsonMissingPath('refresh_token')->assertJsonMissingPath('user');
        $pass = $first->json('challenge_token');
        $this->assertNull($user->fresh()->last_login_at);

        // El pase no abre nada por sí mismo.
        $this->withToken($pass)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $pass])->assertUnauthorized();

        $this->challenge($pass, '000000')->assertUnprocessable();
        $code = $this->code($user);
        $token = $this->challenge($pass, $code)->assertOk()->json('access_token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->assertNotNull($user->fresh()->last_login_at);

        // Ni un token de sesión vale como pase ni el mismo código dos veces.
        $this->challenge($token, $code)->assertUnauthorized();
        $this->challenge($pass, $code)->assertUnprocessable();
        $this->travel(30)->seconds();
        $this->challenge($pass, $this->code($user))->assertOk();
    }

    public function test_codes_tolerate_small_clock_differences_only(): void
    {
        $user = $this->user('admin');
        $this->protect($user);
        $pass = $this->login($user)->json('challenge_token');

        $this->challenge($pass, $this->code($user, -2))->assertUnprocessable();
        $this->challenge($pass, $this->code($user, 2))->assertUnprocessable();
        $this->challenge($pass, $this->code($user, 1))->assertOk();
        // Aceptado un código posterior, los anteriores dejan de valer.
        $this->challenge($pass, $this->code($user))->assertUnprocessable();
    }

    public function test_recovery_codes_work_once(): void
    {
        $user = $this->user('tenant');
        $codes = $this->protect($user);
        $pass = $this->login($user)->json('challenge_token');

        $this->challenge($pass, Str::upper($codes[0]))->assertOk()->assertJsonPath('recovery_codes_left', 7);
        $this->challenge($pass, $codes[0])->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.recovery_code_used', 'actor_id' => $user->id]);
    }

    public function test_repeated_failures_lock_the_second_step_even_from_other_addresses(): void
    {
        $user = $this->user('admin');
        $this->protect($user);
        $pass = $this->login($user)->json('challenge_token');
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"]);
            $this->challenge($pass, '000000')->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99']);
        $this->challenge($pass, $this->code($user))->assertTooManyRequests();
        $this->travel(16)->minutes();
        $this->challenge($pass, $this->code($user))->assertOk();
    }

    public function test_password_changes_do_not_bypass_the_second_step(): void
    {
        $user = $this->user('owner');
        $this->protect($user);
        $pass = $this->login($user)->json('challenge_token');
        DB::table('password_reset_tokens')->insert(['email' => mb_strtolower($user->email), 'token' => hash('sha256', 'enlace'), 'created_at' => now()]);
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email, 'token' => 'enlace', 'password' => 'ValidPassword!123', 'password_confirmation' => 'ValidPassword!123',
        ])->assertOk()->assertJsonMissingPath('access_token');

        $this->challenge($pass, $this->code($user))->assertUnauthorized();
        $this->login($user)->assertJsonPath('two_factor_required', true);
    }

    public function test_disabling_and_new_recovery_codes_need_password_and_code(): void
    {
        $user = $this->user('owner');
        $old = $this->protect($user);
        $this->withToken($this->fullSession($user));

        foreach (['disable', 'recovery-codes'] as $action) {
            $this->postJson("/api/v1/auth/me/two-factor/{$action}", ['current_password' => 'ValidPassword!123'])->assertUnprocessable();
            $this->postJson("/api/v1/auth/me/two-factor/{$action}", ['current_password' => 'mala', 'code' => $this->code($user)])->assertUnprocessable();
        }
        $this->travel(30)->seconds();
        $new = $this->postJson('/api/v1/auth/me/two-factor/recovery-codes', ['current_password' => 'ValidPassword!123', 'code' => $this->code($user)])
            ->assertOk()->json('data.recovery_codes');
        $this->assertEmpty(array_intersect($old, $new));

        $this->postJson('/api/v1/auth/me/two-factor/disable', ['current_password' => 'ValidPassword!123', 'code' => $old[0]])->assertUnprocessable();
        $this->postJson('/api/v1/auth/me/two-factor/disable', ['current_password' => 'ValidPassword!123', 'code' => $new[0]])->assertOk();
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertArrayHasKey('access_token', $this->openSession($user));
    }

    public function test_api_keys_cannot_manage_personal_credentials(): void
    {
        $user = $this->user('admin');
        ApiKey::create(['organization_id' => $user->organization_id, 'created_by' => $user->id, 'name' => 'Integración', 'token_prefix' => 'rnt_live_prueba', 'token_hash' => hash('sha256', 'secreto'), 'scope' => 'write']);
        $this->withToken('rnt_live_prueba.secreto');
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->getJson('/api/v1/auth/me/two-factor')->assertForbidden();
        $this->postJson('/api/v1/auth/me/two-factor', ['current_password' => 'ValidPassword!123'])->assertForbidden();
        $this->patchJson('/api/v1/auth/me/password', ['current_password' => 'ValidPassword!123', 'password' => 'OtraClave!1234', 'password_confirmation' => 'OtraClave!1234'])->assertForbidden();
    }

    public function test_only_an_admin_of_the_same_organization_can_reset_another_account(): void
    {
        $admin = $this->user('admin');
        $tenant = $this->user('tenant');
        $this->protect($tenant);
        $url = "/api/v1/users/{$tenant->id}/two-factor/reset";
        $password = ['current_password' => 'ValidPassword!123'];

        $this->as($this->user('owner'))->postJson($url, $password)->assertForbidden();
        $this->getJson('/api/v1/users/two-factor')->assertForbidden();

        $this->as($admin)->getJson('/api/v1/users/two-factor')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $tenant->id)
            ->assertJsonMissingPath('data.0.two_factor_secret');
        $this->postJson($url, ['current_password' => 'mala'])->assertUnprocessable();
        $this->postJson("/api/v1/users/{$admin->id}/two-factor/reset", $password)->assertUnprocessable();
        $this->postJson($url, $password)->assertOk();
        $this->assertFalse($tenant->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.two_factor_reset', 'actor_id' => $admin->id, 'entity_id' => $tenant->id]);

        $foreign = $this->foreignUser();
        $this->protect($foreign);
        $this->postJson("/api/v1/users/{$foreign->id}/two-factor/reset", $password)->assertNotFound();
        $this->assertTrue($foreign->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_console_can_recover_the_last_admin(): void
    {
        $user = $this->user('admin');
        $this->protect($user);
        $this->artisan('rentora:reset-two-factor', ['email' => $user->email])
            ->expectsConfirmation("¿Quitar la verificación en dos pasos de {$user->name} (admin)?", 'yes')->assertSuccessful();
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->artisan('rentora:reset-two-factor', ['email' => 'nadie@example.com'])->assertFailed();
    }

    /** @return list<string> */
    private function protect(User $user): array
    {
        $service = app(TwoFactorAuthenticator::class);
        $service->begin($user);
        $codes = $service->confirm($user, $this->code($user, -1));
        $user->refresh();

        return $codes;
    }

    private function code(User $user, int $offset = 0): string
    {
        return (new Google2FA)->oathTotp($user->fresh()->two_factor_secret, intdiv(now()->getTimestamp(), 30) + $offset);
    }

    private function login(User $user)
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'ValidPassword!123', 'organization_id' => $user->organization_id])->assertOk();
    }

    private function challenge(string $token, string $code)
    {
        return $this->postJson('/api/v1/auth/two-factor/challenge', ['challenge_token' => $token, 'code' => $code]);
    }

    private function fullSession(User $user): string
    {
        return $this->challenge($this->login($user)->json('challenge_token'), $this->code($user))->assertOk()->json('access_token');
    }

    private function foreignUser(): User
    {
        $other = Organization::create(['name' => 'Otra empresa', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid']);

        return User::factory()->create(['organization_id' => $other->id, 'role' => 'owner', 'password' => 'ValidPassword!123']);
    }
}
