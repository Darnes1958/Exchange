@php
    use App\Models\Currency;
@endphp

<div style="display:flex;flex-wrap:wrap;gap:.75rem;">
    @foreach ([['LYD', 'دينار ليبي', $this->balances()['lyd']], ['USD', 'دولار أمريكي', $this->balances()['usd']]] as [$code, $name, $amount])
        <div style="display:flex;align-items:center;gap:.65rem;padding:.85rem 1.1rem;border:1px solid color-mix(in srgb, currentColor 14%, transparent);border-radius:.75rem;min-width:16rem;">
            <span>{!! Currency::flagMarkup($code) !!}</span>
            <span>
                <span style="display:block;font-size:.8rem;opacity:.7;">رصيد الخزينة — {{ $name }}</span>
                <span style="display:inline-block;direction:ltr;font-size:1.35rem;font-weight:800;font-variant-numeric:tabular-nums;">{{ $amount }}</span>
            </span>
        </div>
    @endforeach
</div>
