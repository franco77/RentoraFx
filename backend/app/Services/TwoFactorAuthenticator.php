<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

/** Verificación en dos pasos con códigos temporales (TOTP) y códigos de recuperación de un solo uso. */
class TwoFactorAuthenticator
{
    private const RECOVERY_CODES = 8;

    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 900;

    public function __construct(private readonly Google2FA $totp) {}

    /** Prepara una clave nueva. No protege la cuenta hasta que se confirma con un código. */
    public function begin(User $user): array
    {
        $secret = $this->totp->generateSecretKey(32);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        $url = $this->totp->getQRCodeUrl((string) config('app.name', 'Rentora'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString($url);

        return [
            'secret' => $secret,
            'otpauth_url' => $url,
            'qr_data_url' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ];
    }

    /** @return list<string> Códigos de recuperación, visibles solo en esta respuesta. */
    public function confirm(User $user, string $code): array
    {
        $this->assertValid($user, $code, allowRecovery: false);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODES))
            ->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))
            ->all();
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $codes)])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
        RateLimiter::clear($this->limiterKey($user));
    }

    /**
     * Comprueba y consume un código. Devuelve 'totp' o 'recovery'. Los fallos
     * cuentan por cuenta, no por IP, para que cambiar de dirección no ayude.
     */
    public function assertValid(User $user, string $code, bool $allowRecovery = true): string
    {
        $key = $this->limiterKey($user);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            abort(429, "Demasiados códigos incorrectos. Vuelve a intentarlo en {$minutes} min.");
        }
        // Se cuenta antes de comprobar: así las peticiones simultáneas no superan el límite.
        RateLimiter::hit($key, self::LOCK_SECONDS);

        $method = $this->consume($user, $code, $allowRecovery);
        if (! $method) {
            throw ValidationException::withMessages(['code' => 'El código no es correcto o ya se ha usado.']);
        }
        RateLimiter::clear($key);

        return $method;
    }

    private function consume(User $user, string $code, bool $allowRecovery): ?string
    {
        $code = Str::lower(preg_replace('/\s+/', '', $code));

        return DB::transaction(function () use ($user, $code, $allowRecovery): ?string {
            // Bloqueo de fila: dos peticiones a la vez no pueden gastar el mismo código.
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $locked->two_factor_secret) {
                return null;
            }

            if (preg_match('/^\d{6}$/', $code)) {
                $step = $this->totp->verifyKeyNewer(
                    $locked->two_factor_secret,
                    $code,
                    $locked->two_factor_last_step ?? 0,
                    1,
                    intdiv(now()->getTimestamp(), 30),
                );
                if ($step === false) {
                    return null;
                }
                $locked->forceFill(['two_factor_last_step' => $step])->save();
                $user->refresh();

                return 'totp';
            }

            $stored = $locked->two_factor_recovery_codes ?? [];
            $hash = $this->hash($code);
            $remaining = array_values(array_filter($stored, fn (string $item) => ! hash_equals($item, $hash)));
            if (! $allowRecovery || count($remaining) === count($stored)) {
                return null;
            }
            $locked->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $user->refresh();

            return 'recovery';
        });
    }

    /** Los códigos son aleatorios y de 50 bits; con el límite de intentos basta un hash rápido. */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', str_replace('-', '', $code), (string) config('app.key'));
    }

    private function limiterKey(User $user): string
    {
        return 'two-factor:'.$user->id;
    }
}
