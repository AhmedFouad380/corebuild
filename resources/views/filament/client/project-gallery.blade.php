@php
    use App\Filament\Client\Resources\ProjectResource;
    use Illuminate\Support\Facades\Storage;

    $isImage = fn (?string $path) => $path && preg_match('/\.(jpe?g|png|gif|webp|heic)$/i', $path);
    $groups = ProjectResource::galleryFor($getRecord());
    $photoTypes = ['before' => 'قبل', 'during' => 'أثناء', 'after' => 'بعد', 'document' => 'مستند', 'receipt' => 'إيصال'];

    $tile = 'width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 12px; border: 1px solid rgba(148, 163, 184, 0.25);';
    $grid = 'display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px;';
    $muted = 'font-size: 11px; opacity: .7; margin-top: 4px; line-height: 1.4;';
@endphp

<div style="display: flex; flex-direction: column; gap: 28px;">
    @forelse ($groups as $group)
        <section>
            <h3 style="font-size: 16px; font-weight: 900; margin: 0 0 12px; padding-bottom: 8px; border-bottom: 2px solid rgba(245, 158, 11, 0.4);">
                {{ $group['title'] }}
            </h3>

            <div style="display: flex; flex-direction: column; gap: 14px;">
                {{-- Inspection / progress photos, one card per submission --}}
                @foreach ($group['submissions'] as $submission)
                    @php
                        $files = collect();
                        foreach ($submission->attachments as $file) {
                            $files->push(['path' => $file->file_path, 'caption' => $file->caption ?: ($photoTypes[$file->photo_type] ?? null)]);
                        }
                        foreach ($submission->answers as $answer) {
                            if ($answer->attachment_path) {
                                $files->push(['path' => $answer->attachment_path, 'caption' => $answer->question?->question_text]);
                            }
                        }
                    @endphp

                    <div style="border: 1px solid rgba(148, 163, 184, 0.25); border-radius: 16px; padding: 14px;">
                        <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; margin-bottom: 8px;">
                            <div style="font-weight: 800; font-size: 14px;">
                                📷 {{ $submission->subPhase?->name }}
                                <span style="font-size: 11px; font-weight: 700; color: #10b981; margin-inline-start: 6px;">✔ معتمد</span>
                            </div>
                            <div style="font-size: 12px; opacity: .65;">
                                {{ ($submission->reviewed_at ?? $submission->created_at)?->format('Y-m-d') }}
                            </div>
                        </div>

                        @if ($submission->notes)
                            <p style="font-size: 13px; opacity: .8; margin: 0 0 10px; line-height: 1.7;">{{ $submission->notes }}</p>
                        @endif

                        @if ($files->isNotEmpty())
                            <div style="{{ $grid }}">
                                @foreach ($files as $file)
                                    @php $url = Storage::disk('public')->url($file['path']); @endphp
                                    <a href="{{ $url }}" target="_blank" rel="noopener" style="display: block; text-decoration: none; color: inherit;">
                                        @if ($isImage($file['path']))
                                            <img src="{{ $url }}" alt="{{ $file['caption'] }}" loading="lazy" style="{{ $tile }}">
                                        @else
                                            <div style="{{ $tile }} display: flex; align-items: center; justify-content: center; font-size: 13px; border-style: dashed;">📄 فتح الملف</div>
                                        @endif
                                        @if ($file['caption'])
                                            <div style="{{ $muted }}">{{ $file['caption'] }}</div>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                {{-- Invoice images of approved expenses in this phase --}}
                @if ($group['invoices']->isNotEmpty())
                    <div style="border: 1px solid rgba(148, 163, 184, 0.25); border-radius: 16px; padding: 14px;">
                        <div style="font-weight: 800; font-size: 14px; margin-bottom: 10px;">🧾 صور الفواتير</div>
                        <div style="{{ $grid }}">
                            @foreach ($group['invoices'] as $expense)
                                @php $url = Storage::disk('public')->url($expense->invoice_receipt_file); @endphp
                                <a href="{{ $url }}" target="_blank" rel="noopener" style="display: block; text-decoration: none; color: inherit;">
                                    @if ($isImage($expense->invoice_receipt_file))
                                        <img src="{{ $url }}" alt="{{ $expense->title }}" loading="lazy" style="{{ $tile }}">
                                    @else
                                        <div style="{{ $tile }} display: flex; align-items: center; justify-content: center; font-size: 13px; border-style: dashed;">📄 فتح الفاتورة</div>
                                    @endif
                                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px; line-height: 1.4;">{{ $expense->title }}</div>
                                    <div style="{{ $muted }}">
                                        {{ $expense->expense_date?->format('Y-m-d') }} · {{ number_format((float) $expense->total_amount_billed, 2) }} ج.م
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @empty
        <div style="text-align: center; padding: 24px; opacity: .65; font-size: 14px;">
            لا توجد صور بعد. ستظهر هنا صور الفحص والإنجاز وصور الفواتير أولاً بأول.
        </div>
    @endforelse
</div>
