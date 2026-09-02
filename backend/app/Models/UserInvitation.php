<?php

namespace App\Models;

class UserInvitation extends BaseModel
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }
}
