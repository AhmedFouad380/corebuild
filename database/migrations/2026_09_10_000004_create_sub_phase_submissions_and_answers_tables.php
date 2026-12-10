<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_phase_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_sub_phase_id')->constrained('project_sub_phases')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->enum('review_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('project_sub_phase_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_phase_submission_id')->constrained('sub_phase_submissions')->cascadeOnDelete();
            $table->foreignId('project_sub_phase_question_id')->constrained('project_sub_phase_questions')->cascadeOnDelete();
            $table->text('answer_value')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('attachment_type')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['sub_phase_submission_id', 'project_sub_phase_question_id'], 'sub_ans_q_idx');
        });

        Schema::create('submission_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_phase_submission_id')->constrained('sub_phase_submissions')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('file_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->enum('photo_type', ['before', 'after', 'during', 'document', 'receipt'])->default('during');
            $table->string('caption')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_attachments');
        Schema::dropIfExists('project_sub_phase_answers');
        Schema::dropIfExists('sub_phase_submissions');
    }
};
