<?php

namespace App\Filament\Resources\AtmExternalAccounts\Pages;

use App\Filament\Resources\AtmExternalAccounts\AtmExternalAccountResource;
use App\Models\AtmExternalAccount;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditAtmExternalAccount extends EditRecord
{
    protected static string $resource = AtmExternalAccountResource::class;

    private mixed $linkedMachineId = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->getRecord()->ensureFixedBalances();
        $this->getRecord()->loadMissing('machine');

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->linkedMachineId = $data['atm_machine_id'] ?? null;
        unset($data['atm_machine_id']);

        return $data;
    }

    protected function afterSave(): void
    {
        $account = $this->record;

        if (! $account instanceof AtmExternalAccount) {
            return;
        }

        $user = Auth::user();
        $account->syncLinkedMachine(
            $this->linkedMachineId,
            $user instanceof User ? $user : null,
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
