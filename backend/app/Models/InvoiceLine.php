<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends BaseModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['unit_amount_minor' => 'integer', 'total_minor' => 'integer', 'metadata' => 'array', 'taxes' => 'array'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
