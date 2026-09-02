<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('document_type', 30)->nullable();
            $table->text('document_number_encrypted')->nullable();
            $table->jsonb('emergency_contact')->nullable();
            $table->string('preferred_channel', 20)->default('email');
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('owner_id')->constrained('users');
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('type', 30);
            $table->string('status', 30)->default('available');
            $table->string('address_line', 220);
            $table->string('city', 100);
            $table->string('region', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->char('country', 2);
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->decimal('bathrooms', 4, 1)->nullable();
            $table->decimal('area_m2', 10, 2)->nullable();
            $table->bigInteger('acquisition_cost_minor')->nullable();
            $table->bigInteger('market_value_minor')->nullable();
            $table->jsonb('features')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('leases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('property_id')->constrained();
            $table->foreignUuid('tenant_id')->constrained('users');
            $table->uuid('previous_lease_id')->nullable();
            $table->string('code', 40);
            $table->date('start_date');
            $table->date('end_date');
            $table->bigInteger('monthly_rent_minor');
            $table->bigInteger('deposit_minor')->default(0);
            $table->unsignedSmallInteger('billing_day')->default(1);
            $table->string('late_fee_type', 20)->default('none');
            $table->decimal('late_fee_value', 12, 4)->default(0);
            $table->decimal('tax_rate', 7, 4)->default(0);
            $table->char('currency', 3);
            $table->jsonb('terms')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('signed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'code']);
            $table->index(['property_id', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->index(['end_date', 'status']);
        });

        Schema::table('leases', function (Blueprint $table) {
            $table->foreign('previous_lease_id')->references('id')->on('leases')->nullOnDelete();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lease_id')->constrained();
            $table->string('code', 40);
            $table->date('period');
            $table->date('issued_at');
            $table->date('due_at');
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('late_fee_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->bigInteger('balance_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending');
            $table->jsonb('fiscal_snapshot')->nullable();
            $table->text('receipt_key')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'code']);
            $table->unique(['lease_id', 'period']);
            $table->index(['organization_id', 'status', 'due_at']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('description', 220);
            $table->decimal('quantity', 12, 3)->default(1);
            $table->bigInteger('unit_amount_minor');
            $table->decimal('tax_rate', 7, 4)->default(0);
            $table->bigInteger('total_minor');
            $table->jsonb('metadata')->nullable();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestampTz('paid_at');
            $table->string('method', 30);
            $table->string('provider', 40)->nullable();
            $table->string('provider_reference', 160)->nullable();
            $table->string('idempotency_key', 160)->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->unique(['provider', 'provider_reference']);
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['invoice_id', 'paid_at']);
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 40);
            $table->string('event_id', 180);
            $table->boolean('signature_valid');
            $table->jsonb('payload');
            $table->timestampTz('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['provider', 'event_id']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('property_id')->constrained();
            $table->string('category', 60);
            $table->string('description', 220);
            $table->bigInteger('amount_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->char('currency', 3);
            $table->date('incurred_at');
            $table->string('vendor', 160)->nullable();
            $table->text('document_key')->nullable();
            $table->boolean('deductible')->default(true);
            $table->timestampsTz();
            $table->index(['property_id', 'incurred_at']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('property_id')->constrained();
            $table->foreignUuid('tenant_id')->constrained('users');
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 40);
            $table->string('type', 30);
            $table->string('subject', 220);
            $table->text('description');
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('open');
            $table->timestampTz('first_response_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status', 'priority']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('author_id')->constrained('users');
            $table->text('body');
            $table->boolean('internal')->default(false);
            $table->text('attachment_key')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('lease_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('tenant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 40);
            $table->string('name', 220);
            $table->text('storage_key');
            $table->string('mime_type', 120);
            $table->bigInteger('size_bytes');
            $table->char('checksum_sha256', 64)->nullable();
            $table->string('template_version', 40)->nullable();
            $table->foreignUuid('uploaded_by')->constrained('users');
            $table->string('scan_status', 20)->default('pending');
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('communication_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('event', 60);
            $table->string('locale', 12);
            $table->unsignedInteger('version')->default(1);
            $table->string('subject', 220)->nullable();
            $table->text('body');
            $table->boolean('active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['organization_id', 'channel', 'event', 'locale', 'version'], 'templates_unique_version');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained();
            $table->string('channel', 20);
            $table->foreignUuid('template_id')->nullable()->constrained('communication_templates')->nullOnDelete();
            $table->jsonb('payload')->nullable();
            $table->string('status', 20)->default('queued');
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->text('provider_reference')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('key', 120);
            $table->jsonb('value');
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['organization_id', 'key']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('entity_type', 100);
            $table->uuid('entity_id')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->jsonb('before_data')->nullable();
            $table->jsonb('after_data')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('aggregate_type', 80);
            $table->uuid('aggregate_id');
            $table->string('event_type', 120);
            $table->jsonb('payload');
            $table->timestampTz('available_at')->useCurrent();
            $table->timestampTz('processed_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['processed_at', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('communication_templates');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('leases');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('tenant_profiles');
    }
};
