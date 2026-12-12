<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends BaseModel
{
    use HasFactory;

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function localToday(): Carbon
    {
        return Carbon::parse(now($this->timezone)->toDateString());
    }

    /** Interpreta una fecha en la zona de la organización. Sin hora, usa el mediodía para no cambiar de día. */
    public function momentFrom(string $value): Carbon
    {
        $moment = Carbon::parse($value, $this->timezone);

        return (strlen($value) === 10 ? $moment->setTime(12, 0) : $moment)->utc();
    }
}
