{{-- Approved spending rows for a budget line (or unassigned). Expects $rows. --}}
@if ($rows->isEmpty())
    <p style="opacity:.7;">مفيش مصروفات معتمدة هنا لسه.</p>
@else
    <table style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
            <tr style="opacity:.7;">
                <th style="padding:6px;text-align:start;">التاريخ</th>
                <th style="padding:6px;text-align:start;">المصروف</th>
                <th style="padding:6px;text-align:start;">التفاصيل</th>
                <th style="padding:6px;text-align:end;">المبلغ</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr style="border-top:1px solid rgba(148,163,184,.2);">
                    <td style="padding:6px;white-space:nowrap;">{{ $row['date'] }}</td>
                    <td style="padding:6px;font-weight:700;">
                        @if ($row['url'])
                            <a href="{{ $row['url'] }}" target="_blank" style="color:#d97706;">{{ $row['title'] }}</a>
                        @else
                            {{ $row['title'] }}
                        @endif
                    </td>
                    <td style="padding:6px;opacity:.8;">{{ $row['detail'] }}</td>
                    <td style="padding:6px;text-align:end;white-space:nowrap;">{{ number_format($row['amount'], 2) }}</td>
                </tr>
            @endforeach
            <tr style="border-top:2px solid rgba(148,163,184,.4);font-weight:900;">
                <td colspan="3" style="padding:6px;">الإجمالي</td>
                <td style="padding:6px;text-align:end;">{{ number_format($rows->sum('amount'), 2) }}</td>
            </tr>
        </tbody>
    </table>
@endif
