<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\Mail;

class NotificationDispatcher
{
    public function dispatchDue(): array
    {
        $sent = 0;
        $failed = 0;
        $deferred = 0;

        Notification::query()->where('status', 'queued')->where('scheduled_at', '<=', now())
            ->with('user:id,email,name')->orderBy('scheduled_at')->each(function (Notification $notification) use (&$sent, &$failed, &$deferred) {
                if ($notification->channel !== 'email') {
                    $deferred++;

                    return;
                }
                try {
                    $payload = $notification->payload ?? [];
                    Mail::raw($payload['body'] ?? 'Tienes una notificación pendiente en Rentora.', function ($message) use ($notification, $payload) {
                        $message->to($notification->user->email, $notification->user->name)
                            ->subject($payload['subject'] ?? 'Notificación Rentora');
                    });
                    $notification->update(['status' => 'sent', 'sent_at' => now(), 'failed_at' => null]);
                    $sent++;
                } catch (\Throwable) {
                    $notification->update(['status' => 'failed', 'failed_at' => now()]);
                    $failed++;
                }
            });

        return compact('sent', 'failed', 'deferred');
    }
}
