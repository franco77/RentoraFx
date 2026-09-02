<?php

namespace App\Models;

class SystemSetting extends BaseModel
{
    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
