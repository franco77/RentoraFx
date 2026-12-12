<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->date('original_end_date')->nullable();
            $table->date('terminated_on')->nullable();
            $table->string('termination_reason', 500)->nullable();
        });

        Schema::create('rent_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lease_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->bigInteger('previous_rent_minor');
            $table->bigInteger('new_rent_minor');
            $table->decimal('percentage', 7, 3)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['lease_id', 'effective_from']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->decimal('management_fee_percent', 5, 2)->default(0);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignUuid('payment_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('payment_id'));
        Schema::table('properties', fn (Blueprint $table) => $table->dropColumn('management_fee_percent'));
        Schema::dropIfExists('rent_adjustments');
        Schema::table('leases', fn (Blueprint $table) => $table->dropColumn(['original_end_date', 'terminated_on', 'termination_reason']));
    }
};
