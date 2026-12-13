<?php

namespace App\Models;

use App\Models\Concerns\HasSignedPhotoUrls;

class HandoverPhoto extends BaseModel
{
    use HasSignedPhotoUrls;

    protected $visible = ['id', 'handover_item_id', 'url', 'thumbnail_url', 'width', 'height'];

    protected $appends = ['url', 'thumbnail_url'];

    protected function photoRoute(): string
    {
        return 'handover-photos.show';
    }
}
