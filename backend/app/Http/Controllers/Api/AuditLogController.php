<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'owner'], true), 403, 'No tienes permisos para consultar la auditoría.');

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'max:100'],
            'entity_type' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $search = trim($data['search'] ?? '');

        $logs = AuditLog::query()
            ->where('organization_id', $request->user()->organization_id)
            ->when($request->user()->role === 'owner', fn (Builder $query) => $query->where('actor_id', $request->user()->id))
            ->with('actor:id,name,email,role')
            ->when($data['action'] ?? null, fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($data['entity_type'] ?? null, fn (Builder $query, string $entityType) => $query->where('entity_type', $entityType))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $nested) use ($operator, $search) {
                $nested->where('action', $operator, "%{$search}%")
                    ->orWhere('entity_type', $operator, "%{$search}%")
                    ->orWhereHas('actor', fn (Builder $actor) => $actor->where('name', $operator, "%{$search}%"));
            }))
            ->latest('created_at')
            ->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => collect($logs->items())->map(fn (AuditLog $log) => $this->payload($log))->values(),
            'total' => $logs->total(),
            'current_page' => $logs->currentPage(),
            'last_page' => $logs->lastPage(),
        ]);
    }

    private function payload(AuditLog $log): array
    {
        $before = $log->before_data ?? [];
        $after = $log->after_data ?? [];

        return [
            'id' => $log->id,
            'action' => $log->action,
            'entity_type' => $log->entity_type,
            'entity_id' => $log->entity_id,
            'actor' => $log->actor,
            'ip_address' => $log->ip_address,
            'changed_fields' => array_values(array_unique([...array_keys($before), ...array_keys($after)])),
            'created_at' => $log->created_at,
        ];
    }
}
