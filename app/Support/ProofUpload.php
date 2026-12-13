<?php

namespace App\Support;

use Filament\Forms\Components\FileUpload;
use Illuminate\Support\HtmlString;

/**
 * Proof of work attached when a stage is reported done: a site photo or a PDF (a drawing,
 * a test report, a signed handover). Also renders a stored file for review.
 */
class ProofUpload
{
    public const MAX_KB = 10240;

    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif', 'application/pdf'];

    public static function make(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->disk('public')
            ->directory('submissions')
            ->acceptedFileTypes(self::TYPES)
            ->maxSize(self::MAX_KB)
            ->openable()
            ->downloadable()
            ->helperText('صورة أو ملف PDF، لحد 10 ميجا.')
            ->validationMessages([
                'mimetypes' => 'الملف لازم يكون صورة أو PDF.',
                'max' => 'الملف أكبر من 10 ميجا.',
            ]);
    }

    public static function isPdf(?string $path): bool
    {
        return (bool) $path && str_ends_with(strtolower($path), '.pdf');
    }

    /** "pdf" or "image", for SubmissionAttachment::file_type. */
    public static function type(?string $path): string
    {
        return static::isPdf($path) ? 'pdf' : 'image';
    }

    /** A thumbnail for an image, or a link that opens the PDF, both in a new tab. */
    public static function preview(string $path): HtmlString
    {
        $url = e('/storage/'.ltrim($path, '/'));

        if (static::isPdf($path)) {
            return new HtmlString("<a href='{$url}' target='_blank' rel='noopener' style='display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border:1px solid #475569;border-radius:12px;font-weight:600;'>📄 فتح ملف PDF</a>");
        }

        return new HtmlString("<a href='{$url}' target='_blank' rel='noopener'><img src='{$url}' style='max-height: 200px; border-radius: 12px; border: 1px solid #475569;' /></a>");
    }
}
