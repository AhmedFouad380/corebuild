<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('phase_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_template_id')->constrained('project_templates')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('default_weight', 5, 2)->default(0.00);
            $table->integer('order_index')->default(1);
            $table->timestamps();
        });

        Schema::create('sub_phase_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phase_template_id')->constrained('phase_templates')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('default_weight', 5, 2)->default(0.00);
            $table->enum('action_type', [
                'attachment_only',
                'question_checklist',
                'mixed',
                'simple_confirm'
            ])->default('question_checklist');
            $table->integer('order_index')->default(1);
            $table->timestamps();
        });

        Schema::create('sub_phase_template_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_phase_template_id')->constrained('sub_phase_templates')->cascadeOnDelete();
            $table->string('question_text');
            $table->enum('question_type', [
                'text',
                'number',
                'boolean_yes_no',
                'single_choice',
                'multiple_choice',
                'rating'
            ])->default('boolean_yes_no');
            $table->json('options')->nullable();
            $table->boolean('requires_attachment')->default(false);
            $table->string('attachment_instructions')->nullable();
            $table->boolean('is_required')->default(true);
            $table->integer('order_index')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_phase_template_questions');
        Schema::dropIfExists('sub_phase_templates');
        Schema::dropIfExists('phase_templates');
        Schema::dropIfExists('project_templates');
    }
};
