<?php

namespace App\Models;

/** Dinero entregado al propietario por la liquidación de un mes. */
class OwnerPayout extends BaseModel
{
    protected $visible = ['id', 'month', 'amount_minor', 'currency', 'paid_at', 'method', 'reference', 'notes', 'voided_at'];

    protected function casts(): array
    {
        return ['month' => 'date', 'paid_at' => 'date', 'voided_at' => 'datetime', 'amount_minor' => 'integer'];
    }
}
