<?php

namespace App\Filament\Resources\AtmBankAccounts\Pages;

use App\Filament\Resources\AtmBankAccounts\AtmBankAccountResource;
use App\Models\AtmBankAccount;
use App\Models\AtmBankAccountBalance;
use App\Models\Currency;
use App\Support\OpeningPhase;
use Filament\Resources\Pages\CreateRecord;

class CreateAtmBankAccount extends CreateRecord
{
    protected static string $resource = AtmBankAccountResource::class;

    protected static bool $canCreateAnother = false;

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

        $rows = AtmBankAccount::defaultBalanceFormRows();

        if ($rows === []) {
            return;
        }

        $this->form->fill([
            ...$state,
            'balances' => $rows,
        ]);
    }

    protected function afterCreate(): void
    {
        $account = $this->record;

        if (! $account instanceof AtmBankAccount) {
            return;
        }

        $account->ensureFixedBalances();
        $this->applyOpeningBalancesFromForm($account);
    }

    private function applyOpeningBalancesFromForm(AtmBankAccount $account): void
    {
        if (! OpeningPhase::canEditOpeningBalances()) {
            return;
        }

        $rows = $this->form->getRawState()['balances'] ?? [];

        foreach ($rows as $row) {
            if (! is_array($row) || blank($row['currency_id'] ?? null)) {
                continue;
            }

            $balance = AtmBankAccountBalance::query()
                ->where('atm_bank_account_id', $account->id)
                ->where('currency_id', $row['currency_id'])
                ->first();

            if (! $balance instanceof AtmBankAccountBalance) {
                continue;
            }

            $balance->opening_balance = $row['opening_balance'] ?? 0;

            $currency = Currency::query()->find($row['currency_id']);
            if ($currency instanceof Currency && $currency->isLibyanDinar()) {
                $balance->cost_price = 1;
            } elseif (array_key_exists('cost_price', $row)) {
                $balance->cost_price = $row['cost_price'];
            }

            $balance->save();
        }
    }
}
