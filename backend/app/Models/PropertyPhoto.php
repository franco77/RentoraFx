<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class PropertyPhoto extends BaseModel
{
    protected $visible = ['id', 'url', 'thumbnail_url', 'width', 'height'];

    protected $appends = ['url', 'thumbnail_url'];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function getUrlAttribute(): string
    {
        return $this->signedUrl('full');
    }

    public function getThumbnailUrlAttribute(): string
    {
        return $this->signedUrl('thumbnail');
    }

    /**
     * Enlace temporal, porque una etiqueta <img> no puede enviar el token. Caduca a una
     * hora en punto para que la dirección se repita y el navegador aproveche su caché.
     * La firma cubre solo la ruta: así funciona detrás de un proxy con HTTPS.
     */
    private function signedUrl(string $size): string
    {
        return url(URL::temporarySignedRoute('property-photos.show', now()->startOfHour()->addHours(3), ['photo' => $this->id, 'size' => $size], false));
    }
}
