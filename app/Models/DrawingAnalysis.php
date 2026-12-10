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
        'cost_usd' => 'decimal:4',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'imported_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleted(function (DrawingAnalysis $analysis) {
            Storage::disk('local')->delete($analysis->files ?? []);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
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
