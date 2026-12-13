<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('owner_id')->constrained('users')->restrictOnDelete();
            // Primer día del mes que se liquida, no de la fecha del pago.
            $table->date('month');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('paid_at');
            $table->string('method', 30);
            $table->string('reference', 160)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['owner_id', 'month']);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Se fija al pagar la liquidación. Mientras es nula se aplica la comisión actual del inmueble.
            $table->decimal('management_fee_percent', 5, 2)->nullable();
        });

        Schema::create('lease_guarantors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lease_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->text('document_number')->nullable();
            $table->string('email', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();
            $table->index(['lease_id', 'position']);
        });

        Schema::create('handover_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lease_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('draft');
            $table->date('occurred_on');
            $table->json('readings')->nullable();
            $table->string('keys', 500)->nullable();
            $table->text('observations')->nullable();
            $table->timestampTz('finalized_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('response', 20)->nullable();
            $table->text('response_comments')->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['lease_id', 'type']);
        });

        Schema::create('handover_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('handover_report_id')->constrained()->cascadeOnDelete();
            $table->string('area', 80);
            $table->string('name', 120);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('condition', 20);
            $table->string('notes', 500)->nullable();
            // En la salida: cómo estaba en la entrada, para compararlo.
            $table->json('initial')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();
            $table->index(['handover_report_id', 'position']);
        });

        Schema::create('handover_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('handover_report_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('handover_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('storage_key', 500);
            $table->string('thumbnail_key', 500);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['handover_report_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handover_photos');
        Schema::dropIfExists('handover_items');
        Schema::dropIfExists('handover_reports');
        Schema::dropIfExists('lease_guarantors');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('management_fee_percent'));
        Schema::dropIfExists('owner_payouts');
    }
};
