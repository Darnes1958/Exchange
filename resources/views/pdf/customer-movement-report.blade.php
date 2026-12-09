@php
    $format = function (?float $amount): string {
        if ($amount === null) {
            return '—';
        }

        return number_format($amount, 3, '.', ',');
    };
    $formatRate = function (?float $rate): string {
        return $rate === null ? '—' : number_format($rate, 3, '.', ',');
    };
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans, sans-serif; font-size: 10px; color: #111827; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .meta { font-size: 10px; color: #4b5563; margin: 0 0 10px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #d1d5db; padding: 6px 8px; vertical-align: top; }
        .summary .label { font-size: 9px; color: #4b5563; }
        .summary .value { font-weight: bold; font-size: 12px; margin-top: 2px; }
        table.movements { width: 100%; border-collapse: collapse; }
        th { background: #f3f4f6; text-align: right; padding: 5px 6px; border-bottom: 2px solid #9ca3af; }
        td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .num { direction: ltr; text-align: right; }
        .neg { color: #dc2626; font-weight: bold; }
        .strong { font-weight: bold; }
        .totals { font-weight: bold; background: #f9fafb; border-top: 2px solid #111827; }
        .note { font-size: 9px; color: #4b5563; margin: 0 0 8px; }
    </style>
</head>
<body>
    <h1>تقرير حركة زبون</h1>
    <p class="meta">
        الزبون: {{ $report['customer']['name'] }}
        @if (filled($report['customer']['phone']))
            — الهاتف: {{ $report['customer']['phone'] }}
        @endif
        — تاريخ الطباعة: {{ $printedAt }}
        @if ($report['from'] || $report['to'])
            — الفترة:
            {{ $report['from'] ?? '—' }}
            إلى
            {{ $report['to'] ?? '—' }}
        @endif
    </p>

    @if ($report['balances'] !== [])
        <p class="note">
            الأرصدة الحالية:
            @foreach ($report['balances'] as $balance)
                {{ $balance['currency'] }} {{ $format($balance['current']) }}@if (! $loop->last) ، @endif
            @endforeach
        </p>
    @endif

    <table class="summary">
        <tr>
            <td>
                <div class="label">رصيد منقول</div>
                <div class="value num {{ $report['opening'] < 0 ? 'neg' : '' }}">{{ $format($report['opening']) }}</div>
            </td>
            <td>
                <div class="label">مجموع مدين</div>
                <div class="value num">{{ $format($report['debit_total']) }}</div>
            </td>
            <td>
                <div class="label">مجموع دائن</div>
                <div class="value num">{{ $format($report['credit_total']) }}</div>
            </td>
            <td>
                <div class="label">رصيد نهائي</div>
                <div class="value num {{ $report['closing'] < 0 ? 'neg' : '' }}">{{ $format($report['closing']) }}</div>
            </td>
        </tr>
    </table>
    <p class="note">المدين يعني أن الزبون مدين للشركة، والدائن يعني أن الشركة مدينة للزبون. المبالغ بالدينار الليبي.</p>

    <table class="movements">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>الحركة</th>
                <th>النوع</th>
                <th>البيان</th>
                <th>العملة</th>
                <th>الكمية</th>
                <th>السعر</th>
                <th>مدين</th>
                <th>دائن</th>
                <th>الرصيد</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $report['from'] ?? '—' }}</td>
                <td>—</td>
                <td>رصيد</td>
                <td>رصيد منقول</td>
                <td>LYD</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num strong {{ $report['opening'] < 0 ? 'neg' : '' }}">{{ $format($report['opening']) }}</td>
            </tr>
            @forelse ($report['rows'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['serial'] ?: '—' }}</td>
                    <td>{{ $row['kind'] }}</td>
                    <td>{{ $row['title'] }}</td>
                    <td>{{ $row['currency'] ?: '—' }}</td>
                    <td class="num">{{ $row['quantity'] === null ? '—' : $format($row['quantity']) }}</td>
                    <td class="num">{{ $formatRate($row['rate']) }}</td>
                    <td class="num">{{ $row['debit'] > 0 ? $format($row['debit']) : '—' }}</td>
                    <td class="num">{{ $row['credit'] > 0 ? $format($row['credit']) : '—' }}</td>
                    <td class="num strong {{ $row['balance'] < 0 ? 'neg' : '' }}">{{ $format($row['balance']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10">لا توجد حركات في الفترة المحددة</td>
                </tr>
            @endforelse
            <tr>
                <td>{{ $report['to'] ?? '—' }}</td>
                <td>—</td>
                <td class="strong">رصيد</td>
                <td class="strong">رصيد نهائي</td>
                <td>LYD</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num strong {{ $report['closing'] < 0 ? 'neg' : '' }}">{{ $format($report['closing']) }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td class="totals" colspan="7">مجموع الحركات</td>
                <td class="totals num">{{ $format($report['debit_total']) }}</td>
                <td class="totals num">{{ $format($report['credit_total']) }}</td>
                <td class="totals num {{ $report['closing'] < 0 ? 'neg' : '' }}">{{ $format($report['closing']) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
