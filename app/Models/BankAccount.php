<?php

namespace App\Models;

use App\Enums\BankAccountType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class BankAccount extends CompanyModel
{
    protected $fillable = [
        'local_bank_branch_id',
        'name',
        'account_number',
        'type',
        'is_active',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (BankAccount $account): void {
            $account->type = BankAccountType::Local;
        });

        static::saving(function (BankAccount $account): void {
            $account->name = trim((string) $account->name);
            $account->account_number = trim((string) $account->account_number);

            $branch = filled($account->local_bank_branch_id)
                ? LocalBankBranch::query()->find($account->local_bank_branch_id)
                : null;

            if (! $branch instanceof LocalBankBranch) {
                throw ValidationException::withMessages([
                    'local_bank_branch_id' => 'حدد فرع المصرف.',
                ]);
            }
        });

        static::updating(function (BankAccount $account): void {
            if (! $account->isDirty('type')) {
                return;
            }

            $type = $account->type instanceof BankAccountType
                ? $account->type
                : BankAccountType::tryFrom((string) $account->type);

            if (! $type instanceof BankAccountType) {
                return;
            }

            $hasInvalidBalance = $account->balances()
                ->whereHas('currency', function ($query) use ($type): void {
                    if ($type === BankAccountType::Local) {
                        $query->whereNotIn('code', ['LYD', 'USD']);

                        return;
                    }

                    $query->where('code', 'LYD');
                })
                ->exists();

            if ($hasInvalidBalance) {
                throw ValidationException::withMessages([
                    'type' => 'لا يمكن تغيير النوع لوجود أرصدة بعملات لا تناسب النوع الجديد.',
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => BankAccountType::class,
            'is_active' => 'boolean',
        ];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(BankAccountBalance::class);
    }

    public function bankBranch(): BelongsTo
    {
        return $this->belongsTo(LocalBankBranch::class, 'local_bank_branch_id');
    }

    public static function assertUsableLocal(mixed $id, string $field, string $message): self
    {
        $account = static::query()->lockForUpdate()->find($id);
        $branch = $account instanceof self ? $account->bankBranch : null;
        $bank = $branch instanceof LocalBankBranch ? $branch->bank : null;

        if (! $account instanceof self
            || ! $account->is_active
            || $account->type !== BankAccountType::Local
            || ! $branch instanceof LocalBankBranch
            || ! $branch->is_active
            || ! $bank instanceof LocalBank
            || ! $bank->is_active) {
            throw ValidationException::withMessages([
                $field => $message,
            ]);
        }

        return $account;
    }

    public function label(): string
    {
        $bank = $this->bankBranch?->bank?->name;
        $branch = $this->bankBranch?->name;

        return trim(implode(' — ', array_filter([
            $this->name,
            $bank,
            $branch,
            $this->account_number,
        ], fn (mixed $part): bool => filled($part))));
    }

    public function allowsCurrency(Currency $currency): bool
    {
        $type = $this->type instanceof BankAccountType
            ? $this->type
            : BankAccountType::tryFrom((string) $this->type);

        return $type instanceof BankAccountType && $type->allowsCurrencyCode($currency->code);
    }
}
