<?php

namespace App\Services;

use App\Models\HandoverItem;
use App\Models\HandoverPhoto;
use App\Models\HandoverReport;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Actas de entrega y de salida. Se editan en borrador; al cerrarlas el inquilino
 * las ve y las acepta u objeta. Los métodos que escriben, salvo el de añadir fotos,
 * deben ejecutarse en una transacción con el contrato bloqueado.
 */
class HandoverService
{
    public const MAX_PHOTOS = 60;

    public function __construct(private readonly PhotoFiles $files) {}

    /** La salida parte del inventario de entrada; la entrada, del último que tuvo el inmueble. */
    public function create(Lease $lease, string $type, User $actor): HandoverReport
    {
        abort_if($lease->status === 'draft', 422, 'Activa el contrato antes de hacer un acta.');
        $entry = $this->entryOf($lease);
        abort_if($lease->handoverReports()->where('type', $type)->exists(), 422, 'Este contrato ya tiene esa acta.');
        abort_if($type === 'check_in' && $entry, 422, 'La entrega ya consta en el contrato que se renovó.');
        abort_if($type === 'check_out' && $entry?->status === 'draft', 422, 'Cierra antes el acta de entrega: la de salida se compara con ella.');

        $base = $type === 'check_out' ? $entry : $this->lastOf($lease);
        $report = HandoverReport::create([
            'organization_id' => $lease->organization_id,
            'lease_id' => $lease->id,
            'type' => $type,
            'status' => 'draft',
            'occurred_on' => $lease->organization->localToday()->toDateString(),
            'readings' => array_map(fn (array $reading) => ['name' => $reading['name'], 'value' => null], $base?->readings ?? []),
            'created_by' => $actor->id,
        ]);
        foreach ($base?->items ?? [] as $item) {
            if ($type === 'check_in' && $item->condition === 'missing') {
                continue;
            }
            $report->items()->create([
                ...$item->only(['area', 'name', 'quantity', 'condition', 'position']),
                ...($type === 'check_out' ? ['initial' => ['item_id' => $item->id, ...$item->only(['quantity', 'condition', 'notes'])]] : ['notes' => $item->notes]),
            ]);
        }

        return $report;
    }

    public function update(HandoverReport $report, array $data): void
    {
        $this->ensureDraft($report);
        $report->update([
            ...Arr::only($data, ['occurred_on', 'keys', 'observations']),
            'readings' => array_map(fn (array $reading) => ['name' => $reading['name'], 'value' => $reading['value'] ?? null], array_values($data['readings'] ?? [])),
        ]);

        $existing = $report->items()->get()->keyBy('id');
        $ids = collect($data['items'])->pluck('id')->filter();
        if ($ids->diff($existing->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'El inventario ha cambiado. Vuelve a abrir el acta.']);
        }
        $removed = $existing->keys()->diff($ids);
        $photos = HandoverPhoto::query()->whereIn('handover_item_id', $removed)->get();
        HandoverItem::query()->whereIn('id', $removed)->delete();
        $this->files->delete($photos);

        foreach (array_values($data['items']) as $position => $item) {
            $values = [...Arr::only($item, ['area', 'name', 'quantity', 'condition', 'notes']), 'position' => $position];
            if ($item['id'] ?? null) {
                $existing[$item['id']]->update($values);
            } else {
                $report->items()->create($values);
            }
        }
    }

    public function finalize(HandoverReport $report): void
    {
        $this->ensureDraft($report);
        abort_unless($report->items()->exists(), 422, 'Añade al menos un elemento al inventario antes de cerrar el acta.');
        $report->update(['status' => 'final', 'finalized_at' => now()]);
    }

    public function reopen(HandoverReport $report): void
    {
        abort_unless($report->status === 'final', 422, 'El acta ya está abierta.');
        abort_if($report->response === 'accepted', 422, 'El inquilino ya aceptó esta acta y no se puede modificar.');
        abort_if($report->type === 'check_in' && $this->hasExit($report->lease), 422, 'No se puede reabrir: el acta de salida ya se compara con ella.');
        $report->update(['status' => 'draft', 'finalized_at' => null, 'response' => null, 'response_comments' => null, 'responded_at' => null]);
    }

    public function respond(HandoverReport $report, bool $accepted, ?string $comments): void
    {
        abort_if($report->response !== null, 422, 'Ya respondiste a esta acta.');
        $report->update(['response' => $accepted ? 'accepted' : 'objected', 'response_comments' => $comments, 'responded_at' => now()]);
    }

    public function delete(HandoverReport $report): void
    {
        $this->ensureDraft($report);
        $photos = $report->photos()->get();
        $report->delete();
        $this->files->delete($photos);
    }

    public function addPhoto(HandoverReport $report, UploadedFile $file, ?string $itemId, User $uploader): HandoverPhoto
    {
        return $this->files->store($file, "organizations/{$report->organization_id}/handovers/{$report->id}", function (string $id, array $data) use ($report, $itemId, $uploader) {
            $locked = HandoverReport::query()->lockForUpdate()->findOrFail($report->id);
            $this->ensureDraft($locked);
            if ($itemId && ! $locked->items()->whereKey($itemId)->exists()) {
                throw ValidationException::withMessages(['item_id' => 'El elemento ya no está en el inventario.']);
            }
            if ($locked->photos()->count() >= self::MAX_PHOTOS) {
                throw ValidationException::withMessages(['photo' => 'Cada acta admite '.self::MAX_PHOTOS.' fotos como máximo.']);
            }
            $photo = new HandoverPhoto([
                ...$data,
                'handover_report_id' => $locked->id,
                'handover_item_id' => $itemId,
                'position' => (int) $locked->photos()->max('position') + 1,
                'uploaded_by' => $uploader->id,
            ]);
            $photo->id = $id;
            $photo->save();

            return $photo;
        });
    }

    public function removePhoto(HandoverReport $report, string $photoId): void
    {
        $this->ensureDraft($report);
        $photo = $report->photos()->findOrFail($photoId);
        $photo->delete();
        $this->files->delete([$photo]);
    }

    /** En una renovación no hay entrega nueva: vale la del contrato original. */
    public function entryOf(Lease $lease): ?HandoverReport
    {
        $seen = [];
        for ($current = $lease; $current && ! isset($seen[$current->id]); $current = Lease::query()->find($current->previous_lease_id)) {
            $seen[$current->id] = true;
            $entry = $current->handoverReports()->where('type', 'check_in')->first();
            if ($entry || ! $current->previous_lease_id) {
                return $entry;
            }
        }

        return null;
    }

    /** La salida puede estar en el contrato o en cualquiera de sus renovaciones. */
    private function hasExit(Lease $lease): bool
    {
        $ids = $next = [$lease->id];
        while ($next = Lease::query()->whereIn('previous_lease_id', $next)->whereNotIn('id', $ids)->pluck('id')->all()) {
            $ids = [...$ids, ...$next];
        }

        return HandoverReport::query()->whereIn('lease_id', $ids)->where('type', 'check_out')->exists();
    }

    private function lastOf(Lease $lease): ?HandoverReport
    {
        return HandoverReport::query()
            ->whereHas('lease', fn (Builder $query) => $query->where('property_id', $lease->property_id))
            ->where('status', 'final')
            ->orderByDesc('occurred_on')->orderByDesc('finalized_at')->first();
    }

    private function ensureDraft(HandoverReport $report): void
    {
        abort_unless($report->status === 'draft', 422, 'El acta está cerrada. Reábrela para modificarla.');
    }
}
