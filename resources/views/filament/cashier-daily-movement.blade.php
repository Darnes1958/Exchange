@php
    use App\Enums\DailyMovementKind;
    use App\Support\Numbers;

    $number = 'direction:ltr;display:inline-block;font-variant-numeric:tabular-nums;';
    $card = 'display:flex;flex-wrap:wrap;align-items:center;gap:.45rem  .7rem;padding:.85rem 1rem;border:1px solid color-mix(in srgb, currentColor 14%, transparent);border-radius:.75rem;margin-bottom:.75rem;';
    $cell = 'padding:.55rem .85rem;border-bottom:1px solid color-mix(in srgb, currentColor 10%, transparent);';
    $format = fn (float $amount): string => Numbers::format($amount, 3);
@endphp

<div>
    @if ($day)
        <div style="margin-bottom:.85rem;font-weight:700;">
            يوم العمل {{ $day->work_date?->format('Y-m-d') }}
        </div>
    @else
        <div style="margin-bottom:1rem;opacity:.75;">لا يوجد يوم عمل مفتوح.</div>
    @endif

    @forelse ($rows as $row)
        <div style="{{ $card }}">
            <span>{!! $row['flag'] !!}</span>
            <span>العهدة</span>
            <span style="{{ $number }}">{{ $format($row['custody']) }}</span>
            <span>+</span>
            <span>الوارد</span>
            <span style="{{ $number }}">{{ $format($row['inbound']) }}</span>
            <span>−</span>
            <span>الصادر</span>
            <span style="{{ $number }}">{{ $format($row['outbound']) }}</span>
            <span>=</span>
            <span style="font-weight:800;">الرصيد</span>
            <span style="{{ $number }}font-weight:800;">{{ $format($row['balance']) }}</span>
        </div>
    @empty
        @if ($day)
            <div style="margin-bottom:1rem;opacity:.75;">لا رصيد في الخزينة.</div>
        @endif
    @endforelse

    <div style="overflow:auto;margin-top:.5rem;">
        <table style="width:100%;border-collapse:collapse;min-width:48rem;">
            <thead>
                <tr>
                    @foreach (['الحركة', 'الوقت', 'النوع', 'البيان', 'العملة', 'المبلغ'] as $heading)
                        <th style="text-align:right;padding:.7rem .85rem;border-bottom:2px solid color-mix(in srgb, currentColor 25%, transparent);">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($movements as $movement)
                    <tr>
                        <td style="{{ $cell }}">{{ $movement->serial }}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $movement->created_at?->format('H:i:s') }}</td>
                        <td style="{{ $cell }}">{{ $movement->kind instanceof DailyMovementKind ? $movement->kind->label() : (DailyMovementKind::tryFrom((string) $movement->kind)?->label() ?? '') }}</td>
                        <td style="{{ $cell }}">{{ $movement->title }}</td>
                        <td style="{{ $cell }}">{!! $movement->currencyFlagHtml() !!}</td>
                        <td style="{{ $cell }}{{ $number }}">{{ $movement->amount === null ? '—' : Numbers::format($movement->amount, 3) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="{{ $cell }}opacity:.7;">لا حركات لهذا اليوم.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
