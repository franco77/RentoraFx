<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class NotificationDispatcher
{
    public function __construct(private readonly CommunicationChannelSettings $communicationSettings)
    {
    }

    public function dispatchDue(): array
    {
        $sent = 0;
        $failed = 0;
        $deferred = 0;

        Notification::query()->where('status', 'queued')->where('scheduled_at', '<=', now())
            ->with('user:id,email,name,phone')->orderBy('scheduled_at')->each(function (Notification $notification) use (&$sent, &$failed, &$deferred) {
                if ($notification->channel === 'whatsapp') {
                    try {
                        $reference = $this->sendWhatsapp($notification);
                        if ($reference === null) {
                            $deferred++;

                            return;
                        }
                        $notification->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null, 'provider_reference' => $reference]);
                        $sent++;
                    } catch (\Throwable) {
                        $notification->update(['status' => 'failed', 'failed_at' => now()]);
                        $failed++;
                    }

                    return;
                }
                try {
                    $this->sendEmail($notification);
                    $notification->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null]);
                    $sent++;
                } catch (\Throwable) {
                    $notification->update(['status' => 'failed', 'failed_at' => now()]);
                    $failed++;
                }
            });

        return compact('sent', 'failed', 'deferred');
    }

    public function dispatch(Notification $notification): string
    {
        if ($notification->status !== 'queued') {
            return 'deferred';
        }

        $notification->loadMissing('user:id,email,name,phone');
        if ($notification->channel === 'whatsapp') {
            try {
                $reference = $this->sendWhatsapp($notification);
                if ($reference === null) {
                    return 'deferred';
                }
                $notification->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null, 'provider_reference' => $reference]);

                return 'sent';
            } catch (\Throwable) {
                $notification->update(['status' => 'failed', 'failed_at' => now()]);

                return 'failed';
            }
        }

        if (blank($notification->user->email)) {
            return 'deferred';
        }

        try {
            $this->sendEmail($notification);
            $notification->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null]);

            return 'sent';
        } catch (\Throwable) {
            $notification->update(['status' => 'failed', 'failed_at' => now()]);

            return 'failed';
        }
    }

    private function sendEmail(Notification $notification): void
    {
        $settings = $this->communicationSettings->email($notification->organization_id);
        $payload = $notification->payload ?? [];
        $send = function ($message) use ($notification, $payload, $settings): void {
            $message->to($notification->user->email, $notification->user->name)
                ->subject($payload['subject'] ?? 'Notificación Rentora');
            if (filled($settings['from_address'])) {
                $message->from($settings['from_address'], $settings['from_name'] ?: null);
            }
        };

        if (! $settings['dynamic']) {
            Mail::raw($payload['body'] ?? 'Tienes una notificación pendiente en Rentora.', $send);

            return;
        }

        config(['mail.mailers.rentora_dynamic_smtp' => [
            'transport' => 'smtp',
            'host' => $settings['host'],
            'port' => $settings['port'],
            'encryption' => $settings['encryption'] === 'none' ? null : $settings['encryption'],
            'username' => $settings['username'],
            'password' => $settings['password'],
            'timeout' => null,
            'local_domain' => null,
        ]]);
        Mail::mailer('rentora_dynamic_smtp')->raw($payload['body'] ?? 'Tienes una notificación pendiente en Rentora.', $send);
    }

    private function sendWhatsapp(Notification $notification): ?string
    {
        $settings = $this->communicationSettings->whatsapp($notification->organization_id);
        $token = $settings['access_token'];
        $phoneNumberId = $settings['phone_number_id'];
        if (blank($token) || blank($phoneNumberId) || blank($notification->user->phone)) {
            return null;
        }

        $version = $settings['api_version'];
        $endpoint = $settings['api_url'] ?: "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";
        $payload = $notification->payload ?? [];
        $message = [
            'messaging_product' => 'whatsapp',
            'to' => preg_replace('/\D+/', '', $notification->user->phone),
        ];
        $template = $this->whatsappTemplate($payload, $settings);
        if ($template !== null) {
            $message['type'] = 'template';
            $message['template'] = $template;
        } else {
            $message['type'] = 'text';
            $message['text'] = [
                'preview_url' => false,
                'body' => $payload['body'] ?? 'Tienes una notificacion pendiente en Rentora.',
            ];
        }
        $response = Http::timeout(15)->acceptJson()->withToken($token)->post($endpoint, $message);
        $response->throw();

        return (string) (data_get($response->json(), 'messages.0.id') ?? 'whatsapp:'.now()->format('YmdHis'));
    }

    private function whatsappTemplate(array $payload, array $settings): ?array
    {
        if (! ($settings['use_templates'] ?? false)) {
            return null;
        }

        $templateName = match ($payload['event'] ?? null) {
            'rent_due_reminder' => $settings['due_template_name'] ?? null,
            'rent_overdue_reminder' => $settings['overdue_template_name'] ?? null,
            default => null,
        };
        if (blank($templateName)) {
            return null;
        }

        $values = [
            'inquilino' => $payload['tenant_name'] ?? '',
            'propiedad' => $payload['property_name'] ?? $payload['property_code'] ?? '',
            'importe' => $payload['amount_label'] ?? '',
            'fecha_vencimiento' => $payload['due_date_label'] ?? $payload['due_at'] ?? '',
            'dias_atraso' => (string) ($payload['days_overdue'] ?? $payload['days_offset'] ?? 0),
        ];
        $parameters = collect($settings['template_parameters'] ?? [])
            ->filter(fn ($parameter) => array_key_exists($parameter, $values))
            ->map(fn ($parameter) => ['type' => 'text', 'text' => (string) $values[$parameter]])
            ->values()
            ->all();
        $template = [
            'name' => $templateName,
            'language' => ['code' => $settings['template_language'] ?? 'es'],
        ];
        if ($parameters !== []) {
            $template['components'] = [['type' => 'body', 'parameters' => $parameters]];
        }

        return $template;
    }
}
