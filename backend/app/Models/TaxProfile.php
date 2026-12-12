<?php

namespace App\Models;

class TaxProfile extends BaseModel
{
    protected $visible = ['id', 'name', 'components', 'legal_note', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['components' => 'array', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }
}
