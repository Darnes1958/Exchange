<?php

namespace App\Filament\Forms;

use App\Enums\BankAccountType;
use App\Models\BankAccount;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class LocalBankAccountSelect
{
    /**
     * @param  callable(Get): bool  $active
     * @param  (callable(Select): Select)|null  $configureAccount
     * @return list<Select>
     */
    public static function make(string $accountField, callable $active, ?callable $configureAccount = null): array
    {
        $account = Select::make($accountField)
            ->label('الحساب')
            ->options(function (Get $get, ?Model $record) use ($accountField): array {
                $branchId = $get('local_bank_branch_id');

                if (blank($branchId) && $record instanceof Model) {
                    $branchId = BankAccount::query()->whereKey($record->getAttribute($accountField))->value('local_bank_branch_id');
                }

                if (blank($branchId)) {
                    return [];
                }

                $currentId = $get($accountField) ?: ($record instanceof Model ? $record->getAttribute($accountField) : null);

                return BankAccount::query()
                    ->where('local_bank_branch_id', $branchId)
                    ->where('type', BankAccountType::Local->value)
                    ->where(function ($query) use ($currentId): void {
                        $query->where('is_active', true);

                        if (filled($currentId)) {
                            $query->orWhereKey($currentId);
                        }
                    })
                    ->orderBy('account_number')
                    ->pluck('account_number', 'id')
                    ->all();
            })
            ->visible(fn (Get $get): bool => $active($get) && filled($get('local_bank_branch_id')))
            ->required($active)
            ->dehydrated($active)
            ->searchable()
            ->preload()
            ->native(false)
            ->helperText('حسابات الفرع المختار فقط.');

        if ($configureAccount !== null) {
            $account = $configureAccount($account);
        }

        return [
            Select::make('local_bank_id')
                ->label('المصرف')
                ->options(fn (): array => LocalBank::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->dehydrated(false)
                ->live()
                ->searchable()
                ->preload()
                ->native(false)
                ->visible($active)
                ->required($active)
                ->afterStateHydrated(function (Set $set, Get $get, ?Model $record) use ($accountField): void {
                    $accountId = $get($accountField) ?: ($record instanceof Model ? $record->getAttribute($accountField) : null);
                    $account = filled($accountId)
                        ? BankAccount::query()->with('bankBranch')->find($accountId)
                        : null;

                    if (! $account?->bankBranch instanceof LocalBankBranch) {
                        return;
                    }

                    $set('local_bank_id', $account->bankBranch->local_bank_id);
                    $set('local_bank_branch_id', $account->local_bank_branch_id);
                })
                ->afterStateUpdated(function (Set $set) use ($accountField): void {
                    $set('local_bank_branch_id', null);
                    $set($accountField, null);
                }),
            Select::make('local_bank_branch_id')
                ->label('الفرع')
                ->options(function (Get $get, ?Model $record) use ($accountField): array {
                    $bankId = $get('local_bank_id');

                    if (blank($bankId) && $record instanceof Model && filled($record->getAttribute($accountField))) {
                        $bankId = BankAccount::query()
                            ->with('bankBranch')
                            ->find($record->getAttribute($accountField))
                            ?->bankBranch
                            ?->local_bank_id;
                    }

                    if (blank($bankId)) {
                        return [];
                    }

                    $currentId = $get('local_bank_branch_id');

                    return LocalBankBranch::query()
                        ->where('local_bank_id', $bankId)
                        ->where(function ($query) use ($currentId): void {
                            $query->where('is_active', true);

                            if (filled($currentId)) {
                                $query->orWhereKey($currentId);
                            }
                        })
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->dehydrated(false)
                ->live()
                ->searchable()
                ->native(false)
                ->visible(fn (Get $get): bool => $active($get) && filled($get('local_bank_id')))
                ->required($active)
                ->afterStateUpdated(function (Set $set) use ($accountField): void {
                    $set($accountField, null);
                })
                ->helperText('فروع المصرف المختار فقط. تُضاف الفروع من شاشة المصرف بعد حفظه.'),
            $account,
        ];
    }
}
