<?php

namespace App\Services;

class NotificationChannelStatus
{
    public function __construct(private readonly CommunicationChannelSettings $communicationSettings)
    {
    }

    public function all(string $organizationId): array
    {
        $email = $this->communicationSettings->email($organizationId);
        $whatsapp = $this->communicationSettings->whatsapp($organizationId);
        $emailReady = filled($email['host']) && filled($email['from_address']);
        $whatsappReady = filled($whatsapp['access_token']) && filled($whatsapp['phone_number_id']);

        return [
            'email' => [
                'ready' => $emailReady,
                'message' => $emailReady
                    ? ($email['dynamic'] ? 'SMTP configurado para esta organización.' : "Canal {$email['mailer']} listo para enviar.")
                    : 'Configura SMTP para enviar avisos reales.',
            ],
            'whatsapp' => [
                'ready' => $whatsappReady,
                'message' => $whatsappReady
                    ? ($whatsapp['dynamic'] ? 'WhatsApp Cloud API configurada para esta organización.' : 'WhatsApp Cloud API está lista para enviar.')
                    : 'Añade las credenciales de WhatsApp Cloud API para activar este canal.',
            ],
        ];
    }

    public function isReady(string $organizationId, string $channel): bool
    {
        return (bool) data_get($this->all($organizationId), "{$channel}.ready", false);
    }
}
