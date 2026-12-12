<x-filament-panels::page>
    {{ $this->content }}

    <div wire:key="atm-machine-movement-{{ $this->data['atm_machine_id'] ?? 'none' }}-{{ $this->data['from'] ?? '' }}-{{ $this->data['to'] ?? '' }}">
        @include('filament.atm-machine-movement-report', ['report' => $this->report()])
    </div>
</x-filament-panels::page>
