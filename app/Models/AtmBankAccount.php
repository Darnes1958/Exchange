<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class AtmBankAccount extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'local_bank_branch_id',
        'name',
        'account_number',
        'is_active',
        'notes',
    ];

    /** @var list<string> */
    public const CURRENCY_CODES = ['LYD', 'USD', 'EUR'];

    protected static function booted(): void
    {
        static::saving(function (AtmBankAccount $account): void {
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

        static::created(function (AtmBankAccount $account): void {
            $account->ensureFixedBalances();
        });

        static::deleting(function (AtmBankAccount $account): void {
            if ($account->machines()->exists() || $account->withdrawals()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء حساب ماكينات مرتبط بماكينة أو سحوبات.');
            }
        });
    }

    /**
     * يضمن وجود أرصدة الدينار والدولار واليورو فقط — وهي عملات الحساب الثابتة.
     */
    public function ensureFixedBalances(): void
    {
        $currencies = Currency::query()
            ->whereIn('code', self::CURRENCY_CODES)
            ->get()
            ->keyBy(fn (Currency $currency): string => strtoupper($currency->code));

        foreach (self::CURRENCY_CODES as $code) {
            $currency = $currencies->get($code);

            if (! $currency instanceof Currency) {
                throw ValidationException::withMessages([
                    'balances' => "العملة {$code} غير معرّفة في النظام.",
                ]);
            }

            AtmBankAccountBalance::query()->firstOrCreate(
                [
                    'atm_bank_account_id' => $this->id,
                    'currency_id' => $currency->id,
                ],
                [
                    'opening_balance' => 0,
                    'cost_price' => $currency->isLibyanDinar() ? 1 : null,
                ],
            );
        }
    }

    /** @return list<array{currency_id: int, opening_balance: int, current_balance: int, cost_price: int|null}> */
    public static function defaultBalanceFormRows(): array
    {
        return Currency::query()
            ->whereIn('code', self::CURRENCY_CODES)
            ->get()
            ->sortBy(fn (Currency $currency): int|false => array_search(strtoupper($currency->code), self::CURRENCY_CODES, true))
            ->values()
            ->map(fn (Currency $currency): array => [
                'currency_id' => $currency->id,
                'opening_balance' => 0,
                'current_balance' => 0,
                'cost_price' => $currency->isLibyanDinar() ? 1 : null,
            ])
            ->all();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function bankBranch(): BelongsTo
    {
        return $this->belongsTo(LocalBankBranch::class, 'local_bank_branch_id');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(AtmBankAccountBalance::class);
    }

    public function machines(): HasMany
    {
        return $this->hasMany(AtmMachine::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(AtmWithdrawal::class);
    }

    public function label(): string
    {
        $branch = $this->bankBranch;
        $bank = $branch?->bank?->name;
        $branchName = $branch?->name;

        return trim(implode(' — ', array_filter([
            $this->name,
            $bank,
            $branchName,
            $this->account_number,
        ], fn (mixed $part): bool => filled($part))));
    }

    public function allowsCurrency(Currency $currency): bool
    {
        return in_array(strtoupper($currency->code), self::CURRENCY_CODES, true);
    }

    public static function assertUsable(mixed $id, string $field = 'atm_bank_account_id'): self
    {
        $account = static::query()->with('bankBranch.bank')->lockForUpdate()->find($id);
        $branch = $account instanceof self ? $account->bankBranch : null;
        $bank = $branch instanceof LocalBankBranch ? $branch->bank : null;

        if (! $account instanceof self
            || ! $account->is_active
            || ! $branch instanceof LocalBankBranch
            || ! $branch->is_active
            || ! $bank instanceof LocalBank
            || ! $bank->is_active) {
            throw ValidationException::withMessages([
                $field => 'اختر حساب ماكينات مصرفي نشط.',
            ]);
        }

        return $account;
    }
}
