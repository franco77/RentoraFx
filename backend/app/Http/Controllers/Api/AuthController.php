<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwt) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'organization_id' => ['nullable', 'uuid'],
        ]);

        $query = User::query()->with(['organization', 'tenantProfile'])
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($credentials['email'])])
            ->where('status', 'active');

        if (! empty($credentials['organization_id'])) {
            $query->where('organization_id', $credentials['organization_id']);
        }

        $matches = $query->limit(2)->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages(['organization_id' => 'Indica la organización para este correo.']);
        }

        $user = $matches->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Las credenciales no son válidas.']);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            ...$this->jwt->issue($user),
            'user' => $this->userPayload($user),
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string']]);

        try {
            $payload = $this->jwt->decode($data['refresh_token'], 'refresh');
            $user = User::query()->with(['organization', 'tenantProfile'])
                ->whereKey($payload->sub)
                ->where('organization_id', $payload->org ?? null)
                ->where('status', 'active')
                ->firstOrFail();
            if (! $this->jwt->isCurrent($payload, $user)) {
                throw new \RuntimeException('Sesión revocada.');
            }
        } catch (Throwable) {
            return response()->json(['message' => 'El token de renovación no es válido.'], 401);
        }

        return response()->json([
            ...$this->jwt->issue($user),
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userPayload($request->user()->load(['organization', 'tenantProfile']))]);
    }

    public function updateMyProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'tenant', 403, 'Este perfil solo está disponible para inquilinos.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:50'],
            'avatar_data_url' => ['nullable', 'string', 'max:3000000', 'regex:/^data:image\/(png|jpe?g|webp);base64,/i'],
            'preferred_channel' => ['required', 'in:email,whatsapp,phone'],
            'emergency_contact' => ['nullable', 'array'],
            'emergency_contact.name' => ['nullable', 'string', 'max:160'],
            'emergency_contact.phone' => ['nullable', 'string', 'max:50'],
        ]);

        DB::transaction(function () use ($request, $user, $data) {
            $before = [
                'name' => $user->name,
                'phone' => $user->phone,
                'has_avatar' => filled($user->avatar_data_url),
                'profile' => $user->tenantProfile?->only(['preferred_channel', 'emergency_contact']),
            ];
            $userUpdate = ['name' => $data['name'], 'phone' => $data['phone'] ?? null];
            if (array_key_exists('avatar_data_url', $data)) {
                $userUpdate['avatar_data_url'] = $data['avatar_data_url'];
            }
            $user->update($userUpdate);
            $user->tenantProfile()->updateOrCreate([], [
                'preferred_channel' => $data['preferred_channel'],
                'emergency_contact' => $data['emergency_contact'] ?? null,
            ]);
            $this->auditProfileUpdate($request, $user, $before);
        });

        return response()->json(['data' => $this->userPayload($user->fresh()->load(['organization', 'tenantProfile']))]);
    }

    public function updateMyAccount(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->role === 'tenant', 403, 'Usa el perfil de inquilino para actualizar tus datos.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'avatar_data_url' => ['nullable', 'string', 'max:3000000', 'regex:/^data:image\/(png|jpe?g|webp);base64,/i'],
        ]);
        $before = [...$user->only(['name', 'email', 'phone']), 'has_avatar' => filled($user->avatar_data_url)];
        $userUpdate = [
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
        ];
        if (array_key_exists('avatar_data_url', $data)) {
            $userUpdate['avatar_data_url'] = $data['avatar_data_url'];
        }
        $user->update($userUpdate);
        $this->auditAccountProfileUpdate($request, $user, $before);

        return response()->json(['data' => $this->userPayload($user->fresh()->load(['organization', 'tenantProfile']))]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        abort_unless(Hash::check($data['current_password'], $user->password), 422, 'La contraseña actual no es correcta.');

        $user->update(['password' => Hash::make($data['password'])]);
        $user->revokeSessions();

        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $user->organization_id, 'actor_id' => $user->id,
            'action' => 'auth.password_changed', 'entity_type' => 'user', 'entity_id' => $user->id,
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
            'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
        ]);

        return response()->json([
            'message' => 'Contraseña actualizada correctamente. Se cerraron las demás sesiones.',
            ...$this->jwt->issue($user),
            'user' => $this->userPayload($user->load(['organization', 'tenantProfile'])),
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $email = mb_strtolower($request->validate(['email' => ['required', 'email']])['email']);
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->where('status', 'active')->first();
        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(['email' => $email], ['token' => hash('sha256', $token), 'created_at' => now()]);
            Mail::raw('Restablece tu contraseña de Rentora: '.rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/')."/reset-password?token={$token}&email=".urlencode($email), fn ($message) => $message->to($user->email)->subject('Restablece tu contraseña de Rentora'));
        }

        return response()->json(['message' => 'Si el correo existe, recibirás un enlace para restablecer la contraseña.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'token' => ['required', 'string'], 'password' => ['required', 'string', 'min:12', 'confirmed']]);
        $record = DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->where('token', hash('sha256', $data['token']))->where('created_at', '>', now()->subHour())->first();
        abort_unless($record, 422, 'El enlace no es válido o ha vencido.');
        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->firstOrFail();
        $user->update(['password' => Hash::make($data['password'])]);
        $user->revokeSessions();
        DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->delete();

        return response()->json(['message' => 'Contraseña restablecida correctamente.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
            'avatar_data_url' => $user->avatar_data_url,
            'organization' => $user->organization,
            'tenant_profile' => $user->role === 'tenant' ? $user->tenantProfile?->only(['preferred_channel', 'emergency_contact']) : null,
        ];
    }

    private function auditProfileUpdate(Request $request, User $user, array $before): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'actor_id' => $user->id,
            'action' => 'tenant.profile_updated',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => json_encode($before),
            'after_data' => json_encode([
                'name' => $user->name,
                'phone' => $user->phone,
                'has_avatar' => filled($user->avatar_data_url),
                'profile' => $user->tenantProfile?->only(['preferred_channel', 'emergency_contact']),
            ]),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }

    private function auditAccountProfileUpdate(Request $request, User $user, array $before): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'actor_id' => $user->id,
            'action' => 'auth.profile_updated',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => json_encode($before),
            'after_data' => json_encode([...$user->only(['name', 'email', 'phone']), 'has_avatar' => filled($user->avatar_data_url)]),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
