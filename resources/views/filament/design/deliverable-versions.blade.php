{{-- Version history of a design deliverable. Expects $deliverable (with versions.creator, versions.decider). --}}
<div dir="rtl" style="display: flex; flex-direction: column; gap: 14px; font-size: 13px;">
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <span style="padding: 4px 10px; border-radius: 999px; background: rgba(148,163,184,.15);">الحالة: <b>{{ $deliverable->status->getLabel() }}</b></span>
        <span style="padding: 4px 10px; border-radius: 999px; background: rgba(148,163,184,.15);">التعديلات: <b>{{ $deliverable->revisionsLabel() }}</b></span>
        @if (! is_null($deliverable->revisionsLeft()))
            <span style="padding: 4px 10px; border-radius: 999px; background: rgba(245,158,11,.15);">باقي مجاني: <b>{{ $deliverable->revisionsLeft() }}</b></span>
        @endif
    </div>

    @if ($deliverable->staff_note)
        <div style="padding: 10px 12px; border-radius: 8px; background: rgba(245,158,11,.12);">ملاحظة من الشركة: {{ $deliverable->staff_note }}</div>
    @endif

    @forelse ($deliverable->versions->sortByDesc('version_no') as $version)
        @continue($onlySent ?? false ? $version->sent_at === null : false)
        <div style="border: 1px solid rgba(148,163,184,.3); border-radius: 10px; padding: 12px;">
            <div style="display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                <b>نسخة {{ $version->version_no }}@if ($version->version_no > 1) (تعديل {{ $version->version_no - 1 }})@endif @if ($version->is_extra_revision) <span style="color: #dc2626;">– زيادة عن المجاني</span>@endif</b>
                <span style="opacity: .7;">{{ $version->sent_at ? 'اتبعتت '.$version->sent_at->format('d/m/Y H:i') : 'لسه ماتبعتتش' }}</span>
            </div>
            @if ($version->notes)
                <div style="margin-bottom: 8px;">{{ $version->notes }}</div>
            @endif
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                @foreach ($version->fileLinks() as $file)
                    <a href="{{ $file['url'] }}" target="_blank" style="display: inline-flex; flex-direction: column; align-items: center; gap: 4px; padding: 6px; border-radius: 8px; background: rgba(148,163,184,.12); max-width: 160px; text-decoration: none;">
                        @if ($file['is_image'])
                            <img src="{{ $file['url'] }}" alt="" style="width: 148px; height: 100px; object-fit: cover; border-radius: 6px;">
                        @endif
                        <span style="font-size: 11px; color: #2563eb; word-break: break-all;">{{ $file['name'] }}</span>
                    </a>
                @endforeach
            </div>
            @if ($version->client_decision)
                <div style="margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: {{ $version->client_decision === 'approved' ? 'rgba(16,185,129,.12)' : 'rgba(245,158,11,.12)' }};">
                    {{ $version->client_decision === 'approved' ? '✅ موافقة' : '✏️ طلب تعديل' }}
                    — {{ $version->decider?->name }} · {{ $version->decided_at?->format('d/m/Y H:i') }}
                    @if ($version->client_comment)<div style="margin-top: 4px;">{{ $version->client_comment }}</div>@endif
                </div>
            @endif
        </div>
    @empty
        <div style="padding: 20px; text-align: center; opacity: .7;">مفيش نسخ لسه.</div>
    @endforelse
</div>
