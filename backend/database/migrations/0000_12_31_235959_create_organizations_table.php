<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('tax_id', 80)->nullable();
            $table->char('country', 2)->default('ES');
            $table->char('currency', 3)->default('EUR');
            $table->string('locale', 12)->default('es-ES');
            $table->string('timezone', 80)->default('Europe/Madrid');
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->text('logo_key')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
