<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One turn of the conversation about a drawing analysis (after Claude's first draft):
 * the engineer's answers and notes, or Claude's reply with a new full version of the draft.
 */
class DrawingAnalysisMessage extends Model
{
    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    protected $fillable = [
        'drawing_analysis_id',
        'role',
        'body',
        'answers',
        'files',
        'file_names',
        'content',
        'result',
        'model',
        'input_tokens',
        'output_tokens',
        'cache_write_tokens',
        'cache_read_tokens',
        'cost_usd',
        'user_id',
    ];

    protected $casts = [
        'answers' => 'array',
        'files' => 'array',
        'file_names' => 'array',
        'content' => 'array',
        'result' => 'array',
        'cost_usd' => 'decimal:4',
    ];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(DrawingAnalysis::class, 'drawing_analysis_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFromClaude(): bool
    {
        return $this->role === self::ASSISTANT;
    }

    public function fileName(string $path): string
    {
        return $this->file_names[$path] ?? basename($path);
    }
}
