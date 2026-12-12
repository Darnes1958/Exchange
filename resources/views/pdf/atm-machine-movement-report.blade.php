@php
    $format = function (?float $amount): string {
        if ($amount === null) {
            return '—';
        }

        return number_format($amount, 3, '.', ',');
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
        .note { font-size: 9px; color: #4b5563; margin: 0 0 8px; }
    </style>
</head>
<body>
    <h1>تقرير حركة ماكينة</h1>
    <p class="meta">
        الماكينة: {{ $report['machine'] }}
        @if ($report['branch'])
            — الفرع: {{ $report['branch'] }}
        @endif
        — العملة: {{ $report['currency'] }}
        — تاريخ الطباعة: {{ $printedAt }}
        @if ($report['from'] || $report['to'])
            — الفترة:
            {{ $report['from'] ?? '—' }}
            إلى
            {{ $report['to'] ?? '—' }}
        @endif
    </p>

    <p class="note">
        الرصيد المخزّن للماكينة: {{ $format($report['stored']) }} $
        — كل سحبة بإجمالي الدولار ثم مصروف العمولة، ثم دفع الكاش وتحويل المكتب.
    </p>

    <table class="summary">
        <tr>
            <td>
                <div class="label">رصيد منقول</div>
                <div class="value num {{ $report['opening'] < 0 ? 'neg' : '' }}">{{ $format($report['opening']) }}</div>
            </td>
            <td>
                <div class="label">الوارد</div>
                <div class="value num">{{ $format($report['inbound_total']) }}</div>
            </td>
            <td>
                <div class="label">الصادر</div>
                <div class="value num">{{ $format($report['outbound_total']) }}</div>
            </td>
            <td>
                <div class="label">الرصيد</div>
                <div class="value num {{ $report['closing'] < 0 ? 'neg' : '' }}">{{ $format($report['closing']) }}</div>
            </td>
        </tr>
    </table>

    <table class="movements">
        <thead>
            <tr>
                <th>التاريخ</th>
                <th>النوع</th>
                <th>البيان</th>
                <th>الوارد</th>
                <th>الصادر</th>
                <th>الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['kind'] }}</td>
                    <td>{{ $row['title'] }}</td>
                    <td class="num">{{ $row['inbound'] > 0 ? $format($row['inbound']) : '—' }}</td>
                    <td class="num">{{ $row['outbound'] > 0 ? $format($row['outbound']) : '—' }}</td>
                    <td class="num {{ $row['balance'] < 0 ? 'neg' : '' }}">{{ $format($row['balance']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">لا حركات في هذه الفترة.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
