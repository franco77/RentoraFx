<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\URL;

trait HasSignedPhotoUrls
{
    abstract protected function photoRoute(): string;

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
        return url(URL::temporarySignedRoute($this->photoRoute(), now()->startOfHour()->addHours(3), ['photo' => $this->id, 'size' => $size], false));
    }
}
