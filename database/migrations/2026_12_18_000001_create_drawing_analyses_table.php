<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drawings (2D PDFs, 3D renders) sent to Claude to draft the takeoff form, with the result,
 * the tokens used and the cost. Takeoff spaces drafted by an analysis wait for the engineer's
 * review (reviewed_at) before they count in the quantities.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drawing_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind');                                 // 2d | 3d | both
            $table->json('files');                                  // paths on the local (private) disk
            $table->json('file_names')->nullable();                 // path => original name
            $table->text('instructions')->nullable();               // extra context from the engineer
            $table->string('status')->default('pending');
            $table->string('model')->nullable();                    // the model that answered
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });

        Schema::table('takeoff_spaces', function (Blueprint $table) {
            $table->foreignId('drawing_analysis_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('drawing_analysis_id');
        });
    }

    public function down(): void
    {
        Schema::table('takeoff_spaces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('drawing_analysis_id');
            $table->dropColumn('reviewed_at');
        });

        Schema::dropIfExists('drawing_analyses');
    }
};
