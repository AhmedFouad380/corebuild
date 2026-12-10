<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_sub_phases', function (Blueprint $table) {
            $table->date('start_date')->nullable()->after('order_index');
            $table->integer('duration_days')->default(3)->after('start_date');
            $table->date('expected_end_date')->nullable()->after('duration_days');
            $table->date('actual_end_date')->nullable()->after('expected_end_date');
        });

        Schema::table('sub_phase_templates', function (Blueprint $table) {
            $table->integer('duration_days')->default(3)->after('default_weight');
        });
    }

    public function down(): void
    {
        Schema::table('project_sub_phases', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'duration_days', 'expected_end_date', 'actual_end_date']);
        });

        Schema::table('sub_phase_templates', function (Blueprint $table) {
            $table->dropColumn('duration_days');
        });
    }
};
