<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Acta de entrega o de devolución del inmueble, con su inventario. */
class HandoverReport extends BaseModel
{
    protected $hidden = ['organization_id', 'created_by', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'readings' => 'array', 'finalized_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(HandoverItem::class)->orderBy('position');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(HandoverPhoto::class)->orderBy('position');
    }
}
