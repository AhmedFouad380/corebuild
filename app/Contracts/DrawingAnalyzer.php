<?php

namespace App\Contracts;

use App\Models\DrawingAnalysis;

/**
 * Reads a project's drawings and drafts its takeoff form.
 */
interface DrawingAnalyzer
{
    /**
     * @return array{data: array, model: string, usage: array{input: int, output: int, cache_write: int, cache_read: int}}
     */
    public function analyze(DrawingAnalysis $analysis): array;
}
