<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AtmMachine extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
        'bank_fee_rate' => 0,
        'current_balance' => 0,
    ];

    protected $fillable = [
        'name',
        'atm_bank_account_id',
        'atm_external_account_id',
        'branch_id',
        'external_office_id',
        'bank_fee_rate',
        'is_active',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (AtmMachine $machine): void {
            $machine->name = trim((string) $machine->name);

            if (blank($machine->atm_bank_account_id)) {
                throw ValidationException::withMessages([
                    'atm_bank_account_id' => 'اختر حساب الماكينات المصرفي.',
                ]);
            }

            if (filled($machine->atm_external_account_id)) {
                $external = AtmExternalAccount::query()->find($machine->atm_external_account_id);

                if (! $external instanceof AtmExternalAccount || ! $external->is_active) {
                    throw ValidationException::withMessages([
                        'atm_external_account_id' => 'اختر حساباً خارجياً نشطاً خاصاً بالماكينات.',
                    ]);
                }

                $taken = static::query()
                    ->where('atm_external_account_id', $machine->atm_external_account_id)
                    ->when($machine->exists, fn (Builder $query) => $query->whereKeyNot($machine->getKey()))
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages([
                        'atm_external_account_id' => 'هذا الحساب الخارجي مرتبط بماكينة أخرى.',
                    ]);
                }
            } else {
                $machine->atm_external_account_id = null;
            }

            $actor = Auth::user();

            if ($actor instanceof User && $actor->role === UserRole::Admin) {
                $branchId = $actor->operationalBranchId();

                if ($branchId === null) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'حساب المدير غير مرتبط بفرع.',
                    ]);
                }

                if ($machine->exists && (int) $machine->getOriginal('branch_id') !== $branchId) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'لا يمكن إدارة ماكينات خارج فرعك.',
                    ]);
                }

                if ($machine->isDirty('branch_id') && (int) $machine->branch_id !== $branchId) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'نقل الماكينة بين الفروع من صلاحيات المدير العام فقط.',
                    ]);
                }

                $machine->branch_id = $branchId;
            }

            if ($machine->exists && $machine->isDirty('branch_id')
                && (! $actor instanceof User || ! $actor->canTransferAtmMachines())) {
                $machine->branch_id = $machine->getOriginal('branch_id');

                throw ValidationException::withMessages([
                    'branch_id' => 'نقل الماكينة بين الفروع من صلاحيات المدير العام فقط.',
                ]);
            }

            if (blank($machine->branch_id)) {
                throw ValidationException::withMessages([
                    'branch_id' => 'حدد الفرع الذي تتبعه الماكينة.',
                ]);
            }

            if ($actor instanceof User && ! $actor->canAccessAtmMachineBranch($machine->branch_id)) {
                throw ValidationException::withMessages([
                    'branch_id' => 'لا يمكن إدارة ماكينات خارج فرعك.',
                ]);
            }

            if (filled($machine->external_office_id)) {
                $office = ExternalOffice::query()->find($machine->external_office_id);

                if (! $office instanceof ExternalOffice || ! $office->is_active) {
                    throw ValidationException::withMessages([
                        'external_office_id' => 'اختر مكتباً خارجياً نشطاً.',
                    ]);
                }
            } else {
                $machine->external_office_id = null;
            }

            if ((float) $machine->bank_fee_rate < 0) {
                throw ValidationException::withMessages([
                    'bank_fee_rate' => 'عمولة المصرف لا يمكن أن تكون سالبة.',
                ]);
            }
        });
    }

    /**
     * الماكينة تتبع فرعاً: الصراف والمدير يريان ماكينات فرعهما فقط.
     */
    public function scopeAccessibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if (in_array($user->role, [UserRole::Prog, UserRole::SupperAdmin], true)) {
            return $query;
        }

        $branchId = $user->operationalBranchId();

        if ($branchId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('branch_id', $branchId);
    }

    /**
     * خيارات اختيار الماكينة حسب فرع المستخدم.
     *
     * @return array<int|string, string>
     */
    public static function optionsFor(?User $user, bool $activeOnly = true, bool $branchCashOnly = false): array
    {
        return static::query()
            ->accessibleTo($user)
            ->when($activeOnly, fn (Builder $query): Builder => $query->where('is_active', true))
            ->when($branchCashOnly, fn (Builder $query): Builder => $query->whereNull('external_office_id'))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function findAccessible(?User $user, mixed $id): ?self
    {
        if (blank($id)) {
            return null;
        }

        $machine = static::query()
            ->accessibleTo($user)
            ->whereKey($id)
            ->first();

        return $machine instanceof self ? $machine : null;
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'bank_fee_rate' => 'decimal:3',
            'current_balance' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function forcesExternalOffice(): bool
    {
        return filled($this->external_office_id);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(AtmBankAccount::class, 'atm_bank_account_id');
    }

    public function externalAccount(): BelongsTo
    {
        return $this->belongsTo(AtmExternalAccount::class, 'atm_external_account_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function externalOffice(): BelongsTo
    {
        return $this->belongsTo(ExternalOffice::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(AtmWithdrawal::class);
    }
}
