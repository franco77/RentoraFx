<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantSelfServiceTest extends TestCase
{
    use RefreshDatabase, RentalScenario;

    public function test_tenant_reports_a_payment_and_the_owner_confirms_it(): void
    {
        $this->travelTo('2026-06-04 10:00:00');
        Storage::fake('local');
        $this->rental();
        $invoice = $this->invoice();

        $id = $this->as($this->tenant)->post('/api/v1/payments/reports', [
            'invoice_id' => $invoice->id, 'amount_minor' => 100000, 'paid_at' => '2026-06-03', 'reference' => 'TRF-9',
            'file' => UploadedFile::fake()->image('justificante.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame([100000, 'pending'], [$invoice->refresh()->balance_minor, $invoice->status]);
        $this->assertSame(1, $this->notificationsFor($this->owner, 'payment_reported'));
        $this->report($invoice->id, 100)->assertUnprocessable();
        $this->postJson("/api/v1/payments/{$id}/confirm")->assertForbidden();

        $document = Document::where('payment_id', $id)->firstOrFail();
        Storage::disk('local')->assertExists($document->storage_key);
        $this->as($this->user('owner'))->postJson("/api/v1/payments/{$id}/confirm")->assertNotFound();
        $this->as($this->owner)->getJson('/api/v1/payments')->assertJsonPath('data.0.documents.0.name', 'justificante.jpg');
        $this->get("/api/v1/documents/{$document->id}/download")->assertOk();
        $this->postJson("/api/v1/payments/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'succeeded');
        $this->postJson("/api/v1/payments/{$id}/confirm")->assertUnprocessable();

        $this->assertSame([0, 'paid'], [$invoice->refresh()->balance_minor, $invoice->status]);
        $this->assertSame(1, $this->notificationsFor($this->tenant, 'payment_reviewed'));
    }

    public function test_a_rejected_report_keeps_the_balance_and_allows_another_one(): void
    {
        $this->travelTo('2026-06-04 10:00:00');
        $this->rental();
        $invoice = $this->invoice();
        $id = $this->as($this->tenant)->report($invoice->id, 60000)->assertCreated()->json('data.id');

        $this->as($this->owner)->postJson("/api/v1/payments/{$id}/reject", [])->assertUnprocessable();
        $this->postJson("/api/v1/payments/{$id}/reject", ['reason' => 'No aparece en el banco'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->postJson("/api/v1/payments/{$id}/reverse", ['reason' => 'Nada que anular'])->assertUnprocessable();

        $this->assertSame(100000, $invoice->refresh()->balance_minor);
        $this->as($this->tenant)->report($invoice->id, 100000)->assertCreated();
    }

    public function test_reports_are_limited_to_own_invoices_and_their_balance(): void
    {
        $this->travelTo('2026-06-04 10:00:00');
        $this->rental();
        $invoice = $this->invoice();
        $this->as($this->user('tenant'))->report($invoice->id, 1000)->assertNotFound();
        $this->as($this->owner)->report($invoice->id, 1000)->assertForbidden();
        $this->as($this->tenant)->report($invoice->id, 100001)->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);

        // El saldo bajó mientras el aviso esperaba revisión.
        $id = $this->report($invoice->id, 100000)->assertCreated()->json('data.id');
        $this->as($this->owner)->postJson('/api/v1/payments', ['invoice_id' => $invoice->id, 'amount_minor' => 40000, 'method' => 'cash'])->assertCreated();
        $this->postJson("/api/v1/payments/{$id}/confirm")->assertUnprocessable();
        $this->assertSame('pending', Payment::findOrFail($id)->status);
    }

    public function test_tenant_attaches_photos_only_to_their_own_tickets(): void
    {
        Storage::fake('local');
        $this->rental();
        $ticket = $this->ticket();

        $this->as($this->tenant)->upload($ticket, UploadedFile::fake()->image('fuga.png'), ['lease_id' => fake()->uuid()])->assertCreated()->assertJsonPath('data.lease', null);
        $this->upload($ticket, UploadedFile::fake()->create('nota.docx', 5, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))->assertUnprocessable();
        $this->as($this->user('tenant'))->upload($ticket, UploadedFile::fake()->image('ajena.png'))->assertNotFound();
        $ticket->update(['status' => 'closed']);
        $this->as($this->tenant)->upload($ticket, UploadedFile::fake()->image('tarde.png'))->assertUnprocessable();
        $this->assertDatabaseCount('documents', 1);
    }

    public function test_ticket_activity_notifies_the_other_party(): void
    {
        $this->rental();
        $admin = $this->user('admin');
        $unrelated = $this->user('owner');
        $id = $this->as($this->tenant)->postJson('/api/v1/tickets', [
            'property_id' => $this->property->id, 'type' => 'maintenance', 'subject' => 'Fuga', 'description' => 'Gotea el grifo',
        ])->assertCreated()->json('data.id');
        $this->assertSame([1, 1, 0, 0], array_map(fn (User $user) => $this->notificationsFor($user, 'ticket_created'), [$this->owner, $admin, $unrelated, $this->tenant]));

        $this->as($this->owner)->postJson("/api/v1/tickets/{$id}/messages", ['body' => 'Nota privada', 'internal' => true])->assertCreated();
        $this->assertSame(0, $this->notificationsFor($this->tenant, 'ticket_reply'));
        $this->postJson("/api/v1/tickets/{$id}/messages", ['body' => 'Vamos mañana'])->assertCreated();
        $this->assertSame(1, $this->notificationsFor($this->tenant, 'ticket_reply'));
        $this->patchJson("/api/v1/tickets/{$id}", ['status' => 'resolved', 'priority' => 'high'])->assertOk();
        $this->assertSame(1, $this->notificationsFor($this->tenant, 'ticket_resolved'));
    }

    public function test_event_notifications_respect_the_organization_settings(): void
    {
        $this->rental();
        $setting = SystemSetting::create(['organization_id' => $this->organization->id, 'key' => 'notifications', 'value' => ['email_enabled' => false]]);
        $invoice = $this->invoice();
        $pay = fn () => $this->as($this->owner)->postJson('/api/v1/payments', ['invoice_id' => $invoice->id, 'amount_minor' => 100, 'method' => 'cash'])->assertCreated();
        $pay();
        $this->assertDatabaseCount('notifications', 0);
        $setting->update(['value' => ['email_enabled' => true, 'monthly_limit' => 1]]);
        $pay();
        $pay();
        $this->assertDatabaseCount('notifications', 1);
    }

    private function report(string $invoiceId, int $amount)
    {
        return $this->postJson('/api/v1/payments/reports', ['invoice_id' => $invoiceId, 'amount_minor' => $amount, 'paid_at' => '2026-06-03']);
    }

    private function upload(Ticket $ticket, UploadedFile $file, array $extra = [])
    {
        return $this->post('/api/v1/documents', ['file' => $file, 'type' => 'maintenance', 'ticket_id' => $ticket->id, ...$extra], ['Accept' => 'application/json']);
    }

    private function ticket(): Ticket
    {
        return Ticket::create([
            'organization_id' => $this->organization->id, 'property_id' => $this->property->id, 'tenant_id' => $this->tenant->id,
            'code' => 'INC-1', 'type' => 'maintenance', 'subject' => 'Fuga', 'description' => 'Gotea', 'priority' => 'medium', 'status' => 'open',
        ]);
    }

    private function notificationsFor(User $user, string $event): int
    {
        return Notification::where('user_id', $user->id)->get()->filter(fn (Notification $item) => ($item->payload['event'] ?? null) === $event)->count();
    }
}
