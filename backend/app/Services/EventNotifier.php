<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Pone en cola avisos puntuales (incidencias, pagos, cambios de contrato).
 * Solo usa correo: WhatsApp exige plantillas aprobadas para iniciar conversaciones.
 */
class EventNotifier
{
    /** Propietario del inmueble y administradores activos. */
    public function managersOf(Property $property): Collection
    {
        return User::query()
            ->where('organization_id', $property->organization_id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->where('role', 'admin')->orWhere('id', $property->owner_id))
            ->get();
    }

    public function notify(iterable $recipients, Property $property, string $event, string $subject, string $body, ?User $actor = null): void
    {
        $settings = SystemSetting::query()
            ->where('organization_id', $property->organization_id)->where('key', 'notifications')->value('value') ?? [];
        if (($settings['email_enabled'] ?? true) !== true) {
            return;
        }
        $remaining = max(0, (int) ($settings['monthly_limit'] ?? 500)) - Notification::query()
            ->where('organization_id', $property->organization_id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        foreach (collect($recipients)->filter()->unique('id') as $recipient) {
            if ($remaining < 1) {
                return;
            }
            if ($recipient->id === $actor?->id || blank($recipient->email)) {
                continue;
            }
            Notification::create([
                'organization_id' => $property->organization_id,
                'user_id' => $recipient->id,
                'channel' => 'email',
                'payload' => [
                    'event' => $event,
                    'subject' => $subject,
                    'body' => "Hola {$recipient->name},\n\n{$body}",
                    'property_code' => $property->code,
                    'property_name' => $property->name,
                ],
                'status' => 'queued',
                'scheduled_at' => now(),
                'deduplication_key' => "{$event}:".Str::uuid(),
            ]);
            $remaining--;
        }
    }

    public static function money(int $minor, string $currency): string
    {
        return number_format($minor / 100, 2, ',', '.').' '.strtoupper($currency);
    }
}
