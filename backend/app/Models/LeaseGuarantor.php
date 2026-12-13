<?php

namespace App\Models;

class LeaseGuarantor extends BaseModel
{
    protected $visible = ['name', 'document_number', 'email', 'phone', 'address'];

    protected function casts(): array
    {
        return ['document_number' => 'encrypted'];
    }
}
