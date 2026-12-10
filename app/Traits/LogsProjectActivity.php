<?php

namespace App\Traits;

use App\Services\ProjectActivityLogger;

trait LogsProjectActivity
{
    public static function bootLogsProjectActivity(): void
    {
        static::created(function ($model) {
            ProjectActivityLogger::logModelChange($model, 'created');
        });

        static::updating(function ($model) {
            // Log dirty before saving
            ProjectActivityLogger::logModelChange($model, 'updated');
        });

        static::deleted(function ($model) {
            ProjectActivityLogger::logModelChange($model, 'deleted');
        });
    }
}
