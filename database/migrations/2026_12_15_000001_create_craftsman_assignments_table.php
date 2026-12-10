<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which craftsman works on which phase of a project, and for how long: start date, agreed
 * duration, the planned end, the actual end and the agreed amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('craftsman_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('craftsman_id')->constrained('craftsmen')->restrictOnDelete();
            $table->foreignId('project_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_sub_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope')->nullable();               // وصف الشغل المطلوب منه
            $table->date('start_date');
            $table->unsignedInteger('duration_days');
            $table->date('end_date');                          // start + duration - 1 (inclusive)
            $table->date('actual_start_date')->nullable();
            $table->date('actual_end_date')->nullable();
            $table->string('status')->default('planned');
            $table->string('rate_type')->nullable();
            $table->decimal('agreed_amount', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['craftsman_id', 'start_date', 'end_date']);
            $table->index(['project_id', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('craftsman_assignments');
    }
};
