<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RentReminderPlanner
{
    /**
     * Queues due-date reminders according to each organization's configuration.
     * Notification keys make this process safe to run repeatedly.
     */
    public function queueDueReminders(Carbon|string|null $date = null): int
    {
        $runDate = Carbon::parse($date ?? now())->startOfDay();
        $queued = 0;

        foreach (Organization::query()->pluck('id') as $organizationId) {
            $settings = $this->settings($organizationId);
            if (($settings['payments']['due_reminders'] ?? true) !== true) {
                continue;
            }

            $notificationSettings = $settings['notifications'] ?? [];
            $dueReminderDays = max(0, (int) ($notificationSettings['overdue_notice_days'] ?? 3));
            $overdueNoticeDays = max(1, (int) ($notificationSettings['rent_overdue_reminder_days'] ?? 3));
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

            $invoices = Invoice::query()
                ->with(['lease.tenant:id,name,email,phone', 'lease.property:id,name,code'])
                ->where('organization_id', $organizationId)
                ->where('status', 'pending')
                ->where('balance_minor', '>', 0)
                ->whereDate('due_at', $runDate->copy()->addDays($dueReminderDays))
                ->get();

            $organizationQueued = 0;
            foreach ($invoices as $invoice) {
                foreach ($channels as $channel) {
                    if ($remaining === 0 || ($channel === 'email' && blank($invoice->lease->tenant->email)) || ($channel === 'whatsapp' && blank($invoice->lease->tenant->phone))) {
                        continue;
                    }

                    $key = "rent-due:{$invoice->id}:{$invoice->due_at->toDateString()}";
                    $inserted = DB::table('notifications')->insertOrIgnore([
                        'id' => (string) Str::uuid(),
                        'organization_id' => $organizationId,
                        'user_id' => $invoice->lease->tenant_id,
                        'channel' => $channel,
                        'template_id' => null,
                        'payload' => json_encode($this->payload($invoice, $channel, $settings)),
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

            $overdueInvoices = Invoice::query()
                ->with(['lease.tenant:id,name,email,phone', 'lease.property:id,name,code'])
                ->where('organization_id', $organizationId)
                ->where('status', 'overdue')
                ->where('balance_minor', '>', 0)
                ->whereDate('due_at', $runDate->copy()->subDays($overdueNoticeDays))
                ->get();
            foreach ($overdueInvoices as $invoice) {
                foreach ($channels as $channel) {
                    if ($remaining === 0 || ($channel === 'email' && blank($invoice->lease->tenant->email)) || ($channel === 'whatsapp' && blank($invoice->lease->tenant->phone))) {
                        continue;
                    }

                    $key = "rent-overdue:{$invoice->id}:{$invoice->due_at->toDateString()}:{$overdueNoticeDays}";
                    $inserted = DB::table('notifications')->insertOrIgnore([
                        'id' => (string) Str::uuid(),
                        'organization_id' => $organizationId,
                        'user_id' => $invoice->lease->tenant_id,
                        'channel' => $channel,
                        'template_id' => null,
                        'payload' => json_encode($this->payload($invoice, $channel, $settings, 'overdue', $overdueNoticeDays)),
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

            if ($organizationQueued > 0) {
                DB::table('audit_logs')->insert([
                    'id' => (string) Str::uuid(),
                    'organization_id' => $organizationId,
                    'actor_id' => null,
                    'action' => 'notification.reminders_queued',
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
            ->whereIn('key', ['payments', 'notifications', 'templates'])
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

    private function payload(Invoice $invoice, string $channel, array $settings, string $stage = 'due', int $days = 0): array
    {
        $tenant = $invoice->lease->tenant;
        $property = $invoice->lease->property;
        $templates = $settings['templates'] ?? [];
        $variables = [
            '{{inquilino}}' => $tenant->name,
            '{{importe}}' => Money::format((int) $invoice->balance_minor, $invoice->currency),
            '{{propiedad}}' => $property->name,
            '{{fecha_vencimiento}}' => $invoice->due_at->locale('es')->translatedFormat('d \d\e F \d\e Y'),
            '{{dias_atraso}}' => (string) $days,
        ];
        $isOverdue = $stage === 'overdue';
        $body = $isOverdue
            ? ($channel === 'whatsapp'
                ? ($templates['rent_overdue_whatsapp'] ?? 'Hola {{inquilino}}, tienes una renta pendiente de {{importe}} desde el {{fecha_vencimiento}}.')
                : ($templates['rent_overdue_email'] ?? 'Hola {{inquilino}}, tu renta de {{importe}} permanece pendiente desde el {{fecha_vencimiento}}.'))
            : ($channel === 'whatsapp'
                ? ($templates['rent_reminder_whatsapp'] ?? 'Hola {{inquilino}}, te recordamos que tu renta vence el {{fecha_vencimiento}}.')
                : ($templates['rent_reminder_email'] ?? 'Hola {{inquilino}}, tu renta de {{importe}} vence el {{fecha_vencimiento}}.'));

        return [
            'event' => $isOverdue ? 'rent_overdue_reminder' : 'rent_due_reminder',
            'reminder_stage' => $stage,
            'invoice_id' => $invoice->id,
            'lease_id' => $invoice->lease_id,
            'property_code' => $property->code,
            'tenant_name' => $tenant->name,
            'property_name' => $property->name,
            'amount_label' => $variables['{{importe}}'],
            'due_date_label' => $variables['{{fecha_vencimiento}}'],
            'days_overdue' => $days,
            'subject' => strtr($isOverdue ? ($templates['rent_overdue_subject'] ?? 'Renta pendiente de pago') : ($templates['rent_reminder_subject'] ?? 'Recordatorio de renta'), $variables),
            'body' => strtr($body, $variables),
            'due_at' => $invoice->due_at->toDateString(),
            'amount_minor' => $invoice->balance_minor,
            'currency' => $invoice->currency,
            'days_offset' => $days,
        ];
    }
}
