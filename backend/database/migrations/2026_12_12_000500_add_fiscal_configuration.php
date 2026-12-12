<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // [{name, rate, kind: added|withheld}]. Vacío: operación sin impuestos.
            $table->json('components');
            $table->string('legal_note', 500)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('contract_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('title', 120);
            // [{title, body}], con variables {{...}} en el texto.
            $table->json('clauses');
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
            $table->unique(['organization_id', 'name']);
        });

        // Un contador por serie y año. El año 0 es una serie que nunca se reinicia.
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('series', 12);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->unique(['organization_id', 'series', 'year']);
        });

        Schema::table('organizations', fn (Blueprint $table) => $table->string('legal_name', 160)->nullable());

        Schema::table('users', function (Blueprint $table) {
            $table->string('legal_name', 160)->nullable();
            $table->text('tax_id')->nullable();
            $table->string('billing_address', 500)->nullable();
            $table->string('invoice_series', 12)->nullable();
        });

        Schema::table('leases', function (Blueprint $table) {
            $table->foreignUuid('tax_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('contract_template_id')->nullable()->constrained()->nullOnDelete();
            // Texto vigente al activar el contrato: cambiar la plantilla no altera lo ya acordado.
            $table->json('contract_snapshot')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->bigInteger('withheld_minor')->default(0);
            // Emisor y cliente al emitir, cifrados porque incluyen documentos de identidad.
            $table->text('parties')->nullable();
        });

        Schema::table('invoice_lines', fn (Blueprint $table) => $table->json('taxes')->nullable());
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn('taxes'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['withheld_minor', 'parties']));
        Schema::table('leases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tax_profile_id');
            $table->dropConstrainedForeignId('contract_template_id');
            $table->dropColumn('contract_snapshot');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['legal_name', 'tax_id', 'billing_address', 'invoice_series']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('legal_name'));
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('contract_templates');
        Schema::dropIfExists('tax_profiles');
    }
};
