@php
    use App\Services\CashierVaultBalancesReport;
    use App\Support\Numbers;

    $cell = 'padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);';
    $currencyHead = 'text-align:center;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);white-space:nowrap;';
    $number = 'direction:ltr;text-align:center;font-variant-numeric:tabular-nums;white-space:nowrap;';
    $showBranch = ($report['branch'] ?? null) === null;
@endphp

<div class="cashier-vault-balances-report" style="overflow:auto;">
    <div style="display:flex;flex-wrap:wrap;gap:.75rem 1.5rem;align-items:baseline;margin-bottom:1rem;">
        <div style="font-weight:700;">
            @if (($report['branch']['name'] ?? null))
                فرع: {{ $report['branch']['name'] }}
            @else
                كل الفروع
            @endif
        </div>
        <div style="opacity:.75;font-size:.9rem;">
            لحظة العرض: <span dir="ltr" style="display:inline-block;font-variant-numeric:tabular-nums;">{{ $report['generated_at'] }}</span>
        </div>
    </div>

    <table style="width:100%;border-collapse:collapse;min-width:40rem;">
        <thead>
            <tr>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الصراف</th>
                <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الخزينة</th>
                @if ($showBranch)
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الفرع</th>
                @endif
                @foreach ($report['currencies'] as $currency)
                    <th style="{{ $currencyHead }}">
                        <span style="display:inline-flex;justify-content:center;width:100%;">{!! $currency['flag'] !!}</span>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr @style([
                    'opacity:.65' => ! $row['is_active'],
                ])>
                    <td style="{{ $cell }}">
                        {{ $row['cashier_name'] }}
                        @unless ($row['is_active'])
                            <span style="opacity:.7;font-size:.8rem;">(غير نشطة)</span>
                        @endunless
                    </td>
                    <td style="{{ $cell }}">{{ $row['vault_name'] }}</td>
                    @if ($showBranch)
                        <td style="{{ $cell }}">{{ $row['branch_name'] ?: '—' }}</td>
                    @endif
                    @foreach ($report['currencies'] as $currency)
                        @php $amount = (float) ($row['balances'][$currency['id']] ?? 0); @endphp
                        <td style="{{ $cell }}{{ $number }}{{ $amount < 0 ? 'color:#dc2626;font-weight:700;' : '' }}">
                            <span style="display:inline-block;min-width:4.5rem;">{{ CashierVaultBalancesReport::formatAmount($amount) }}</span>
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 2 + ($showBranch ? 1 : 0) + count($report['currencies']) }}" style="padding:.85rem;opacity:.7;">
                        لا توجد خزائن صرافين لهذا الفرع.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if ($report['rows'] !== [])
            <tfoot>
                <tr>
                    <td colspan="{{ 2 + ($showBranch ? 1 : 0) }}" style="padding:.7rem .85rem;font-weight:800;border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);">
                        الإجمالي
                    </td>
                    @foreach ($report['currencies'] as $currency)
                        @php $total = (float) ($report['totals'][$currency['id']] ?? 0); @endphp
                        <td style="padding:.7rem .85rem;font-weight:800;border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);{{ $number }}{{ $total < 0 ? 'color:#dc2626;' : '' }}">
                            <span style="display:inline-block;min-width:4.5rem;">{{ Numbers::format($total, 3) }}</span>
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</div>
