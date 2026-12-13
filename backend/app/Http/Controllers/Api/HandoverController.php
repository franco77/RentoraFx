<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HandoverItem;
use App\Models\HandoverPhoto;
use App\Models\HandoverReport;
use App\Models\Lease;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\EventNotifier;
use App\Services\HandoverPdf;
use App\Services\HandoverService;
use App\Services\PhotoFiles;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HandoverController extends Controller
{
    private const LABELS = ['check_in' => 'acta de entrega', 'check_out' => 'acta de salida'];

    public function __construct(
        private readonly HandoverService $handovers,
        private readonly EventNotifier $notifier,
        private readonly AuditTrail $audit,
    ) {}

    /** Público pero firmado: solo se llega con un enlace emitido por la API a quien puede ver el acta. */
    public function photo(HandoverPhoto $photo, string $size, PhotoFiles $files): StreamedResponse
    {
        return $files->response($size === 'thumbnail' ? $photo->thumbnail_key : $photo->storage_key);
    }

    public function index(Request $request, string $lease): JsonResponse
    {
        return $this->respondWith($request, $this->leases($request->user())->findOrFail($lease));
    }

    public function store(Request $request, string $lease): JsonResponse
    {
        $this->ensureManager($request->user());
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(self::LABELS))]]);
        $record = DB::transaction(function () use ($request, $lease, $data) {
            $record = $this->leases($request->user())->lockForUpdate()->findOrFail($lease);
            $report = $this->handovers->create($record, $data['type'], $request->user());
            $this->audit->record($request, 'handover.created', 'handover_report', $report->id, ['code' => $record->code, 'type' => $report->type]);

            return $record;
        });

        return $this->respondWith($request, $record, 201);
    }

    public function update(Request $request, string $report): JsonResponse
    {
        $this->ensureManager($request->user());
        $today = $request->user()->organization->localToday()->toDateString();
        $data = $request->validate([
            'occurred_on' => ['required', 'date_format:Y-m-d', "before_or_equal:{$today}"],
            'keys' => ['nullable', 'string', 'max:500'],
            'observations' => ['nullable', 'string', 'max:5000'],
            'readings' => ['nullable', 'array', 'max:10'],
            'readings.*.name' => ['required', 'string', 'max:60'],
            'readings.*.value' => ['nullable', 'string', 'max:60'],
            'items' => ['present', 'array', 'max:200'],
            'items.*.id' => ['nullable', 'uuid', 'distinct'],
            'items.*.area' => ['required', 'string', 'max:80'],
            'items.*.name' => ['required', 'string', 'max:120'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
            'items.*.condition' => ['required', Rule::in(array_keys(HandoverItem::CONDITIONS))],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ], [], [
            'occurred_on' => 'fecha', 'items.*.area' => 'estancia', 'items.*.name' => 'elemento',
            'items.*.quantity' => 'cantidad', 'items.*.condition' => 'estado', 'readings.*.name' => 'contador',
        ]);

        return $this->change($request, $report, 'handover.updated', fn (HandoverReport $record) => $this->handovers->update($record, $data));
    }

    public function destroy(Request $request, string $report): JsonResponse
    {
        $this->ensureManager($request->user());

        return $this->change($request, $report, 'handover.deleted', fn (HandoverReport $record) => $this->handovers->delete($record));
    }

    public function finalize(Request $request, string $report): JsonResponse
    {
        $this->ensureManager($request->user());

        return $this->change($request, $report, 'handover.finalized', function (HandoverReport $record) use ($request) {
            $this->handovers->finalize($record);
            $property = $record->lease->property;
            $label = self::LABELS[$record->type];
            $this->notifier->notify([$record->lease->tenant], $property, 'handover_finalized', Str::ucfirst($label)." de {$property->name}",
                "Ya puedes revisar el {$label} de {$property->name} en tu portal. Comprueba el inventario y las fotos, y acepta el acta o indica lo que no sea correcto.", $request->user());
        });
    }

    public function reopen(Request $request, string $report): JsonResponse
    {
        $this->ensureManager($request->user());

        return $this->change($request, $report, 'handover.reopened', fn (HandoverReport $record) => $this->handovers->reopen($record));
    }

    public function respond(Request $request, string $report): JsonResponse
    {
        abort_unless($request->user()->role === 'tenant', 403, 'Solo el inquilino puede responder al acta.');
        $data = $request->validate([
            'accepted' => ['required', 'boolean'],
            'comments' => [Rule::requiredIf(! $request->boolean('accepted')), 'nullable', 'string', 'max:2000'],
        ], ['comments.required' => 'Explica qué no es correcto.']);
        $accepted = (bool) $data['accepted'];
        $comments = $data['comments'] ?? null;

        return $this->change($request, $report, $accepted ? 'handover.accepted' : 'handover.objected', function (HandoverReport $record) use ($request, $accepted, $comments) {
            $this->handovers->respond($record, $accepted, $comments);
            $property = $record->lease->property;
            $label = self::LABELS[$record->type];
            $this->notifier->notify($this->notifier->managersOf($property), $property, 'handover_answered', "Respuesta al {$label} de {$property->name}",
                $request->user()->name.($accepted ? ' ha aceptado' : ' ha puesto objeciones a')." el {$label} de {$property->name}.".($comments ? "\n\n{$comments}" : ''), $request->user());
        });
    }

    public function storePhoto(Request $request, string $report): JsonResponse
    {
        $this->ensureManager($request->user());
        $record = $this->reports($request->user())->findOrFail($report);
        $data = $request->validate(['photo' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp'], 'item_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->handovers->addPhoto($record, $data['photo'], $data['item_id'] ?? null, $request->user())], 201);
    }

    public function destroyPhoto(Request $request, string $report, string $photo): JsonResponse
    {
        $this->ensureManager($request->user());

        return $this->change($request, $report, 'handover.photo_deleted', fn (HandoverReport $record) => $this->handovers->removePhoto($record, $photo));
    }

    public function pdf(Request $request, string $report, HandoverPdf $pdf): Response
    {
        $record = $this->reports($request->user())->findOrFail($report);
        $settings = SystemSetting::query()->where('organization_id', $record->organization_id)->get()->pluck('value', 'key')->all();
        $this->audit->record($request, 'handover.pdf_downloaded', 'handover_report', $record->id, ['type' => $record->type]);

        return $pdf->render($record, $settings)->download(Str::slug(self::LABELS[$record->type].' '.$record->lease->code).'.pdf');
    }

    private function change(Request $request, string $id, string $action, Closure $apply): JsonResponse
    {
        $lease = DB::transaction(function () use ($request, $id, $action, $apply) {
            // Primero el contrato, como al crear: un acta de salida no nace mientras cambia la de entrega.
            $lease = Lease::query()->lockForUpdate()->findOrFail($this->reports($request->user())->findOrFail($id)->lease_id);
            $report = $this->reports($request->user())->lockForUpdate()->findOrFail($id);
            $apply($report);
            $this->audit->record($request, $action, 'handover_report', $report->id, ['code' => $lease->code, 'type' => $report->type]);

            return $lease;
        });

        return $this->respondWith($request, $lease);
    }

    /** Siempre las actas que esa persona puede ver. En una renovación incluye la entrega del contrato original. */
    private function respondWith(Request $request, Lease $lease, int $status = 200): JsonResponse
    {
        $reports = $this->reports($request->user())
            ->where(fn (Builder $query) => $query->where('lease_id', $lease->id)->orWhere('id', $this->handovers->entryOf($lease)?->id))
            ->with(['items', 'photos'])->orderBy('type')->get();

        return response()->json(['data' => $reports->map(fn (HandoverReport $report) => [
            ...$report->toArray(), 'occurred_on' => $report->occurred_on->toDateString(),
        ])], $status);
    }

    private function leases(User $user): Builder
    {
        return Lease::query()
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('property', fn (Builder $property) => $property->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->where('tenant_id', $user->id));
    }

    /** El inquilino solo ve las actas cerradas. */
    private function reports(User $user): Builder
    {
        return HandoverReport::query()
            ->whereIn('lease_id', $this->leases($user)->select('id'))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->where('status', 'final'));
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para gestionar las actas.');
    }
}
