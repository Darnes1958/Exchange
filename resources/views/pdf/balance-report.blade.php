@php
    $format = function (float $amount): string {
        return number_format($amount, 3, '.', ',');
    };
    $formatPrice = function (?float $price): string {
        return $price === null ? '—' : number_format($price, 6, '.', ',');
    };
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans, sans-serif; font-size: 11px; color: #111827; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .meta { font-size: 10px; color: #4b5563; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f3f4f6; text-align: right; padding: 6px 8px; border-bottom: 2px solid #9ca3af; }
        td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .section { background: #e5e7eb; font-weight: bold; }
        .note { font-weight: normal; font-size: 9px; color: #4b5563; }
        .num { direction: ltr; text-align: right; }
        .neg { color: #dc2626; font-weight: bold; }
        .total { font-weight: bold; background: #f9fafb; }
        .capital { font-weight: bold; font-size: 13px; border-top: 2px solid #111827; }
    </style>
</head>
<body>
    <h1>تقرير الأرصدة</h1>
    <p class="meta">تاريخ الطباعة: {{ $printedAt }}@if (empty($includeZeroBalances)) — الأرصدة الصفرية مخفية @endif</p>
    <table>
        <thead>
            <tr>
                <th>البيان</th>
                <th>العملة</th>
                <th>الرصيد المنقول</th>
                <th>الرصيد</th>
                <th>السعر</th>
                <th>المقابل بالدينار</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sections as $section)
                <tr>
                    <td class="section" colspan="6">
                        {{ $section['title'] }}
                        @if (filled($section['note']))
                            <div class="note">{{ $section['note'] }}</div>
                        @endif
                    </td>
                </tr>
                @forelse ($section['rows'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['currency'] }}</td>
                        <td class="num {{ $row['opening'] < 0 ? 'neg' : '' }}">{{ $format($row['opening']) }}</td>
                        <td class="num {{ $row['current'] < 0 ? 'neg' : '' }}">{{ $format($row['current']) }}</td>
                        <td class="num">{{ $formatPrice($row['price']) }}</td>
                        <td class="num {{ ($row['lyd'] ?? 0) < 0 ? 'neg' : '' }}">{{ $row['lyd'] === null ? '—' : $format($row['lyd']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">لا توجد أرصدة</td>
                    </tr>
                @endforelse
                @if ($section['rows'] !== [])
                    <tr class="total">
                        <td colspan="5">المجموع</td>
                        <td class="num {{ $section['lyd_total'] < 0 ? 'neg' : '' }}">{{ $format($section['lyd_total']) }}</td>
                    </tr>
                @endif
            @empty
                <tr>
                    <td colspan="6">لا توجد أرصدة</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" class="total">الإجمالي</td>
            </tr>
            @foreach ($totals as $total)
                <tr class="total">
                    <td>الإجمالي</td>
                    <td>{{ $total['currency'] }}</td>
                    <td class="num {{ $total['opening'] < 0 ? 'neg' : '' }}">{{ $format($total['opening']) }}</td>
                    <td class="num {{ $total['current'] < 0 ? 'neg' : '' }}">{{ $format($total['current']) }}</td>
                    <td></td>
                    <td></td>
                </tr>
            @endforeach
            <tr>
                <td class="capital" colspan="5">رأس المال</td>
                <td class="capital num {{ $capital < 0 ? 'neg' : '' }}">{{ $format($capital) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
