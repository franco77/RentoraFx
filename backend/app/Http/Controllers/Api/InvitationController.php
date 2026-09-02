<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class InvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = UserInvitation::query()->where('organization_id', $request->user()->organization_id)->latest()->get()
            ->map(fn (UserInvitation $invite) => ['id' => $invite->id, 'name' => $invite->name, 'email' => $invite->email, 'role' => $invite->role, 'expires_at' => $invite->expires_at, 'accepted_at' => $invite->accepted_at]);
        return response()->json(['data' => $data]);
    }

    public function destroy(Request $request, string $invitation): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $invite = UserInvitation::query()->where('organization_id', $request->user()->organization_id)->whereNull('accepted_at')->findOrFail($invitation);
        $invite->delete();
        return response()->json(null, 204);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email'], 'role' => ['required', 'in:owner,tenant']]);
        abort_if(User::query()->where('organization_id', $request->user()->organization_id)->whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->exists(), 422, 'Ya existe un usuario activo con este email.');
        $token = Str::random(64);
        $invitation = UserInvitation::create([...$data, 'organization_id' => $request->user()->organization_id, 'invited_by' => $request->user()->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
        $activationUrl = rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/')."/activate?token={$token}";
        $delivered = true;
        try {
            Mail::raw("Hola {$invitation->name},\n\nHas sido invitado a Rentora como ".($invitation->role === 'owner' ? 'propietario' : 'inquilino').". Activa tu cuenta antes del {$invitation->expires_at->format('d/m/Y H:i')} aquí:\n{$activationUrl}\n\nSi no esperabas esta invitación, ignora este correo.", function ($message) use ($invitation) {
                $message->to($invitation->email, $invitation->name)->subject('Activa tu cuenta de Rentora');
            });
        } catch (\Throwable) {
            $delivered = false;
        }

        return response()->json(['data' => ['id' => $invitation->id, 'email' => $invitation->email, 'role' => $invitation->role, 'expires_at' => $invitation->expires_at, 'email_delivered' => $delivered, 'activation_url' => $delivered ? null : $activationUrl]], 201);
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'password' => ['required', 'string', 'min:12', 'confirmed']]);
        $invite = UserInvitation::query()->where('token_hash', hash('sha256', $data['token']))->whereNull('accepted_at')->where('expires_at', '>', now())->firstOrFail();
        $user = User::create(['organization_id' => $invite->organization_id, 'name' => $invite->name, 'email' => $invite->email, 'role' => $invite->role, 'status' => 'active', 'password' => Hash::make($data['password'])]);
        $invite->update(['accepted_at' => now()]);

        return response()->json(['data' => ['id' => $user->id, 'email' => $user->email, 'role' => $user->role]], 201);
    }
}
