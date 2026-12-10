<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A drawing analysis becomes a conversation: the engineer answers Claude's questions (and can
 * attach more drawings), and each Claude reply is a new full version of the takeoff draft.
 *
 * The system prompt and the answer schema are frozen on the analysis at its first run, so
 * later turns resend exactly the same prefix (prompt cache, and Claude's earlier reasoning
 * stays valid).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drawing_analyses', function (Blueprint $table) {
            $table->longText('system_prompt')->nullable()->after('instructions');
            $table->json('output_schema')->nullable()->after('system_prompt');
        });

        Schema::create('drawing_analysis_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drawing_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);                              // user | assistant
            $table->text('body')->nullable();                        // engineer's note, or Claude's reply
            $table->json('answers')->nullable();                     // [{question, answer, unknown}]
            $table->json('files')->nullable();                       // attachments (local disk)
            $table->json('file_names')->nullable();
            $table->json('content')->nullable();                     // Claude's raw blocks, replayed verbatim
            $table->json('result')->nullable();                      // the draft version this reply produced
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drawing_analysis_messages');

        Schema::table('drawing_analyses', function (Blueprint $table) {
            $table->dropColumn(['system_prompt', 'output_schema']);
        });
    }
};
