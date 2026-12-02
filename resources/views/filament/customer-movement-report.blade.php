@php
    $format = function (?float $amount): string {
        if ($amount === null) {
            return '—';
        }

        return \App\Support\Numbers::format($amount, 3);
    };
    $formatRate = function (?float $rate): string {
        return $rate === null ? '—' : \App\Support\Numbers::format($rate, 3);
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

<div class="customer-movement-report" style="overflow-x:auto;max-width:100%;">
    @unless ($report)
        <p style="padding:.85rem;opacity:.75;">اختر زبوناً لعرض حركته.</p>
    @else
        <div style="padding:.35rem .85rem 1rem;">
            <div style="font-size:1.1rem;font-weight:800;">{{ $report['customer']['name'] }}</div>
            @if (filled($report['customer']['phone']))
                <div style="opacity:.75;margin-top:.15rem;">الهاتف: {{ $report['customer']['phone'] }}</div>
            @endif
            @if ($report['balances'] !== [])
                <div style="margin-top:.65rem;font-size:.9rem;">
                    <span style="font-weight:700;">الأرصدة الحالية:</span>
                    @foreach ($report['balances'] as $balance)
                        <span style="margin-inline-start:.75rem;">
                            {{ $balance['currency'] }}
                            {!! $amountHtml($balance['current']) !!}
                        </span>
                    @endforeach
                </div>
            @endif
            <div style="margin-top:.75rem;display:flex;flex-wrap:wrap;gap:.65rem;">
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 12%, transparent);border-radius:.65rem;">
                    <div style="opacity:.7;font-size:.8rem;">رصيد منقول</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['opening']) !!}</div>
                </div>
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 12%, transparent);border-radius:.65rem;">
                    <div style="opacity:.7;font-size:.8rem;">مجموع مدين</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['debit_total']) !!}</div>
                </div>
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 12%, transparent);border-radius:.65rem;">
                    <div style="opacity:.7;font-size:.8rem;">مجموع دائن</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['credit_total']) !!}</div>
                </div>
                <div style="flex:1 1 10rem;padding:.7rem .85rem;border:1px solid color-mix(in srgb, currentColor 18%, transparent);border-radius:.65rem;background:color-mix(in srgb, currentColor 6%, transparent);">
                    <div style="opacity:.7;font-size:.8rem;">رصيد نهائي</div>
                    <div style="margin-top:.2rem;font-weight:800;">{!! $amountHtml($report['closing']) !!}</div>
                </div>
            </div>
            <div style="margin-top:.45rem;font-size:.8rem;opacity:.75;">
                المدين يعني أن الزبون مدين للشركة، والدائن يعني أن الشركة مدينة للزبون. المبالغ بالدينار الليبي.
            </div>
        </div>

        <table style="width:max-content;min-width:100%;border-collapse:collapse;">
            <thead>
                <tr>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">التاريخ</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الحركة</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">النوع</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">البيان</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">العملة</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">الكمية</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">السعر</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">مدين</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">دائن</th>
                    <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);min-width:9rem;">الرصيد</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="{{ $cell }}">{{ $report['from'] ?? '—' }}</td>
                    <td style="{{ $cell }}">—</td>
                    <td style="{{ $cell }}">رصيد</td>
                    <td style="{{ $cell }}">رصيد منقول</td>
                    <td style="{{ $cell }}">LYD</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}font-weight:700;">{!! $amountHtml($report['opening']) !!}</td>
                </tr>
                @forelse ($report['rows'] as $row)
                    <tr>
                        <td style="{{ $cell }}">{{ $row['date'] }}</td>
                        <td style="{{ $cell }}">{{ $row['serial'] ?: '—' }}</td>
                        <td style="{{ $cell }}">{{ $row['kind'] }}</td>
                        <td style="{{ $cell }}">{{ $row['title'] }}</td>
                        <td style="{{ $cell }}">{{ $row['currency'] ?: '—' }}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $row['quantity'] === null ? '—' : $format($row['quantity']) }}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $formatRate($row['rate']) }}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $row['debit'] > 0 ? $format($row['debit']) : '—' }}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $row['credit'] > 0 ? $format($row['credit']) : '—' }}</td>
                        <td style="{{ $cell }}{{ $number }}font-weight:700;">{!! $amountHtml($row['balance']) !!}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" style="{{ $cell }}opacity:.7;">لا توجد حركات في الفترة المحددة</td>
                    </tr>
                @endforelse
                <tr>
                    <td style="{{ $cell }}">{{ $report['to'] ?? '—' }}</td>
                    <td style="{{ $cell }}">—</td>
                    <td style="{{ $cell }}font-weight:800;">رصيد</td>
                    <td style="{{ $cell }}font-weight:800;">رصيد نهائي</td>
                    <td style="{{ $cell }}">LYD</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}">—</td>
                    <td style="{{ $cell }}{{ $number }}font-weight:800;">{!! $amountHtml($report['closing']) !!}</td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="7" style="padding:.85rem;font-weight:800;border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);">مجموع الحركات</td>
                    <td style="padding:.85rem;font-weight:800;{{ $number }}border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);white-space:nowrap;">{{ $format($report['debit_total']) }}</td>
                    <td style="padding:.85rem;font-weight:800;{{ $number }}border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);white-space:nowrap;">{{ $format($report['credit_total']) }}</td>
                    <td style="padding:.85rem;font-weight:800;{{ $number }}border-top:2px solid color-mix(in srgb, currentColor 35%, transparent);white-space:nowrap;">{!! $amountHtml($report['closing']) !!}</td>
                </tr>
            </tfoot>
        </table>
    @endunless
</div>
