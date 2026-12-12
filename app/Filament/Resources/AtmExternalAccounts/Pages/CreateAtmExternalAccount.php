<?php

namespace App\Filament\Resources\AtmExternalAccounts\Pages;

use App\Filament\Resources\AtmExternalAccounts\AtmExternalAccountResource;
use App\Models\AtmExternalAccount;
use App\Models\AtmExternalAccountBalance;
use App\Models\User;
use App\Support\OpeningPhase;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateAtmExternalAccount extends CreateRecord
{
    protected static string $resource = AtmExternalAccountResource::class;

    protected static bool $canCreateAnother = false;

    private mixed $linkedMachineId = null;

    protected function afterFill(): void
    {
        $state = $this->form->getRawState();
        $balances = $state['balances'] ?? [];
        $hasCurrencies = collect($balances)->contains(
            fn (mixed $row): bool => is_array($row) && filled($row['currency_id'] ?? null),
        );

        if ($hasCurrencies) {
            return;
        }

        $rows = AtmExternalAccount::defaultBalanceFormRows();

        if ($rows === []) {
            return;
        }

        $this->form->fill([
            ...$state,
            'balances' => $rows,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->linkedMachineId = $data['atm_machine_id'] ?? null;
        unset($data['atm_machine_id']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $account = $this->record;

        if (! $account instanceof AtmExternalAccount) {
            return;
        }

        $account->ensureFixedBalances();
        $this->applyOpeningBalancesFromForm($account);

        $user = Auth::user();
        $account->syncLinkedMachine(
            $this->linkedMachineId,
            $user instanceof User ? $user : null,
        );
    }

    private function applyOpeningBalancesFromForm(AtmExternalAccount $account): void
    {
        if (! OpeningPhase::canEditOpeningBalances()) {
            return;
        }

        $rows = $this->form->getRawState()['balances'] ?? [];

        foreach ($rows as $row) {
            if (! is_array($row) || blank($row['currency_id'] ?? null)) {
                continue;
            }

            $balance = AtmExternalAccountBalance::query()
                ->where('atm_external_account_id', $account->id)
                ->where('currency_id', $row['currency_id'])
                ->first();

            if (! $balance instanceof AtmExternalAccountBalance) {
                continue;
            }

            $balance->opening_balance = $row['opening_balance'] ?? 0;
            $balance->save();
        }
    }
}
