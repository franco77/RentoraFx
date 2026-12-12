<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('token_version')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
        // Recupera quién dio de alta a cada inquilino para que siga viéndolo aunque no tenga contrato.
        DB::table('audit_logs')->where('action', 'tenant.created')->whereNotNull('actor_id')->orderBy('created_at')
            ->get(['entity_id', 'actor_id'])
            ->each(fn ($log) => DB::table('users')->where('id', $log->entity_id)->whereNull('created_by')->update(['created_by' => $log->actor_id]));

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestampTz('late_fee_checked_at')->nullable();
        });
        // Los recibos que ya estaban vencidos no reciben recargos retroactivos.
        DB::table('invoices')->whereDate('due_at', '<', now()->toDateString())->update(['late_fee_checked_at' => now()]);

        Schema::table('payments', function (Blueprint $table) {
            $table->timestampTz('reversed_at')->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->string('reversal_reference', 180)->nullable();
        });

        Schema::create('deposit_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lease_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('occurred_at');
            $table->string('method', 30)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['lease_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_movements');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['reversed_at', 'reversal_reason', 'reversal_reference']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('late_fee_checked_at'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('token_version');
        });
    }
};
