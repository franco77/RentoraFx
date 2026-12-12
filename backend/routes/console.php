<?php

use App\Models\User;
use App\Services\AutomationRunMonitor;
use App\Services\ElectronicInvoicing\DocumentSender;
use App\Services\NotificationDispatcher;
use App\Services\RentalBillingProcessor;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('rentora:process-rents {--date= : Fecha de proceso (YYYY-MM-DD)}', function (RentalBillingProcessor $processor, AutomationRunMonitor $automationRunMonitor) {
    $result = $automationRunMonitor->record('rent_processing', fn (): array => $processor->process($this->option('date')));
    $this->line("Avisos de contratos próximos a vencer: {$result['lease_expiries']}");
    $this->info("Contratos procesados: {$result['leases']} · Recibos generados: {$result['generated']} · Recibos atrasados: {$result['overdue']} · Recargos por mora: {$result['late_fees']} · Contratos cerrados: {$result['closed']} · Facturas electrónicas: {$result['electronic_documents']} · Recordatorios en cola: {$result['reminders']}");
})->purpose('Genera rentas pendientes y actualiza recibos vencidos');

Artisan::command('rentora:dispatch-notifications', function (NotificationDispatcher $dispatcher, AutomationRunMonitor $automationRunMonitor) {
    $result = $automationRunMonitor->record('notification_dispatch', fn (): array => $dispatcher->dispatchDue());
    $this->info("Email enviados: {$result['sent']} · Fallidos: {$result['failed']} · WhatsApp en espera: {$result['deferred']}");
})->purpose('Envía los recordatorios pendientes por email y WhatsApp');

Artisan::command('rentora:send-electronic-documents', function (DocumentSender $sender, AutomationRunMonitor $automationRunMonitor) {
    $result = $automationRunMonitor->record('electronic_invoicing', fn (): array => $sender->sendDue());
    $this->info("Documentos entregados: {$result['sent']} · Pendientes o con errores: {$result['failed']}");
})->purpose('Envía las facturas electrónicas en cola al proveedor de cada organización');

Artisan::command('rentora:reset-two-factor {email : Correo de la cuenta}', function (TwoFactorAuthenticator $twoFactor) {
    $accounts = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($this->argument('email'))])->whereNotNull('two_factor_confirmed_at')->get();
    if ($accounts->isEmpty()) {
        $this->error('No hay ninguna cuenta con ese correo y la verificación en dos pasos activa.');

        return 1;
    }
    foreach ($accounts as $account) {
        if ($this->confirm("¿Quitar la verificación en dos pasos de {$account->name} ({$account->role})?")) {
            $twoFactor->disable($account);
            $account->revokeSessions();
            $this->info('Verificación quitada. Sus sesiones abiertas se han cerrado.');
        }
    }

    return 0;
})->purpose('Quita la verificación en dos pasos a quien perdió el móvil y los códigos de recuperación');

Schedule::command('rentora:process-rents')->dailyAt('01:10')->withoutOverlapping();
Schedule::command('rentora:dispatch-notifications')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('rentora:send-electronic-documents')->everyFiveMinutes()->withoutOverlapping();
