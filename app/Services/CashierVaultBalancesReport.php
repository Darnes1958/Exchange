<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\User;
use App\Support\Numbers;
use Illuminate\Support\Carbon;

class CashierVaultBalancesReport
{
    /**
     * أرصدة خزائن صرّافي الفرع لحظة العرض.
     *
     * @param  list<string>|null  $currencyCodes
     * @return array{
     *     branch: array{id: int|null, name: string}|null,
     *     generated_at: string,
     *     currencies: list<array{id: int, code: string, name: string, flag: string}>,
     *     rows: list<array{
     *         vault_id: int,
     *         vault_name: string,
     *         cashier_name: string,
     *         branch_name: string|null,
     *         is_active: bool,
     *         balances: array<int, float>
     *     }>,
     *     totals: array<int, float>
     * }
     */
    public static function present(?User $user = null, ?int $branchId = null, ?array $currencyCodes = null): array
    {
        $resolvedBranchId = self::resolveBranchId($user, $branchId);
        $currencyQuery = Currency::query()->where('is_active', true);

        if ($currencyCodes !== null) {
            $codes = array_values(array_filter(array_map(
                static fn (mixed $code): string => strtoupper(trim((string) $code)),
                $currencyCodes,
            )));

            $currencyQuery->whereIn('code', $codes);
        }

        $currencies = $currencyQuery
            ->orderBy('id')
            ->get()
            ->when(
                $currencyCodes !== null,
                function ($collection) use ($currencyCodes) {
                    $rank = collect($currencyCodes)
                        ->map(static fn (mixed $code): string => strtoupper(trim((string) $code)))
                        ->filter()
                        ->values()
                        ->flip()
                        ->all();

                    return $collection->sortBy(
                        fn (Currency $currency): int => $rank[strtoupper((string) $currency->code)] ?? 99,
                    );
                },
            )
            ->values()
            ->map(fn (Currency $currency): array => [
                'id' => (int) $currency->id,
                'code' => (string) $currency->code,
                'name' => (string) $currency->name,
                'flag' => Currency::flagMarkup((string) $currency->code),
            ])
            ->all();

        $vaults = CashierVault::query()
            ->with(['user', 'branch', 'balances'])
            ->when(
                $resolvedBranchId !== null,
                fn ($query) => $query->where('branch_id', $resolvedBranchId),
            )
            ->orderBy('name')
            ->get();

        $totals = [];
        foreach ($currencies as $currency) {
            $totals[$currency['id']] = 0.0;
        }

        $rows = [];

        foreach ($vaults as $vault) {
            $balances = [];

            foreach ($currencies as $currency) {
                $amount = (float) ($vault->balances
                    ->firstWhere('currency_id', $currency['id'])
                    ?->current_balance ?? 0);
                $balances[$currency['id']] = round($amount, 3);
                $totals[$currency['id']] = round(($totals[$currency['id']] ?? 0) + $amount, 3);
            }

            $rows[] = [
                'vault_id' => (int) $vault->id,
                'vault_name' => (string) $vault->name,
                'cashier_name' => (string) ($vault->user?->name ?? '—'),
                'branch_name' => $vault->branch?->name,
                'is_active' => (bool) $vault->is_active,
                'balances' => $balances,
            ];
        }

        $branch = null;

        if ($resolvedBranchId !== null) {
            $model = Branch::query()->find($resolvedBranchId);
            $branch = [
                'id' => $resolvedBranchId,
                'name' => (string) ($model?->name ?? '—'),
            ];
        }

        return [
            'branch' => $branch,
            'generated_at' => Carbon::now()->format('Y-m-d H:i:s'),
            'currencies' => $currencies,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    public static function formatAmount(float $amount): string
    {
        return Numbers::format($amount, 3);
    }

    private static function resolveBranchId(?User $user, ?int $branchId): ?int
    {
        if ($branchId !== null) {
            return $branchId;
        }

        if ($user instanceof User && $user->role === UserRole::Admin) {
            $own = $user->operationalBranchId();

            if ($own !== null) {
                return $own;
            }
        }

        if (CompanySetting::hidesBranchChoice()) {
            $id = Branch::query()->orderBy('id')->value('id');

            return filled($id) ? (int) $id : null;
        }

        if ($user instanceof User && in_array($user->role, [UserRole::Prog, UserRole::SupperAdmin], true)) {
            return null;
        }

        return $user?->operationalBranchId();
    }
}
