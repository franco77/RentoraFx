<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    public function test_owner_cannot_see_or_take_over_tenants_of_another_owner(): void
    {
        $this->rental();
        $stranger = $this->user('owner');
        $this->as($stranger)->getJson('/api/v1/tenants')->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/v1/tenants/{$this->tenant->id}")->assertNotFound();
        $this->putJson("/api/v1/tenants/{$this->tenant->id}", $this->tenantData(['password' => 'ClaveNueva123']))->assertNotFound();
        $this->deleteJson("/api/v1/tenants/{$this->tenant->id}")->assertNotFound();

        // Tampoco puede ganar acceso creando un contrato con ese inquilino.
        $property = $this->property($stranger, 'VAL-001');
        $this->postJson('/api/v1/contracts', [
            'code' => 'CTR-X', 'property_id' => $property->id, 'tenant_id' => $this->tenant->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'monthly_rent_minor' => 1, 'billing_day' => 1, 'late_fee_type' => 'none', 'status' => 'draft',
        ])->assertNotFound();
    }

    public function test_owner_sees_tenants_they_created_before_signing_a_lease(): void
    {
        $this->rental();
        $this->as($this->owner)->postJson('/api/v1/tenants', $this->tenantData(['email' => 'nuevo@rentora.test', 'password' => 'ClaveNueva123']))->assertCreated();
        $this->getJson('/api/v1/tenants')->assertJsonPath('total', 2);
    }

    public function test_credentials_of_a_shared_tenant_are_only_changed_by_an_admin(): void
    {
        $this->rental();
        $second = $this->user('owner');
        $this->lease($this->property($second, 'VAL-001'), $this->tenant, 'CTR-002');
        $url = "/api/v1/tenants/{$this->tenant->id}";

        $response = $this->as($this->owner)->getJson($url)->assertOk();
        $this->assertStringNotContainsString('VAL-001', $response->content());
        $this->putJson($url, $this->tenantData(['phone' => '600']))->assertOk();
        $this->putJson($url, $this->tenantData(['password' => 'ClaveNueva123']))->assertForbidden();
        $this->putJson($url, $this->tenantData(['email' => 'otro@rentora.test']))->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->as($this->user('admin'))->putJson($url, $this->tenantData(['password' => 'ClaveNueva123']))->assertOk();
    }

    public function test_calendar_notifications_and_audit_only_show_the_owners_portfolio(): void
    {
        $this->travelTo('2026-06-02 10:00:00');
        $this->rental(['end_date' => '2026-06-29']);
        $this->invoice();
        $event = CalendarEvent::create([
            'organization_id' => $this->organization->id, 'property_id' => $this->property->id, 'created_by' => $this->user('admin')->id,
            'title' => 'Visita', 'starts_at' => '2026-06-10',
        ]);
        Notification::create([
            'organization_id' => $this->organization->id, 'user_id' => $this->tenant->id, 'channel' => 'email', 'status' => 'queued',
            'scheduled_at' => now(), 'payload' => ['property_code' => 'MAD-001', 'body' => 'Aviso'],
        ]);
        $calendar = '/api/v1/calendar-events?from=2026-06-01&to=2026-06-30';

        $this->as($this->owner)->getJson($calendar)->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
        $this->patchJson("/api/v1/calendar-events/{$event->id}", ['title' => 'Visita técnica'])->assertOk();

        $this->as($this->user('owner'))->getJson($calendar)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 0);
        $this->getJson('/api/v1/audit-logs')->assertJsonPath('total', 0);
        $this->patchJson("/api/v1/calendar-events/{$event->id}", ['title' => 'X'])->assertNotFound();
        $this->deleteJson("/api/v1/calendar-events/{$event->id}")->assertNotFound();
    }

    public function test_only_admins_change_the_global_settings(): void
    {
        $this->rental();
        $this->as($this->owner)->putJson('/api/v1/settings', [])->assertForbidden();
        $this->as($this->tenant)->putJson('/api/v1/settings', [])->assertForbidden();
        $this->as($this->user('admin'))->putJson('/api/v1/settings', [])->assertUnprocessable();
    }

    public function test_changing_the_password_closes_every_other_session(): void
    {
        $this->rental();
        $old = $this->openSession($this->owner);
        $new = $this->withToken($old['access_token'])->patchJson('/api/v1/auth/me/password', [
            'current_password' => 'ValidPassword!123', 'password' => 'OtraClaveLarga99', 'password_confirmation' => 'OtraClaveLarga99',
        ])->assertOk()->json();

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $old['refresh_token']])->assertUnauthorized();
        $this->withToken($old['access_token'])->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withToken($new['access_token'])->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $new['refresh_token']])->assertOk();
    }

    private function tenantData(array $attributes = []): array
    {
        return ['name' => 'Inquilino', 'email' => $this->tenant->email, 'status' => 'active', 'preferred_channel' => 'email', ...$attributes];
    }
}
