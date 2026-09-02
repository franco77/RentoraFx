<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantProfile extends BaseModel
{
    protected $hidden = ['document_number_encrypted'];

    protected function casts(): array
    {
        return ['emergency_contact' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
