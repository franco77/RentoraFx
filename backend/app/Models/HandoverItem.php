<?php

namespace App\Models;

class HandoverItem extends BaseModel
{
    public const CONDITIONS = ['new' => 'Nuevo', 'good' => 'Bueno', 'fair' => 'Con desgaste', 'damaged' => 'Dañado', 'missing' => 'Falta'];

    protected $visible = ['id', 'area', 'name', 'quantity', 'condition', 'notes', 'initial'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'initial' => 'array'];
    }
}
