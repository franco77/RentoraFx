<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'organization' => $user->organization,
            'settings' => SystemSetting::query()->where('organization_id', $user->organization_id)
                ->get()->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => $setting->value]),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureManager($user);
        $data = $request->validate([
            'organization.name' => ['required', 'string', 'max:160'],
            'organization.country' => ['required', 'string', 'size:2'],
            'organization.currency' => ['required', 'string', 'size:3'],
            'organization.timezone' => ['required', 'string', 'max:80'],
            'organization.phone' => ['nullable', 'string', 'max:40'],
            'organization.address' => ['nullable', 'string', 'max:2000'],
            'settings' => ['nullable', 'array'],
            'settings.tax' => ['nullable', 'array'],
            'settings.tax.name' => ['nullable', 'string', 'max:40'],
            'settings.tax.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.tax.receipt_format' => ['nullable', 'string', 'max:80'],
            'settings.appearance' => ['nullable', 'array'],
            'settings.appearance.accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'settings.appearance.logo_data_url' => ['nullable', 'string', 'max:3000000'],
            'settings.appearance.theme' => ['nullable', Rule::in(['light', 'dark', 'system'])],
            'settings.documents' => ['nullable', 'array'],
            'settings.documents.contract_format' => ['nullable', Rule::in(['professional', 'compact'])],
            'settings.documents.footer_text' => ['nullable', 'string', 'max:160'],
            'settings.payments' => ['nullable', 'array'],
            'settings.payments.methods' => ['nullable', 'array', 'min:1'],
            'settings.payments.methods.*' => [Rule::in(['bank_transfer', 'card', 'direct_debit', 'cash'])],
            'settings.payments.automatic_payments' => ['nullable', 'boolean'],
            'settings.payments.due_reminders' => ['nullable', 'boolean'],
            'settings.notifications' => ['nullable', 'array'],
            'settings.notifications.email_enabled' => ['nullable', 'boolean'],
            'settings.notifications.whatsapp_enabled' => ['nullable', 'boolean'],
            'settings.notifications.monthly_limit' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'settings.notifications.overdue_notice_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'settings.notifications.lease_expiry_enabled' => ['nullable', 'boolean'],
            'settings.notifications.lease_expiry_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'settings.templates' => ['nullable', 'array'],
            'settings.templates.rent_reminder_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.rent_reminder_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.rent_reminder_whatsapp' => ['nullable', 'string', 'max:1600'],
            'settings.templates.lease_expiry_subject' => ['nullable', 'string', 'max:160'],
            'settings.templates.lease_expiry_email' => ['nullable', 'string', 'max:4000'],
            'settings.templates.lease_expiry_whatsapp' => ['nullable', 'string', 'max:1600'],
        ]);

        DB::transaction(function () use ($request, $user, $data) {
            $before = $user->organization->toArray();
            $user->organization->update($data['organization']);
            foreach ($data['settings'] ?? [] as $key => $value) {
                $setting = SystemSetting::query()->firstOrNew([
                    'organization_id' => $user->organization_id,
                    'key' => $key,
                ]);
                $setting->value = $value;
                if ($setting->exists) {
                    $setting->version++;
                }
                $setting->save();
            }
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $user->organization_id,
                'actor_id' => $user->id, 'action' => 'settings.updated', 'entity_type' => 'organization',
                'entity_id' => $user->organization_id, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
                'before_data' => json_encode($before), 'after_data' => json_encode($data),
                'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
            ]);
        });
        $user->organization->refresh();

        return $this->show($request);
    }

    private function ensureManager(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'owner'], true), 403, 'No tienes permisos para modificar la configuración global.');
    }
}
