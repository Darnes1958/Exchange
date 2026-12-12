@php
    $format = function (?float $amount): string {
        if ($amount === null) {
            return '—';
        }

        return \App\Support\Numbers::format($amount, 3);
    };
    $cell = 'padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);white-space:nowrap;';
    $number = 'text-align:right;font-variant-numeric:tabular-nums;';
    $negative = fn (float $amount): string => $amount < 0 ? 'color:#dc2626;font-weight:700;' : '';
    $amountHtml = function (?float $amount) use ($format, $negative): string {
        if ($amount === null) {
            return '—';
        }

        return '<span dir="ltr" style="display:inline-block;min-width:8.5rem;white-space:nowrap;'.$negative($amount).'">'.$format($amount).'</span>';
    };
@endphp

<div style="overflow-x:auto;max-width:100%;">
    @unless ($report)
        <p style="padding:.85rem;opacity:.75;">اختر الماكينة لعرض الحركة.</p>
    @else
        <div style="padding:.35rem .85rem 1rem;">
            <div style="font-size:1.1rem;font-weight:800;">{{ $report['machine'] }}</div>
            @if ($report['branch'])
                <div style="margin-top:.25rem;opacity:.75;">الفرع: {{ $report['branch'] }}</div>
            @endif
            <div style="margin-top:.35rem;display:inline-flex;align-items:center;gap:.45rem;">
                {!! $report['flag'] !!}
                <span>USD</span>
                <span style="opacity:.75;">الرصيد المخزّن:</span>
                {!! $amountHtml($report['stored']) !!}
            </div>
            <div style="margin-top:.35rem;font-size:.85rem;opacity:.75;">
                كل سحبة تُسجَّل بإجمالي الدولار ثم مصروف عمولة السحب؛ الرصيد بعدهما هو الصافي، ثم يخصم دفع الكاش وتحويل المكتب.
            </div>
            <div style="margin-top:.75rem;display:flex;flex-wrap:wrap;gap:.65rem;">
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 12%, transparent);border-radius:.65rem;">
                    <div style="opacity:.7;font-size:.8rem;">رصيد منقول</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['opening']) !!}</div>
                </div>
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 12%, transparent);border-radius:.65rem;">
                    <div style="opacity:.7;font-size:.8rem;">الوارد</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['inbound_total']) !!}</div>
                </div>
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 12%, transparent);border-radius:.65rem;">
                    <div style="opacity:.7;font-size:.8rem;">الصادر</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['outbound_total']) !!}</div>
                </div>
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 18%, transparent);border-radius:.65rem;background:color-mix(in srgb, currentColor 6%, transparent);">
                    <div style="opacity:.7;font-size:.8rem;">الرصيد</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['closing']) !!}</div>
                </div>
            </div>
        </div>

        <table style="width:max-content;min-width:100%;border-collapse:collapse;">
            <thead>
                <tr>
                    @foreach (['التاريخ', 'النوع', 'البيان', 'الوارد', 'الصادر', 'الرصيد'] as $heading)
                        <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr>
                        <td style="{{ $cell }}">{{ $row['date'] }}</td>
                        <td style="{{ $cell }}">{{ $row['kind'] }}</td>
                        <td style="{{ $cell }}">{{ $row['title'] }}</td>
                        <td style="{{ $cell }}{{ $number }}">{!! $row['inbound'] > 0 ? $amountHtml($row['inbound']) : '—' !!}</td>
                        <td style="{{ $cell }}{{ $number }}">{!! $row['outbound'] > 0 ? $amountHtml($row['outbound']) : '—' !!}</td>
                        <td style="{{ $cell }}{{ $number }}">{!! $amountHtml($row['balance']) !!}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="{{ $cell }}opacity:.7;">لا حركات في هذه الفترة.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endunless
</div>
