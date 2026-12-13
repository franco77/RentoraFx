<?php

namespace App\Models;

use App\Models\Concerns\HasSignedPhotoUrls;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyPhoto extends BaseModel
{
    use HasSignedPhotoUrls;

    protected $visible = ['id', 'url', 'thumbnail_url', 'width', 'height'];

    protected $appends = ['url', 'thumbnail_url'];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    protected function photoRoute(): string
    {
        return 'property-photos.show';
    }
}
