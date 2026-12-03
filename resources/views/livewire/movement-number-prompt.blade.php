<div>
    @if ($serials !== [])
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="movement-number-title"
            wire:key="cashier-movement-number"
            x-data
            x-on:keydown.escape.window.prevent
            x-on:keydown.enter.window.prevent
            style="position: fixed; inset: 0; z-index: 10000; display: flex; align-items: center; justify-content: center; background: rgba(15, 23, 42, 0.72); padding: 1.5rem;"
        >
            <div style="width: min(32rem, 100%); background: #fff; color: #0f172a; border-radius: 1rem; padding: 2rem 1.75rem; text-align: center; box-shadow: 0 25px 50px rgba(0, 0, 0, 0.35);">
                <div id="movement-number-title" style="font-size: 1.15rem; font-weight: 700; margin-bottom: 1.25rem;">
                    {{ count($serials) > 1 ? 'أرقام الحركة' : 'رقم الحركة' }}
                </div>
                <div style="display: flex; flex-direction: column; gap: 1.25rem;">
                    @foreach ($serials as $item)
                        <div wire:key="movement-serial-{{ $item['serial'] }}">
                            <div dir="ltr" style="font-size: 3.25rem; font-weight: 800; letter-spacing: 0.08em; line-height: 1.1; user-select: all;">{{ $item['serial'] }}</div>
                            @if (filled($item['title'] ?? null))
                                <div style="margin-top: 0.45rem; color: #475569; font-size: 0.95rem;">{{ $item['title'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <p style="margin: 1.25rem 0 0; color: #64748b; font-size: 0.92rem;">اكتب الرقم على ورقة المعاملة، ثم اضغط موافق.</p>
                <button
                    type="button"
                    wire:click="confirm"
                    style="margin-top: 1.5rem; background: #d97706; color: #fff; border: 0; border-radius: 0.75rem; padding: 0.85rem 2.75rem; font-size: 1.05rem; font-weight: 700; cursor: pointer;"
                >
                    موافق
                </button>
            </div>
        </div>
    @endif
</div>
