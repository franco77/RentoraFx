<?php

namespace App\Services;

use App\Models\Lease;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeaseExpiryReminderPlanner
{
    /**
     * Queues lease-expiration reminders for the owner and tenant of each active lease.
     * The notification key makes repeated daily executions safe.
     */
    public function queueExpiryReminders(Carbon|string|null $date = null): int
    {
        $runDate = Carbon::parse($date ?? now())->startOfDay();
        $queued = 0;

        foreach (Organization::query()->pluck('id') as $organizationId) {
            $settings = $this->settings($organizationId);
            $notificationSettings = $settings['notifications'] ?? [];
            if (($notificationSettings['lease_expiry_enabled'] ?? true) !== true) {
                continue;
            }

            $days = max(0, (int) ($notificationSettings['lease_expiry_notice_days'] ?? 30));
            $monthlyLimit = max(0, (int) ($notificationSettings['monthly_limit'] ?? 500));
            $channels = $this->channels($notificationSettings);
            if ($channels === [] || $monthlyLimit === 0) {
                continue;
            }

            $remaining = max(0, $monthlyLimit - Notification::query()
                ->where('organization_id', $organizationId)
                ->whereBetween('created_at', [$runDate->copy()->startOfMonth(), $runDate->copy()->endOfMonth()])
                ->count());
            if ($remaining === 0) {
                continue;
            }

            $leases = Lease::query()
                ->with([
                    'tenant:id,name,email,phone',
                    'property:id,name,code,owner_id',
                    'property.owner:id,name,email,phone',
                ])
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->whereDate('end_date', $runDate->copy()->addDays($days))
                ->get();

            $organizationQueued = 0;
            foreach ($leases as $lease) {
                foreach (collect([$lease->tenant, $lease->property->owner])->filter()->unique('id') as $recipient) {
                    foreach ($channels as $channel) {
                        if ($remaining === 0 || ($channel === 'whatsapp' && blank($recipient->phone))) {
                            continue;
                        }

                        $key = "lease-expiry:{$lease->id}:{$lease->end_date->toDateString()}:{$recipient->id}";
                        $inserted = DB::table('notifications')->insertOrIgnore([
                            'id' => (string) Str::uuid(),
                            'organization_id' => $organizationId,
                            'user_id' => $recipient->id,
                            'channel' => $channel,
                            'template_id' => null,
                            'payload' => json_encode($this->payload($lease, $recipient->name, $channel, $settings, $days)),
                            'status' => 'queued',
                            'scheduled_at' => $runDate,
                            'deduplication_key' => $key,
                            'created_at' => now(),
                        ]);
                        if ($inserted) {
                            $queued++;
                            $organizationQueued++;
                            $remaining--;
                        }
                    }
                }
            }

            if ($organizationQueued > 0) {
                DB::table('audit_logs')->insert([
                    'id' => (string) Str::uuid(),
                    'organization_id' => $organizationId,
                    'actor_id' => null,
                    'action' => 'notification.lease_expiry_queued',
                    'entity_type' => 'notification',
                    'entity_id' => null,
                    'before_data' => null,
                    'after_data' => json_encode(['count' => $organizationQueued, 'as_of' => $runDate->toDateString()]),
                    'correlation_id' => (string) Str::uuid(),
                    'created_at' => now(),
                ]);
            }
        }

        return $queued;
    }

    private function settings(string $organizationId): array
    {
        return SystemSetting::query()
            ->where('organization_id', $organizationId)
            ->whereIn('key', ['notifications', 'templates'])
            ->get()
            ->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value])
            ->all();
    }

    private function channels(array $settings): array
    {
        return array_values(array_filter([
            ($settings['email_enabled'] ?? true) ? 'email' : null,
            ($settings['whatsapp_enabled'] ?? false) ? 'whatsapp' : null,
        ]));
    }

    private function payload(Lease $lease, string $recipient, string $channel, array $settings, int $days): array
    {
        $templates = $settings['templates'] ?? [];
        $variables = [
            '{{destinatario}}' => $recipient,
            '{{inquilino}}' => $lease->tenant->name,
            '{{propiedad}}' => $lease->property->name,
            '{{fecha_vencimiento}}' => $lease->end_date->locale('es')->translatedFormat('d \d\e F \d\e Y'),
            '{{dias_restantes}}' => (string) $days,
        ];
        $body = $channel === 'whatsapp'
            ? ($templates['lease_expiry_whatsapp'] ?? 'Hola {{destinatario}}, el contrato de {{propiedad}} vence el {{fecha_vencimiento}}.')
            : ($templates['lease_expiry_email'] ?? 'Hola {{destinatario}}, el contrato de {{propiedad}} vence el {{fecha_vencimiento}}. Quedan {{dias_restantes}} días para gestionarlo.');

        return [
            'event' => 'lease_expiry_reminder',
            'lease_id' => $lease->id,
            'property_code' => $lease->property->code,
            'subject' => strtr($templates['lease_expiry_subject'] ?? 'Contrato próximo a vencer', $variables),
            'body' => strtr($body, $variables),
            'due_at' => $lease->end_date->toDateString(),
        ];
    }
}
