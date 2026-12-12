<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class AtmExternalAccount extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'is_active',
        'notes',
    ];

    /** @var list<string> */
    public const CURRENCY_CODES = ['USD', 'EUR'];

    protected static function booted(): void
    {
        static::saving(function (AtmExternalAccount $account): void {
            $account->name = trim((string) $account->name);
        });

        static::created(function (AtmExternalAccount $account): void {
            $account->ensureFixedBalances();
        });

        static::deleting(function (AtmExternalAccount $account): void {
            if ($account->machine()->exists() || $account->settlements()->exists() || $account->fundings()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء حساب مرتبط بماكينة أو حركات.');
            }
        });
    }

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

            AtmExternalAccountBalance::query()->firstOrCreate(
                [
                    'atm_external_account_id' => $this->id,
                    'currency_id' => $currency->id,
                ],
                [
                    'opening_balance' => 0,
                    'current_balance' => 0,
                ],
            );
        }
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(AtmExternalAccountBalance::class);
    }

    public function machine(): HasOne
    {
        return $this->hasOne(AtmMachine::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(AtmOfficeSettlement::class);
    }

    public function fundings(): HasMany
    {
        return $this->hasMany(AtmExternalFunding::class);
    }

    public function label(): string
    {
        return (string) $this->name;
    }

    public function balanceFor(string $code): string
    {
        $currencyId = Currency::query()->where('code', strtoupper($code))->value('id');

        return number_format((float) ($this->balances()
            ->where('currency_id', $currencyId)
            ->value('current_balance') ?? 0), 3, '.', '');
    }

    /** @return list<array{currency_id: int, opening_balance: int, current_balance: int}> */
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
            ])
            ->all();
    }

    /**
     * حسابات نشطة غير مربوطة بماكينة، مع الإبقاء على حساب الماكينة الحالية إن وُجد.
     *
     * @return array<int|string, string>
     */
    public static function optionsAvailableFor(?AtmMachine $machine = null): array
    {
        return static::query()
            ->where('is_active', true)
            ->where(function (Builder $query) use ($machine): void {
                $query->whereDoesntHave('machine');

                if (filled($machine?->atm_external_account_id)) {
                    $query->orWhereKey($machine->atm_external_account_id);
                }
            })
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * ماكينات متاحة للربط بهذا الحساب (بلا حساب آخر، أو الماكينة المرتبطة حالياً).
     *
     * @return array<int|string, string>
     */
    public function machineOptionsFor(?User $user = null): array
    {
        return AtmMachine::query()
            ->accessibleTo($user)
            ->where('is_active', true)
            ->where(function (Builder $query): void {
                $query->whereNull('atm_external_account_id');

                if ($this->exists) {
                    $query->orWhere('atm_external_account_id', $this->id);
                }
            })
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * يربط/يفك ربط الماكينة بهذا الحساب (المفتاح على جدول الماكينات).
     */
    public function syncLinkedMachine(mixed $machineId, ?User $user = null): void
    {
        $machineId = filled($machineId) ? (int) $machineId : null;
        $current = $this->machine()->first();

        if ($current instanceof AtmMachine && (int) $current->id === $machineId) {
            return;
        }

        if ($current instanceof AtmMachine) {
            $current->atm_external_account_id = null;
            $current->save();
        }

        if ($machineId === null) {
            return;
        }

        $machine = AtmMachine::query()
            ->accessibleTo($user)
            ->whereKey($machineId)
            ->first();

        if (! $machine instanceof AtmMachine || ! $machine->is_active) {
            throw ValidationException::withMessages([
                'atm_machine_id' => 'اختر ماكينة سحب نشطة متاحة للربط.',
            ]);
        }

        if (filled($machine->atm_external_account_id) && (int) $machine->atm_external_account_id !== (int) $this->id) {
            throw ValidationException::withMessages([
                'atm_machine_id' => 'هذه الماكينة مرتبطة بحساب خارجي آخر.',
            ]);
        }

        $machine->atm_external_account_id = $this->id;
        $machine->save();
    }
}
