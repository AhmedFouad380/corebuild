<?php

namespace App\Services\Takeoff;

use App\Enums\DrawingAnalysisStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\AnalyzeDrawings;
use App\Models\DrawingAnalysis;
use App\Models\DrawingAnalysisMessage;
use App\Models\User;
use App\Services\ProjectActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The conversation with Claude about a drawing analysis, before its draft goes to the takeoff
 * form: the engineer answers Claude's questions (or says they don't know), adds notes and more
 * drawings, and Claude answers with a new complete version of the draft. Every turn is kept.
 *
 * Replies are allowed while the analysis is ready for review; after it is imported the
 * conversation is closed (a new analysis starts a new one).
 */
class DrawingConversation
{
    public static function maxReplies(): int
    {
        return (int) config('services.anthropic.max_replies', 10);
    }

    public function repliesUsed(DrawingAnalysis $analysis): int
    {
        return $analysis->messages()->where('role', DrawingAnalysisMessage::USER)->count();
    }

    /** Why the engineer cannot reply now, or null. */
    public function blocker(DrawingAnalysis $analysis, User $user): ?string
    {
        return match (true) {
            ! $user->can('run_drawing_analysis') || ! $user->canAccessProject($analysis->project_id) => 'ليس لديك صلاحية تحليل الرسومات على المشروع ده.',
            ! ClaudeDrawingAnalyzer::isConfigured() => 'مفتاح Claude مش متسجل.',
            $analysis->status === DrawingAnalysisStatus::Imported => 'المسودة اتنقلت للاستمارة والمحادثة اتقفلت. لو محتاج تغيّر حاجة اعمل تحليل جديد.',
            $analysis->status->isRunning() => 'Claude لسه بيرد على آخر رسالة.',
            $analysis->status !== DrawingAnalysisStatus::Completed || $analysis->result === null => 'التحليل لازم يخلص الأول.',
            $this->repliesUsed($analysis) >= static::maxReplies() => 'وصلت للحد الأقصى للردود في التحليل ده ('.static::maxReplies().'). اعتمد المسودة أو ابدأ تحليل جديد.',
            default => null,
        };
    }

    /**
     * Sends the engineer's reply and queues Claude's answer.
     *
     * @param  list<array{question: string, answer?: ?string, unknown?: bool}>  $answers
     * @param  list<string>  $files  paths on the local disk
     * @param  array<string, string>  $fileNames  path => original name
     */
    public function reply(DrawingAnalysis $analysis, User $user, array $answers, ?string $note, array $files = [], array $fileNames = []): DrawingAnalysisMessage
    {
        if ($reason = $this->blocker($analysis, $user)) {
            throw BusinessRuleException::locked($reason);
        }

        $answers = collect($answers)
            ->map(fn (array $row) => [
                'question' => (string) ($row['question'] ?? ''),
                'answer' => filled($row['answer'] ?? null) ? trim((string) $row['answer']) : null,
                'unknown' => (bool) ($row['unknown'] ?? false),
            ])
            ->filter(fn (array $row) => filled($row['question']) && ($row['answer'] !== null || $row['unknown']))
            ->values()
            ->all();
        $note = filled($note) ? trim($note) : null;

        if ($answers === [] && $note === null && $files === []) {
            throw BusinessRuleException::locked('اكتب رد على سؤال واحد على الأقل، أو ملاحظة، أو ارفع ملف.');
        }

        return DB::transaction(function () use ($analysis, $user, $answers, $note, $files, $fileNames) {
            $this->keepFirstVersion($analysis);

            $message = $analysis->messages()->create([
                'role' => DrawingAnalysisMessage::USER,
                'body' => $note,
                'answers' => $answers ?: null,
                'files' => $files ?: null,
                'file_names' => $files ? array_intersect_key($fileNames, array_flip($files)) : null,
                'user_id' => $user->id,
            ]);

            $analysis->update(['status' => DrawingAnalysisStatus::Pending, 'error' => null]);

            ProjectActivityLogger::log(
                $analysis->project_id,
                'drawing_analysis_reply',
                'رد على Claude في تحليل الرسومات',
                collect([
                    $answers ? count($answers).' إجابة' : null,
                    $note ? 'ملاحظة' : null,
                    $files ? count($files).' ملف' : null,
                ])->filter()->join(' · '),
                null,
                $user->id,
            );

            AnalyzeDrawings::dispatch($analysis)->afterCommit();

            return $message;
        });
    }

    /** The engineer's reply Claude failed to answer, if that is where the analysis stands. */
    public function failedReply(DrawingAnalysis $analysis): ?DrawingAnalysisMessage
    {
        if ($analysis->status !== DrawingAnalysisStatus::Failed) {
            return null;
        }

        $last = $analysis->messages()->reorder()->orderByDesc('id')->first();

        return $last && ! $last->isFromClaude() ? $last : null;
    }

    /**
     * After Claude failed to answer a reply: drop that reply so the analysis is back to its
     * last good version (and the engineer can write it again).
     */
    public function discardFailedReply(DrawingAnalysis $analysis, User $user): void
    {
        $last = $this->failedReply($analysis);

        if ($last === null) {
            throw BusinessRuleException::locked('مفيش رد فاشل تلغيه.');
        }

        if (! $user->can('run_drawing_analysis') || ! $user->canAccessProject($analysis->project_id)) {
            throw BusinessRuleException::locked('ليس لديك صلاحية تحليل الرسومات على المشروع ده.');
        }

        DB::transaction(function () use ($analysis, $last) {
            Storage::disk('local')->delete($last->files ?? []);
            $last->delete();
            $analysis->update(['status' => DrawingAnalysisStatus::Completed, 'error' => null]);
        });
    }

    /**
     * Analyses finished before conversations existed have no message for their first draft:
     * add it, so the history replays it and the thread shows it as version 1.
     */
    private function keepFirstVersion(DrawingAnalysis $analysis): void
    {
        if ($analysis->messages()->exists()) {
            return;
        }

        $analysis->messages()->create([
            'role' => DrawingAnalysisMessage::ASSISTANT,
            'body' => $analysis->result['reply'] ?? null,
            'result' => $analysis->result,
            'model' => $analysis->model,
            'input_tokens' => (int) $analysis->input_tokens,
            'output_tokens' => (int) $analysis->output_tokens,
            'cache_write_tokens' => (int) $analysis->cache_write_tokens,
            'cache_read_tokens' => (int) $analysis->cache_read_tokens,
            'cost_usd' => (float) $analysis->cost_usd,
        ]);
    }
}
