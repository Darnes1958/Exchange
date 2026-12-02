<x-filament-panels::page>
    {{ $this->content }}

    <div wire:key="customer-movement-{{ $this->data['customer_id'] ?? 'none' }}-{{ $this->data['from'] ?? '' }}-{{ $this->data['to'] ?? '' }}">
        @include('filament.customer-movement-report', ['report' => $this->report()])
    </div>
</x-filament-panels::page>
