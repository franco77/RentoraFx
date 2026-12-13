<?php

namespace App\Models;

use App\Services\ContractTemplateResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lease extends BaseModel
{
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'billing_starts_on' => 'date', 'original_end_date' => 'date', 'terminated_on' => 'date', 'signed_at' => 'datetime', 'terms' => 'array', 'contract_snapshot' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (Lease $lease) {
            if ($lease->status === 'active' && $lease->isDirty('status')) {
                $lease->contract_snapshot = ContractTemplateResolver::current($lease);
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function taxProfile(): BelongsTo
    {
        return $this->belongsTo(TaxProfile::class);
    }

    public function depositMovements(): HasMany
    {
        return $this->hasMany(DepositMovement::class);
    }

    public function guarantors(): HasMany
    {
        return $this->hasMany(LeaseGuarantor::class)->orderBy('position');
    }

    public function handoverReports(): HasMany
    {
        return $this->hasMany(HandoverReport::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function rentAdjustments(): HasMany
    {
        return $this->hasMany(RentAdjustment::class);
    }

    /** Renta mensual vigente en una fecha, según las actualizaciones registradas. */
    public function rentFor(CarbonInterface $date): int
    {
        $adjustments = $this->rentAdjustments()->orderBy('effective_from')->get();
        $current = $adjustments->last(fn (RentAdjustment $item) => $item->effective_from->toDateString() <= $date->toDateString());

        return (int) ($current?->new_rent_minor ?? $adjustments->first()?->previous_rent_minor ?? $this->monthly_rent_minor);
    }

    /** Mantiene monthly_rent_minor igual a la renta vigente hoy. */
    public function syncCurrentRent(?RentAdjustment $removed = null): void
    {
        $rent = $removed && ! $this->rentAdjustments()->exists()
            ? $removed->previous_rent_minor
            : $this->rentFor($this->organization->localToday());
        if ((int) $this->monthly_rent_minor !== $rent) {
            $this->update(['monthly_rent_minor' => $rent]);
        }
    }
}
