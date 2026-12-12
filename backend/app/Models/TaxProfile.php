<?php

namespace App\Models;

class TaxProfile extends BaseModel
{
    protected $visible = ['id', 'name', 'components', 'legal_note', 'exemption_code', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['components' => 'array', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** Motivo por el que una línea sin impuestos no los lleva. Se guarda en ella al emitirla. */
    public function exemption(): ?array
    {
        return collect($this->components)->contains('kind', 'added')
            ? null
            : ['code' => $this->exemption_code ?: 'E', 'reason' => $this->legal_note];
    }
}
