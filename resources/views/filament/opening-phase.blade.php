@if (auth()->check() && \App\Support\OpeningPhase::active())
    <div style="margin: 0 0 1rem; padding: 0.85rem 1rem; border: 1px solid #b45309; border-radius: 0.75rem; background: #fff7ed; color: #7c2d12;">
        المنظومة في مرحلة الرصيد الإفتتاحي. العمليات متوقفة حتى تكتمل الأرصدة ويطابقها مستخدمو الشركة، ثم ينهي المدير العام المرحلة من إعدادات الشركة.
    </div>
@endif
@if (auth()->check() && \App\Support\WorkDayGate::blocksOperations())
    <div style="margin: 0 0 1rem; padding: 0.85rem 1rem; border: 1px solid #b91c1c; border-radius: 0.75rem; background: #fef2f2; color: #7f1d1d;">
        {{ \App\Support\WorkDayGate::message() }}
    </div>
@endif
