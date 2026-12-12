<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepositMovement extends BaseModel
{
    /** Movimientos que aumentan el depósito retenido; el resto lo reduce. */
    public const INCOMING = ['received', 'transfer_in'];

    protected function casts(): array
    {
        return ['occurred_at' => 'date', 'voided_at' => 'datetime', 'amount_minor' => 'integer'];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function signedAmount(): int
    {
        return in_array($this->type, self::INCOMING, true) ? $this->amount_minor : -$this->amount_minor;
    }
}
