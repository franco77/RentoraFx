<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Property;
use App\Services\NotificationChannelStatus;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcher $notificationDispatcher,
        private readonly NotificationChannelStatus $notificationChannelStatus,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['queued', 'sent', 'failed'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = $this->visibleQuery($request);
        $query->when($data['status'] ?? null, fn (Builder $builder, string $status) => $builder->where('status', $status));

        return response()->json($this->mapPaginator($query->latest('created_at')->paginate($data['per_page'] ?? 20)));
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $notification = $this->visibleQuery($request)->whereKey($notification->id)->firstOrFail();

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
            $this->audit($request, 'notification.read', $notification->id, ['read_at' => $notification->read_at?->toIso8601String()]);
        }

        return response()->json(['data' => $this->mapNotification($notification)]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $this->visibleQuery($request)->whereNull('read_at')->update(['read_at' => now()]);

        if ($updated > 0) {
            $this->audit($request, 'notification.read_all', null, ['updated' => $updated]);
        }

        return response()->json(['data' => ['updated' => $updated]]);
    }

    public function retry(Request $request, Notification $notification): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'owner'], true), 403);

        $notification = $this->visibleQuery($request)->whereKey($notification->id)->firstOrFail();
        if ($notification->status !== 'failed') {
            return response()->json(['message' => 'Solo se pueden reintentar notificaciones fallidas.'], 422);
        }

        $notification->forceFill([
            'status' => 'queued',
            'scheduled_at' => now(),
            'sent_at' => null,
            'failed_at' => null,
            'provider_reference' => null,
        ])->save();
        $this->audit($request, 'notification.retry_requested', $notification->id, ['channel' => $notification->channel]);

        return response()->json(['data' => $this->mapNotification($notification)]);
    }

    public function sendTest(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'owner'], true), 403);
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email', 'whatsapp'])],
        ]);
        $channel = $data['channel'];
        $user = $request->user();
        if (! $this->notificationChannelStatus->isReady($user->organization_id, $channel)) {
            return response()->json(['message' => 'El canal seleccionado todavía no está configurado para enviar pruebas.'], 422);
        }
        if (($channel === 'email' && blank($user->email)) || ($channel === 'whatsapp' && blank($user->phone))) {
            return response()->json(['message' => 'Completa los datos de contacto de tu perfil antes de enviar una prueba.'], 422);
        }

        $notification = Notification::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'channel' => $channel,
            'payload' => [
                'event' => 'notification_channel_test',
                'subject' => 'Prueba de notificaciones Rentora',
                'body' => 'Esta es una prueba de configuración. Tus recordatorios de Rentora se enviarán por este canal.',
            ],
            'status' => 'queued',
            'scheduled_at' => now(),
            'deduplication_key' => 'notification-test:'.(string) Str::uuid(),
        ]);
        $result = $this->notificationDispatcher->dispatch($notification);
        $notification->refresh()->load('user:id,name,email,role');
        $this->audit($request, 'notification.test_sent', $notification->id, ['channel' => $channel, 'result' => $result]);

        return response()->json(['data' => $this->mapNotification($notification)]);
    }

    private function visibleQuery(Request $request): Builder
    {
        $user = $request->user();
        $query = Notification::query()
            ->where('organization_id', $user->organization_id)
            ->with('user:id,name,email,role');

        if ($user->role === 'tenant') {
            $query->where('user_id', $user->id);
        } elseif ($user->role === 'owner') {
            // Los avisos de renta y contrato guardan el código del inmueble; sin él, solo se muestran los propios.
            $query->where(fn (Builder $visible) => $visible
                ->where('user_id', $user->id)
                ->orWhereIn('payload->property_code', Property::query()
                    ->where('organization_id', $user->organization_id)->where('owner_id', $user->id)->pluck('code')));
        }

        return $query;
    }

    private function mapPaginator(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'data' => collect($paginator->items())->map(fn (Notification $notification) => $this->mapNotification($notification))->values(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function mapNotification(Notification $notification): array
    {
        return [
            'id' => $notification->id,
            'channel' => $notification->channel,
            'status' => $notification->status,
            'payload' => $notification->payload,
            'scheduled_at' => $notification->scheduled_at,
            'sent_at' => $notification->sent_at,
            'failed_at' => $notification->failed_at,
            'provider_reference' => $notification->provider_reference,
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at,
            'user' => $notification->user,
        ];
    }

    private function audit(Request $request, string $action, ?string $notificationId, array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'notification',
            'entity_id' => $notificationId,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'after_data' => json_encode($after),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
