<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('project_template_id')->nullable()->constrained('project_templates')->nullOnDelete();
            $table->foreignId('project_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('project_code')->unique();
            $table->string('name');
            $table->enum('project_type', ['finishing', 'construction', 'renovation', 'commercial'])->default('finishing');
            
            $table->decimal('management_fee_percentage', 5, 2)->default(0.00);

            // Financial summary cache
            $table->decimal('total_expenses_amount', 12, 2)->default(0.00);
            $table->decimal('total_management_fees', 12, 2)->default(0.00);
            $table->decimal('total_cost_to_client', 12, 2)->default(0.00);
            $table->decimal('total_paid_by_client', 12, 2)->default(0.00);
            $table->decimal('client_balance', 12, 2)->default(0.00);

            // Location and dates
            $table->text('location_address')->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();
            $table->date('actual_end_date')->nullable();

            $table->decimal('progress_percentage', 5, 2)->default(0.00);
            $table->enum('status', ['planned', 'in_progress', 'on_hold', 'completed', 'cancelled'])->default('planned');
            
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('project_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight', 5, 2)->default(0.00);
            $table->decimal('progress_percentage', 5, 2)->default(0.00);
            $table->integer('order_index')->default(1);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->enum('status', ['pending', 'in_progress', 'completed'])->default('pending');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'order_index']);
        });

        Schema::create('project_sub_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_phase_id')->constrained('project_phases')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight', 5, 2)->default(0.00);
            $table->integer('order_index')->default(1);
            
            $table->enum('action_type', [
                'attachment_only',
                'question_checklist',
                'mixed',
                'simple_confirm'
            ])->default('question_checklist');

            $table->enum('status', [
                'pending',
                'in_progress',
                'submitted',
                'approved',
                'rejected'
            ])->default('pending');

            $table->boolean('is_completed')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_phase_id', 'status']);
        });

        Schema::create('project_sub_phase_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_sub_phase_id')->constrained('project_sub_phases')->cascadeOnDelete();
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
        Schema::dropIfExists('project_sub_phase_questions');
        Schema::dropIfExists('project_sub_phases');
        Schema::dropIfExists('project_phases');
        Schema::dropIfExists('projects');
    }
};
