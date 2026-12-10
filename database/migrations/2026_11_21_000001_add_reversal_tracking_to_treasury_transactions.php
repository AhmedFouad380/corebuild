<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treasury_transactions', function (Blueprint $table) {
            // The transaction this entry cancels (set on reversal entries only).
            $table->foreignId('reversal_of_id')->nullable()->after('counterpart_treasury_id')
                ->constrained('treasury_transactions')->nullOnDelete();
            // When this transaction was cancelled by a reversal entry.
            $table->timestamp('reversed_at')->nullable()->after('reversal_of_id');

            $table->index(['sourceable_type', 'sourceable_id', 'reversed_at'], 'trx_source_active_idx');
        });

        // System postings (seeders, console commands) have no logged-in user.
        Schema::table('treasury_transactions', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('treasury_transactions', function (Blueprint $table) {
            $table->dropIndex('trx_source_active_idx');
            $table->dropConstrainedForeignId('reversal_of_id');
            $table->dropColumn('reversed_at');
        });
    }
};
