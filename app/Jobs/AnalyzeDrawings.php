<?php

namespace App\Jobs;

use App\Contracts\DrawingAnalyzer;
use App\Enums\DrawingAnalysisStatus;
use App\Enums\NotificationType;
use App\Models\DrawingAnalysis;
use App\Models\DrawingAnalysisMessage;
use App\Services\Notifications\Links;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Recipients;
use App\Services\Takeoff\ClaudeDrawingAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one drawing analysis in the background (Claude can take several minutes on a big set
 * of drawings). Never retried automatically: each attempt costs money, so the engineer
 * retries by hand from the screen.
 */
class AnalyzeDrawings implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public DrawingAnalysis $analysis) {}

    public function handle(DrawingAnalyzer $analyzer): void
    {
        $analysis = $this->analysis;

        if (! $analysis->status->isRunning()) {
            return;
        }

        $analysis->update(['status' => DrawingAnalysisStatus::Processing, 'started_at' => now(), 'error' => null]);

        try {
            $response = $analyzer->analyze($analysis);
        } catch (Throwable $e) {
            $this->markFailed($e);

            return;
        }

        $usage = $response['usage'];
        $cost = ClaudeDrawingAnalyzer::cost($usage);

        DB::transaction(function () use ($analysis, $response, $usage, $cost) {
            // Every Claude answer is a version of the draft, the first run included.
            $analysis->messages()->create([
                'role' => DrawingAnalysisMessage::ASSISTANT,
                'body' => $response['data']['reply'] ?? null,
                'content' => $response['content'] ?? null,
                'result' => $response['data'],
                'model' => $response['model'],
                'input_tokens' => $usage['input'],
                'output_tokens' => $usage['output'],
                'cache_write_tokens' => $usage['cache_write'],
                'cache_read_tokens' => $usage['cache_read'],
                'cost_usd' => $cost,
            ]);

            // The analysis holds the latest version and the running totals.
            $analysis->update([
                'status' => DrawingAnalysisStatus::Completed,
                'result' => $response['data'],
                'model' => $response['model'],
                'input_tokens' => $analysis->input_tokens + $usage['input'],
                'output_tokens' => $analysis->output_tokens + $usage['output'],
                'cache_write_tokens' => $analysis->cache_write_tokens + $usage['cache_write'],
                'cache_read_tokens' => $analysis->cache_read_tokens + $usage['cache_read'],
                'cost_usd' => round((float) $analysis->cost_usd + $cost, 4),
                'completed_at' => now(),
            ]);
        });

        $this->notify(NotificationType::DrawingAnalysisCompleted, 'تحليل الرسومات خلص: المسودة جاهزة للمراجعة',
            $response['data']['reply'] ?? null);
    }

    public function failed(?Throwable $e): void
    {
        $this->markFailed($e);
    }

    private function markFailed(?Throwable $e): void
    {
        Log::warning('Drawing analysis failed', ['analysis' => $this->analysis->id, 'error' => $e?->getMessage()]);

        $this->analysis->update([
            'status' => DrawingAnalysisStatus::Failed,
            'error' => mb_substr($e?->getMessage() ?? 'فشل غير معروف', 0, 2000),
            'completed_at' => now(),
        ]);

        $this->notify(NotificationType::DrawingAnalysisFailed, 'تحليل الرسومات فشل', $this->analysis->error);
    }

    private function notify(NotificationType $type, string $title, ?string $body): void
    {
        $project = $this->analysis->project;

        Notifier::send($type, Recipients::staff()->users($this->analysis->requested_by),
            title: $title, body: $body ? mb_strimwidth($body, 0, 300, '…') : null,
            url: $project ? Links::project($project, 'takeoff') : null, project: $project, actor: 0);
    }
}
