<?php

namespace App\Filament\Resources\CustodyHandovers\Pages;

use App\Enums\CustodyMovement;
use App\Filament\Resources\CustodyHandovers\CustodyHandoverResource;
use App\Models\CashierVault;
use App\Models\CustodyHandover;
use App\Models\User;
use App\Services\DailyCustodyService;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateCustodyHandover extends CreateRecord
{
    protected static string $resource = CustodyHandoverResource::class;

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $movement = '';

    #[Locked]
    public ?int $cashierVaultId = null;

    #[Locked]
    public ?int $handoverId = null;

    public function mount(): void
    {
        $this->authorizeAccess();

        $movement = CustodyMovement::tryFrom((string) request()->query('type'));

        if ($movement === CustodyMovement::Issue && WorkDayGate::blocksOperations()) {
            Notification::make()->title(WorkDayGate::message())->danger()->send();
            $this->redirect(static::getResource()::getUrl('index'));

            return;
        }

        if (! $movement instanceof CustodyMovement) {
            $this->redirect(static::getResource()::getUrl('index'));

            return;
        }

        $this->movement = $movement->value;
        $this->cashierVaultId = null;
        $this->handoverId = null;

        $cashierVaultId = (int) request()->query('cashier');
        $vault = $movement === CustodyMovement::Return && $cashierVaultId > 0
            ? CashierVault::query()->with('user')->whereKey($cashierVaultId)->where('is_active', true)->first()
            : null;

        if ($vault instanceof CashierVault) {
            $this->cashierVaultId = $vault->id;
            $handoverId = (int) request()->query('handover');
            $handover = $handoverId > 0 ? CustodyHandover::query()->find($handoverId) : null;
            $this->handoverId = $handover instanceof CustodyHandover && (int) $handover->cashier_vault_id === $vault->id
                ? $handover->id
                : null;
            $this->form->fill([
                'cashier_vault_id' => $vault->id,
                'lines' => CustodyHandoverResource::cashierVaultLines($vault->id, $this->handoverId),
            ]);
        } else {
            $this->fillForm();
        }
        $this->previousUrl = url()->previous();
    }

    public function getTitle(): string|Htmlable
    {
        $vault = $this->cashierVaultId
            ? CashierVault::query()->with('user')->find($this->cashierVaultId)
            : null;

        if ($this->movement === CustodyMovement::Return->value && $vault instanceof CashierVault) {
            $name = $vault->name.($vault->user ? ' — '.$vault->user->name : '');

            return $this->movementLabel().' — '.$name;
        }

        return $this->movementLabel();
    }

    public function getBreadcrumb(): string
    {
        return $this->movementLabel();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label($this->movementLabel());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = $this->movement;
        $data['source_handover_id'] = $this->movement === CustodyMovement::Return->value
            ? $this->handoverId
            : null;

        return $data;
    }

    public function movementLabel(): string
    {
        return CustodyMovement::tryFrom($this->movement)?->label() ?? 'عهدة';
    }

    protected function handleRecordCreation(array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        $user = auth()->user();

        try {
            return DailyCustodyService::handOver($data, is_array($lines) ? $lines : [], $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
