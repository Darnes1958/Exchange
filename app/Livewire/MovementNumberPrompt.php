<?php

namespace App\Livewire;

use App\Support\CashierMovementNotice;
use Livewire\Attributes\On;
use Livewire\Component;

class MovementNumberPrompt extends Component
{
    /**
     * @var list<array{serial: string, title: string}>
     */
    public array $serials = [];

    public function mount(): void
    {
        $this->serials = CashierMovementNotice::peek();
    }

    #[On('cashier-movement-number')]
    public function show(): void
    {
        $serials = CashierMovementNotice::peek();

        if ($serials !== []) {
            $this->serials = $serials;
        }
    }

    public function confirm(): void
    {
        CashierMovementNotice::clear();
        $this->serials = [];
    }

    public function render()
    {
        return view('livewire.movement-number-prompt');
    }
}
