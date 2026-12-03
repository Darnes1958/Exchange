@php
    $shown = fn (?string $value): string => $value === null ? '—' : $value;
@endphp

<div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0.45rem;">
    <div style="border-radius:0.7rem;padding:0.4rem 0.7rem;background:color-mix(in srgb, currentColor 6%, transparent);">
        <div style="font-size:.72rem;opacity:.75;">كمية الدولار</div>
        <div style="font-size:1.05rem;font-weight:700;direction:ltr;text-align:right;">{{ $shown($quantity ?? null) }}</div>
    </div>
    <div style="border-radius:0.7rem;padding:0.4rem 0.7rem;background:color-mix(in srgb, currentColor 6%, transparent);">
        <div style="font-size:.72rem;opacity:.75;">مبلغ الحساب المصرفي</div>
        <div style="font-size:1.05rem;font-weight:700;direction:ltr;text-align:right;">{{ $shown($bank ?? null) }}</div>
    </div>
    <div style="border-radius:0.7rem;padding:0.4rem 0.7rem;background:color-mix(in srgb, currentColor 6%, transparent);">
        <div style="font-size:.72rem;opacity:.75;">الكاش المسلّم</div>
        <div style="font-size:1.05rem;font-weight:700;direction:ltr;text-align:right;">{{ $shown($cash ?? null) }}</div>
    </div>
</div>
