<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('category', 60)->nullable();
            $table->string('contact_name', 160)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('tax_id', 80)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['organization_id', 'name']);
            $table->index(['organization_id', 'active', 'name']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignUuid('supplier_id')->nullable()->after('property_id')
                ->constrained('suppliers')->nullOnDelete();
            $table->index(['supplier_id', 'incurred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['supplier_id', 'incurred_at']);
            $table->dropConstrainedForeignId('supplier_id');
        });

        Schema::dropIfExists('suppliers');
    }
};
