<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Execution phases built from the approved estimate (ExecutionPhasesBuilder): one phase per
 * catalog section, one stage per project item. The markers let a newer estimate version update
 * them in place instead of piling up copies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_phases', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('is_sequential');   // 'estimate' = built from the estimate
            $table->string('section', 30)->nullable()->after('source');         // catalog section, or _start / _handover
        });

        Schema::table('project_sub_phases', function (Blueprint $table) {
            $table->foreignId('project_item_id')->nullable()->after('project_phase_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_sub_phases', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_item_id'));
        Schema::table('project_phases', fn (Blueprint $table) => $table->dropColumn(['source', 'section']));
    }
};
