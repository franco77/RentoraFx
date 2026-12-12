<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\AuthSession;
use App\Services\JwtService;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class TwoFactorController extends Controller
{
    public function __construct(
        private readonly TwoFactorAuthenticator $twoFactor,
        private readonly AuthSession $session,
        private readonly AuditTrail $audit,
    ) {}

    /** Segundo paso del acceso: cambia el pase temporal y un código por una sesión. */
    public function challenge(Request $request, JwtService $jwt): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        try {
            $payload = $jwt->decode($data['challenge_token'], 'two_factor');
            $user = User::query()->whereKey($payload->sub)
                ->where('organization_id', $payload->org ?? null)
                ->where('status', 'active')
                ->firstOrFail();
            if (! $jwt->isCurrent($payload, $user) || ! $user->hasTwoFactorEnabled()) {
                throw new \RuntimeException('Pase caducado.');
            }
        } catch (Throwable) {
            return response()->json(['message' => 'El acceso ha caducado. Vuelve a introducir tu correo y contraseña.'], 401);
        }

        $method = $this->twoFactor->assertValid($user, $data['code']);
        $user->forceFill(['last_login_at' => now()])->save();
        $request->setUserResolver(fn () => $user);
        if ($method === 'recovery') {
            $this->audit->record($request, 'auth.recovery_code_used', 'user', $user->id, ['remaining' => $user->recoveryCodesLeft()]);
        }

        return response()->json([...$this->session->open($user), 'recovery_codes_left' => $user->recoveryCodesLeft()]);
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'enabled' => $user->hasTwoFactorEnabled(),
            'confirmed_at' => $user->two_factor_confirmed_at,
            'recovery_codes_left' => $user->recoveryCodesLeft(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactorEnabled(), 409, 'La verificación en dos pasos ya está activa.');
        $this->confirmPassword($request);

        return response()->json(['data' => $this->twoFactor->begin($user)], 201);
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactorEnabled(), 409, 'La verificación en dos pasos ya está activa.');
        abort_unless($user->two_factor_secret, 409, 'Empieza de nuevo la configuración.');
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $codes = $this->twoFactor->confirm($user, $data['code']);
        $user->revokeSessions();
        $this->audit->record($request, 'auth.two_factor_enabled', 'user', $user->id);

        return response()->json([...$this->session->open($user), 'recovery_codes' => $codes]);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $user = $this->confirmIdentity($request);
        $codes = $this->twoFactor->regenerateRecoveryCodes($user);
        $this->audit->record($request, 'auth.recovery_codes_regenerated', 'user', $user->id);

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->confirmIdentity($request);
        $this->twoFactor->disable($user);
        $this->audit->record($request, 'auth.two_factor_disabled', 'user', $user->id);

        return response()->json(['message' => 'Verificación en dos pasos desactivada.']);
    }

    /** Cuentas protegidas de la organización, para ayudar a quien pierde el móvil. */
    public function accounts(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        return response()->json(['data' => User::query()
            ->where('organization_id', $request->user()->organization_id)
            ->whereNotNull('two_factor_confirmed_at')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [...$user->only(['id', 'name', 'email', 'role']), 'confirmed_at' => $user->two_factor_confirmed_at])]);
    }

    public function reset(Request $request, string $user): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_if($request->user()->id === $user, 422, 'Desactiva tu propia verificación desde tu perfil.');
        $this->confirmPassword($request);
        $account = User::query()
            ->where('organization_id', $request->user()->organization_id)
            ->whereNotNull('two_factor_confirmed_at')
            ->findOrFail($user);

        $this->twoFactor->disable($account);
        $account->revokeSessions();
        $this->audit->record($request, 'auth.two_factor_reset', 'user', $account->id, $account->only(['name', 'email']));
        rescue(fn () => Mail::raw(
            "Hola {$account->name},\n\nUn administrador ha quitado la verificación en dos pasos de tu cuenta de Rentora. Puedes volver a activarla desde tu perfil.\n\nSi no lo has pedido, avisa a tu administrador y cambia tu contraseña.",
            fn ($message) => $message->to($account->email, $account->name)->subject('Se ha quitado la verificación en dos pasos'),
        ));

        return response()->json(['message' => 'Verificación restablecida. La cuenta puede entrar solo con su contraseña.']);
    }

    private function confirmIdentity(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactorEnabled(), 409, 'La verificación en dos pasos no está activa.');
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $this->confirmPassword($request);
        $this->twoFactor->assertValid($user, $data['code']);

        return $user;
    }

    private function confirmPassword(Request $request): void
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
        }
    }
}
