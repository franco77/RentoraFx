<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('property_id')->constrained()->cascadeOnDelete();
            $table->string('storage_key', 500);
            $table->string('thumbnail_key', 500);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('size_bytes');
            // La primera por posición es la portada.
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['property_id', 'position']);
        });

        Schema::table('leases', function (Blueprint $table) {
            // Contratos que empezaron antes de usar Rentora: los meses anteriores no generan recibos.
            $table->date('billing_starts_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leases', fn (Blueprint $table) => $table->dropColumn('billing_starts_on'));
        Schema::dropIfExists('property_photos');
    }
};
