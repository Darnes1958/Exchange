<x-filament-panels::page>
    {{ $this->content }}

    <div wire:key="bank-statement-{{ $this->data['bank_account_id'] ?? 'none' }}-{{ $this->data['currency_id'] ?? 'none' }}-{{ $this->data['from'] ?? '' }}-{{ $this->data['to'] ?? '' }}">
        @include('filament.bank-account-statement', ['report' => $this->report()])
    </div>
</x-filament-panels::page>
