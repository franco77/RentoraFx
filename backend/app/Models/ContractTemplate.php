<?php

namespace App\Models;

class ContractTemplate extends BaseModel
{
    protected $visible = ['id', 'name', 'title', 'clauses', 'is_default'];

    protected function casts(): array
    {
        return ['clauses' => 'array', 'is_default' => 'boolean'];
    }
}
