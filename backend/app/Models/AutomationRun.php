<?php

namespace App\Models;

class AutomationRun extends BaseModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
