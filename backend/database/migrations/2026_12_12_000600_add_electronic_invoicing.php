<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('electronic_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained()->cascadeOnDelete();
            $table->uuid('related_document_id')->nullable();
            $table->string('type', 20);
            $table->string('code', 60);
            $table->date('issued_at');
            $table->string('reason', 300)->nullable();
            $table->char('currency', 3);
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('withheld_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->string('format', 20);
            // Contenido y XML cifrados: incluyen documentos de identidad.
            $table->longText('payload');
            $table->longText('xml');
            $table->char('xml_hash', 64);
            // Sube al corregir un documento rechazado, que conserva su número.
            $table->unsignedSmallInteger('revision')->default(1);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('provider_reference', 160)->nullable();
            $table->string('official_id', 200)->nullable();
            $table->string('verification_url', 1000)->nullable();
            $table->string('message', 1000)->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'code']);
            $table->index(['status', 'next_attempt_at']);
            $table->index(['organization_id', 'issued_at']);
            $table->index('invoice_id');
            $table->index('related_document_id');
        });

        // Documento que recoge cada concepto. Sin él, todavía se puede modificar.
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->foreignUuid('electronic_document_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('tax_profiles', fn (Blueprint $table) => $table->string('exemption_code', 2)->nullable());
        Schema::table('organizations', fn (Blueprint $table) => $table->string('electronic_address', 80)->nullable());
        Schema::table('users', function (Blueprint $table) {
            $table->char('billing_country', 2)->nullable();
            $table->string('electronic_address', 80)->nullable();
        });
        // Las notas de crédito anteponen su serie a la del propietario.
        Schema::table('invoice_sequences', fn (Blueprint $table) => $table->string('series', 24)->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['billing_country', 'electronic_address']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('electronic_address'));
        Schema::table('tax_profiles', fn (Blueprint $table) => $table->dropColumn('exemption_code'));
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('electronic_document_id'));
        Schema::dropIfExists('electronic_documents');
    }
};
