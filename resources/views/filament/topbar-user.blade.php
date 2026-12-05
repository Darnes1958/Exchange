@php
    $user = auth()->user();
@endphp

@if ($user instanceof \App\Models\User)
    <div style="font-weight:700;font-size:.95rem;line-height:1.3;white-space:nowrap;">
        {{ $user->screenTitle() }}
    </div>
@endif
