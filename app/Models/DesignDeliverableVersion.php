<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class DesignDeliverableVersion extends Model
{
    public const DISK = 'public';

    protected $fillable = [
        'design_deliverable_id',
        'version_no',
        'files',
        'file_names',
        'notes',
        'created_by',
        'sent_at',
        'sent_by',
        'client_decision',
        'client_comment',
        'decided_at',
        'decided_by',
        'decided_ip',
        'is_extra_revision',
        'extra_approved_by',
        'extra_approved_at',
    ];

    protected $casts = [
        'files' => 'array',
        'file_names' => 'array',
        'sent_at' => 'datetime',
        'decided_at' => 'datetime',
        'is_extra_revision' => 'boolean',
        'extra_approved_at' => 'datetime',
        'version_no' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleted(function (DesignDeliverableVersion $version) {
            Storage::disk(self::DISK)->delete($version->files ?? []);
        });
    }

    public function deliverable()
    {
        return $this->belongsTo(DesignDeliverable::class, 'design_deliverable_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return list<array{name: string, url: string, is_image: bool}> */
    public function fileLinks(): array
    {
        $names = $this->file_names ?? [];

        return collect($this->files ?? [])->map(fn (string $path) => [
            'name' => $names[$path] ?? basename($path),
            'url' => Storage::disk(self::DISK)->url($path),
            'is_image' => (bool) preg_match('/\.(png|jpe?g|webp|gif)$/i', $path),
        ])->values()->all();
    }
}
