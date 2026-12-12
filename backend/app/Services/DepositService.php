<?php

namespace App\Services;

use App\Models\DepositMovement;
use App\Models\Lease;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Los métodos que escriben deben ejecutarse con el contrato bloqueado. */
class DepositService
{
    public function summary(Lease $lease): array
    {
        $movements = $lease->depositMovements()->whereNull('voided_at')->get();
        $incoming = $movements->whereIn('type', DepositMovement::INCOMING)->sum('amount_minor');

        return [
            'agreed_minor' => (int) $lease->deposit_minor,
            'received_minor' => (int) $incoming,
            'pending_minor' => max(0, (int) $lease->deposit_minor - (int) $incoming),
            'deducted_minor' => (int) $movements->where('type', 'deduction')->sum('amount_minor'),
            'returned_minor' => (int) $movements->where('type', 'returned')->sum('amount_minor'),
            'held_minor' => (int) $movements->sum(fn (DepositMovement $movement) => $movement->signedAmount()),
        ];
    }

    public function record(Lease $lease, User $actor, array $data): DepositMovement
    {
        $summary = $this->summary($lease);
        if ($data['type'] === 'received' && $data['amount_minor'] > $summary['pending_minor']) {
            throw new HttpException(422, 'El importe supera el depósito pendiente de cobrar según el contrato.');
        }
        if ($data['type'] !== 'received' && $data['amount_minor'] > $summary['held_minor']) {
            throw new HttpException(422, 'El importe supera el depósito que tienes retenido.');
        }

        return $this->create($lease, $actor, $data);
    }

    public function void(Lease $lease, DepositMovement $movement, User $actor): void
    {
        if ($movement->voided_at) {
            throw new HttpException(422, 'Este movimiento ya está anulado.');
        }
        if (in_array($movement->type, ['transfer_in', 'transfer_out'], true)) {
            throw new HttpException(422, 'Los traspasos entre contratos no se pueden anular.');
        }
        if ($this->summary($lease)['held_minor'] - $movement->signedAmount() < 0) {
            throw new HttpException(422, 'Anula antes las deducciones y devoluciones que dependen de este cobro.');
        }
        $movement->update(['voided_at' => now(), 'voided_by' => $actor->id]);
    }

    /** Pasa a la renovación el depósito que sigue retenido en el contrato anterior. */
    public function transfer(Lease $from, Lease $to, User $actor): int
    {
        $held = $this->summary($from)['held_minor'];
        if ($held > 0) {
            $common = ['amount_minor' => $held, 'occurred_at' => today()->toDateString()];
            $this->create($from, $actor, [...$common, 'type' => 'transfer_out', 'notes' => "Traspaso al contrato {$to->code}"]);
            $this->create($to, $actor, [...$common, 'type' => 'transfer_in', 'notes' => "Traspaso desde el contrato {$from->code}"]);
        }

        return $held;
    }

    private function create(Lease $lease, User $actor, array $data): DepositMovement
    {
        return DepositMovement::create([
            ...$data,
            'organization_id' => $lease->organization_id,
            'lease_id' => $lease->id,
            'currency' => $lease->currency,
            'created_by' => $actor->id,
        ]);
    }
}
