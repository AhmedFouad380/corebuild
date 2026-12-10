<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('service_scope', 30)->default('execution')->after('project_type');
            $table->decimal('area_m2', 10, 2)->nullable()->after('service_scope');
        });

        Schema::table('project_templates', function (Blueprint $table) {
            $table->string('service_scope', 30)->nullable()->after('description');
        });

        // A sequential phase is a chain of gates: each sub-phase waits for the one before it.
        Schema::table('phase_templates', function (Blueprint $table) {
            $table->boolean('is_sequential')->default(false)->after('order_index');
        });

        Schema::table('project_phases', function (Blueprint $table) {
            $table->boolean('is_sequential')->default(false)->after('order_index');
        });
    }

    public function down(): void
    {
        Schema::table('project_phases', fn (Blueprint $table) => $table->dropColumn('is_sequential'));
        Schema::table('phase_templates', fn (Blueprint $table) => $table->dropColumn('is_sequential'));
        Schema::table('project_templates', fn (Blueprint $table) => $table->dropColumn('service_scope'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['service_scope', 'area_m2']));
    }
};
