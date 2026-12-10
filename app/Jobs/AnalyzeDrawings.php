<?php

namespace App\Jobs;

use App\Contracts\DrawingAnalyzer;
use App\Enums\DrawingAnalysisStatus;
use App\Models\DrawingAnalysis;
use App\Services\Takeoff\ClaudeDrawingAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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

        $analysis->update([
            'status' => DrawingAnalysisStatus::Completed,
            'result' => $response['data'],
            'model' => $response['model'],
            'input_tokens' => $response['usage']['input'],
            'output_tokens' => $response['usage']['output'],
            'cache_write_tokens' => $response['usage']['cache_write'],
            'cache_read_tokens' => $response['usage']['cache_read'],
            'cost_usd' => ClaudeDrawingAnalyzer::cost($response['usage']),
            'completed_at' => now(),
        ]);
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
    }
}
