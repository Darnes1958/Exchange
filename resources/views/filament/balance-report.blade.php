@php
    $format = function (float $amount): string {
        return number_format($amount, 3, '.', ',');
    };
@endphp

<div class="balance-report" style="overflow:auto;">
    <table style="width:100%;border-collapse:collapse;min-width:42rem;">
        <thead>
            <tr>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">البيان</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">العملة</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الرصيد المنقول</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sections as $section)
                <tr>
                    <td colspan="4" style="padding:.75rem .85rem .35rem;font-weight:700;background:color-mix(in srgb, currentColor 6%, transparent);">
                        {{ $section['title'] }}
                        @if (filled($section['note']))
                            <div style="font-weight:400;font-size:.8rem;opacity:.75;margin-top:.15rem;">{{ $section['note'] }}</div>
                        @endif
                    </td>
                </tr>
                @forelse ($section['rows'] as $row)
                    <tr>
                        <td style="padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);">{{ $row['name'] }}</td>
                        <td style="padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);">{{ $row['currency'] }}</td>
                        <td style="padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);direction:ltr;text-align:right;font-variant-numeric:tabular-nums;{{ $row['opening'] < 0 ? 'color:#dc2626;font-weight:700;' : '' }}">{{ $format($row['opening']) }}</td>
                        <td style="padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);direction:ltr;text-align:right;font-variant-numeric:tabular-nums;{{ $row['current'] < 0 ? 'color:#dc2626;font-weight:700;' : '' }}">{{ $format($row['current']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);opacity:.7;">لا توجد أرصدة</td>
                    </tr>
                @endforelse
            @empty
                <tr>
                    <td colspan="4" style="padding:.85rem;">لا توجد أرصدة</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" style="padding:.85rem .85rem .35rem;font-weight:800;border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);">الإجمالي</td>
            </tr>
            @forelse ($totals as $total)
                <tr>
                    <td style="padding:.6rem .85rem;font-weight:700;">الإجمالي</td>
                    <td style="padding:.6rem .85rem;font-weight:700;">{{ $total['currency'] }}</td>
                    <td style="padding:.6rem .85rem;font-weight:800;direction:ltr;text-align:right;font-variant-numeric:tabular-nums;{{ $total['opening'] < 0 ? 'color:#dc2626;' : '' }}">{{ $format($total['opening']) }}</td>
                    <td style="padding:.6rem .85rem;font-weight:800;direction:ltr;text-align:right;font-variant-numeric:tabular-nums;{{ $total['current'] < 0 ? 'color:#dc2626;' : '' }}">{{ $format($total['current']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" style="padding:.55rem .85rem;opacity:.7;">لا توجد أرصدة</td>
                </tr>
            @endforelse
        </tfoot>
    </table>
</div>
