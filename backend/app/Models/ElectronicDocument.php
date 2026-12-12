<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Factura o nota de crédito electrónica. Lo emitido no se edita: se rectifica con otro documento. */
class ElectronicDocument extends BaseModel
{
    /** Columnas de los listados: sin el contenido ni el XML, que habría que descifrar. */
    public const SUMMARY = ['id', 'organization_id', 'invoice_id', 'related_document_id', 'type', 'code', 'issued_at', 'reason', 'currency', 'subtotal_minor', 'tax_minor', 'withheld_minor', 'total_minor', 'format', 'revision', 'status', 'attempts', 'sent_at', 'resolved_at', 'provider_reference', 'official_id', 'verification_url', 'message', 'created_at'];

    /** Los importes y el resultado se pueden consultar; el contenido se descarga aparte. */
    protected $hidden = ['organization_id', 'payload', 'xml', 'xml_hash', 'next_attempt_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date', 'payload' => 'encrypted:array', 'xml' => 'encrypted',
            'next_attempt_at' => 'datetime', 'sent_at' => 'datetime', 'resolved_at' => 'datetime',
            'subtotal_minor' => 'integer', 'tax_minor' => 'integer', 'withheld_minor' => 'integer', 'total_minor' => 'integer',
            'revision' => 'integer', 'attempts' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_document_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'related_document_id');
    }

    /** Un inquilino solo recibe documentos ya válidos. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query
            ->where('organization_id', $user->organization_id)
            ->when($user->role === 'owner', fn (Builder $query) => $query->whereHas('invoice.lease.property', fn (Builder $property) => $property->withTrashed()->where('owner_id', $user->id)))
            ->when($user->role === 'tenant', fn (Builder $query) => $query->whereIn('status', ['issued', 'accepted'])
                ->whereHas('invoice.lease', fn (Builder $lease) => $lease->where('tenant_id', $user->id)));
    }
}
