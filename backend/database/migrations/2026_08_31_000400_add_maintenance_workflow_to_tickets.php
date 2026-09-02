<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('provider_name', 160)->nullable()->after('assigned_to');
            $table->string('provider_phone', 50)->nullable()->after('provider_name');
            $table->string('provider_email', 160)->nullable()->after('provider_phone');
            $table->bigInteger('budget_minor')->nullable()->after('priority');
            $table->bigInteger('actual_cost_minor')->nullable()->after('budget_minor');
            $table->text('resolution_notes')->nullable()->after('description');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignUuid('ticket_id')->nullable()->unique()->constrained()->nullOnDelete()->after('property_id');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignUuid('ticket_id')->nullable()->constrained()->nullOnDelete()->after('tenant_id');
            $table->index('ticket_id');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['ticket_id']);
            $table->dropConstrainedForeignId('ticket_id');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropUnique(['ticket_id']);
            $table->dropConstrainedForeignId('ticket_id');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn([
                'provider_name',
                'provider_phone',
                'provider_email',
                'budget_minor',
                'actual_cost_minor',
                'resolution_notes',
            ]);
        });
    }
};
