<?php

namespace App\Models;

use App\Enums\DrawingAnalysisStatus;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One run of Claude over a project's drawings: the files, what came back (a draft of the
 * takeoff form plus open questions) and what it cost.
 */
class DrawingAnalysis extends Model
{
    use BelongsToVisibleProject;

    public const KINDS = [
        '2d' => 'رسومات 2D (مساقط وجداول)',
        '3d' => 'صور 3D (ريندر)',
        'both' => '2D و 3D مع بعض',
    ];

    protected $fillable = [
        'project_id',
        'kind',
        'files',
        'file_names',
        'instructions',
        'system_prompt',
        'output_schema',
        'status',
        'model',
        'result',
        'error',
        'input_tokens',
        'output_tokens',
        'cache_write_tokens',
        'cache_read_tokens',
        'cost_usd',
        'requested_by',
        'started_at',
        'completed_at',
        'imported_at',
        'imported_by',
    ];

    protected $casts = [
        'files' => 'array',
        'file_names' => 'array',
        'status' => DrawingAnalysisStatus::class,
        'result' => 'array',
        'output_schema' => 'array',
        'cost_usd' => 'decimal:4',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'imported_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Reply attachments go with the analysis (its messages are removed by the database cascade).
        static::deleting(function (DrawingAnalysis $analysis) {
            $analysis->filesToDelete = [
                ...($analysis->files ?? []),
                ...$analysis->messages()->get()->flatMap(fn (DrawingAnalysisMessage $message) => $message->files ?? [])->all(),
            ];
        });

        static::deleted(function (DrawingAnalysis $analysis) {
            Storage::disk('local')->delete($analysis->filesToDelete);
        });
    }

    /** @var list<string> */
    public array $filesToDelete = [];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** The conversation after the first run, oldest first. */
    public function messages(): HasMany
    {
        return $this->hasMany(DrawingAnalysisMessage::class)->orderBy('id');
    }

    /** Claude's draft versions so far (the first run counts as version 1 once a conversation starts). */
    public function versionCount(): int
    {
        return max($this->result !== null ? 1 : 0, $this->messages()->where('role', DrawingAnalysisMessage::ASSISTANT)->count());
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(TakeoffSpace::class);
    }

    public function fileName(string $path): string
    {
        return $this->file_names[$path] ?? basename($path);
    }

    /** @return list<array{name: string, type: string, ...}> */
    public function draftSpaces(): array
    {
        return $this->result['spaces'] ?? [];
    }

    /** @return list<array{question: string, reason: string, page: ?int}> */
    public function questions(): array
    {
        return $this->result['questions'] ?? [];
    }
}
