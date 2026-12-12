<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentAdjustment extends BaseModel
{
    protected function casts(): array
    {
        return ['effective_from' => 'date', 'previous_rent_minor' => 'integer', 'new_rent_minor' => 'integer'];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }
}
