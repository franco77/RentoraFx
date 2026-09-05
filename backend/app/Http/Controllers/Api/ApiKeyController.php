<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ApiKeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->ensureAdministrator($request);
        return response()->json(['data' => ApiKey::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with('creator:id,name,email')
            ->latest()
            ->get()
            ->map(fn (ApiKey $key) => $this->payload($key))]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureAdministrator($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scope' => ['required', Rule::in(['read', 'read_write'])],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $prefix = 'rnt_live_'.Str::lower(Str::random(12));
        $secret = Str::random(48);
        $token = "{$prefix}.{$secret}";
        $key = ApiKey::create([
            'organization_id' => $request->user()->organization_id,
            'created_by' => $request->user()->id,
            'name' => $data['name'], 'token_prefix' => $prefix,
            'token_hash' => hash('sha256', $secret), 'scope' => $data['scope'],
            'expires_at' => $data['expires_at'] ?? null,
        ]);
        $this->audit($request, 'api_key.created', $key, ['name' => $key->name, 'scope' => $key->scope]);

        return response()->json(['data' => [...$this->payload($key->load('creator:id,name,email')), 'token' => $token]], 201);
    }

    public function destroy(Request $request, ApiKey $apiKey): JsonResponse
    {
        $this->ensureAdministrator($request);
        abort_unless($apiKey->organization_id === $request->user()->organization_id, 404);
        $apiKey->update(['revoked_at' => now()]);
        $this->audit($request, 'api_key.revoked', $apiKey, ['name' => $apiKey->name]);

        return response()->json(['message' => 'Clave API revocada.']);
    }

    private function ensureAdministrator(Request $request): void
    {
        abort_if($request->attributes->has('api_key'), 403, 'Una clave API no puede administrar otras credenciales.');
        abort_unless($request->user()->role === 'admin', 403, 'Solo un administrador puede gestionar claves API.');
    }

    private function payload(ApiKey $key): array
    {
        return [
            'id' => $key->id, 'name' => $key->name, 'prefix' => $key->token_prefix,
            'scope' => $key->scope, 'last_used_at' => $key->last_used_at, 'expires_at' => $key->expires_at,
            'revoked_at' => $key->revoked_at, 'created_at' => $key->created_at,
            'creator' => $key->creator ? $key->creator->only(['id', 'name', 'email']) : null,
        ];
    }

    private function audit(Request $request, string $action, ApiKey $key, array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $key->organization_id, 'actor_id' => $request->user()->id,
            'action' => $action, 'entity_type' => 'api_key', 'entity_id' => $key->id,
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'after_data' => json_encode($after),
            'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
        ]);
    }
}
