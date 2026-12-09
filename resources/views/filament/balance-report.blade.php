@php
    $format = function (float $amount): string {
        return number_format($amount, 3, '.', ',');
    };
    $formatPrice = function (?float $price): string {
        return $price === null ? '—' : number_format($price, 6, '.', ',');
    };
    $cell = 'padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);';
    $number = 'direction:ltr;text-align:right;font-variant-numeric:tabular-nums;';
@endphp

<div class="balance-report" style="overflow:auto;">
    <label style="display:inline-flex;align-items:center;gap:.5rem;margin-bottom:1rem;font-weight:600;cursor:pointer;">
        <input type="checkbox" wire:model.live="includeZeroBalances">
        إظهار الأرصدة الصفرية
    </label>
    <table style="width:100%;border-collapse:collapse;min-width:52rem;">
        <thead>
            <tr>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">البيان</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">العملة</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الرصيد المنقول</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الرصيد</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">السعر</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">المقابل بالدينار</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sections as $section)
                <tr>
                    <td colspan="6" style="padding:.75rem .85rem .35rem;font-weight:700;background:color-mix(in srgb, currentColor 6%, transparent);">
                        {{ $section['title'] }}
                        @if (filled($section['note']))
                            <div style="font-weight:400;font-size:.8rem;opacity:.75;margin-top:.15rem;">{{ $section['note'] }}</div>
                        @endif
                    </td>
                </tr>
                @forelse ($section['rows'] as $row)
                    <tr>
                        <td style="{{ $cell }}">{{ $row['name'] }}</td>
                        <td style="{{ $cell }}">{{ $row['currency'] }}</td>
                        <td style="{{ $cell }}{{ $number }}{{ $row['opening'] < 0 ? 'color:#dc2626;font-weight:700;' : '' }}">{{ $format($row['opening']) }}</td>
                        <td style="{{ $cell }}{{ $number }}{{ $row['current'] < 0 ? 'color:#dc2626;font-weight:700;' : '' }}">{{ $format($row['current']) }}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $formatPrice($row['price']) }}</td>
                        <td style="{{ $cell }}{{ $number }}{{ ($row['lyd'] ?? 0) < 0 ? 'color:#dc2626;font-weight:700;' : '' }}">{{ $row['lyd'] === null ? '—' : $format($row['lyd']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="{{ $cell }}opacity:.7;">لا توجد أرصدة</td>
                    </tr>
                @endforelse
                @if ($section['rows'] !== [])
                    <tr>
                        <td colspan="5" style="{{ $cell }}font-weight:700;">المجموع</td>
                        <td style="{{ $cell }}{{ $number }}font-weight:700;{{ $section['lyd_total'] < 0 ? 'color:#dc2626;' : '' }}">{{ $format($section['lyd_total']) }}</td>
                    </tr>
                @endif
            @empty
                <tr>
                    <td colspan="6" style="padding:.85rem;">لا توجد أرصدة</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" style="padding:.85rem .85rem .35rem;font-weight:800;border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);">الإجمالي</td>
            </tr>
            @forelse ($totals as $total)
                <tr>
                    <td style="padding:.6rem .85rem;font-weight:700;">الإجمالي</td>
                    <td style="padding:.6rem .85rem;font-weight:700;">{{ $total['currency'] }}</td>
                    <td style="padding:.6rem .85rem;font-weight:800;{{ $number }}{{ $total['opening'] < 0 ? 'color:#dc2626;' : '' }}">{{ $format($total['opening']) }}</td>
                    <td style="padding:.6rem .85rem;font-weight:800;{{ $number }}{{ $total['current'] < 0 ? 'color:#dc2626;' : '' }}">{{ $format($total['current']) }}</td>
                    <td></td>
                    <td></td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="padding:.55rem .85rem;opacity:.7;">لا توجد أرصدة</td>
                </tr>
            @endforelse
            <tr>
                <td colspan="5" style="padding:.85rem;font-weight:800;border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);">رأس المال</td>
                <td style="padding:.85rem;font-weight:800;{{ $number }}border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);{{ $capital < 0 ? 'color:#dc2626;' : '' }}">{{ $format($capital) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
