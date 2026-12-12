<?php

namespace App\Services;

use App\Models\User;

/** Respuesta común de los puntos de acceso que abren o renuevan una sesión. */
class AuthSession
{
    public function __construct(private readonly JwtService $jwt) {}

    public function open(User $user): array
    {
        return [...$this->jwt->issue($user), 'user' => $this->user($user)];
    }

    public function user(User $user): array
    {
        $user->loadMissing(['organization', 'tenantProfile']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
            'avatar_data_url' => $user->avatar_data_url,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'organization' => $user->organization,
            'tenant_profile' => $user->role === 'tenant' ? $user->tenantProfile?->only(['preferred_channel', 'emergency_contact']) : null,
        ];
    }
}
