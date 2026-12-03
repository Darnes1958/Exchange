<?php

namespace App\Services;

use App\Enums\DailyMovementActor;
use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use App\Models\CashierVault;
use App\Models\DailyMovement;
use App\Models\DailyMovementCounter;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\CashierMovementNotice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

class DailyMovementService
{
    public static function recordCashier(
        WorkDay $workDay,
        User $cashier,
        CashierVault $vault,
        Model $subject,
        DailyMovementKind $kind,
        string $title,
        mixed $amount = null,
    ): DailyMovement {
        return self::record(
            workDay: $workDay,
            actor: $cashier,
            prefix: DailyMovementPrefix::Cashier,
            actorType: DailyMovementActor::Cashier,
            subject: $subject,
            kind: $kind,
            title: $title,
            amount: $amount,
            branchId: $vault->branch_id ? (int) $vault->branch_id : null,
            cashierVaultId: (int) $vault->id,
        );
    }

    public static function recordManager(
        WorkDay $workDay,
        User $manager,
        Model $subject,
        DailyMovementKind $kind,
        string $title,
        mixed $amount = null,
        ?int $branchId = null,
    ): DailyMovement {
        return self::record(
            workDay: $workDay,
            actor: $manager,
            prefix: DailyMovementPrefix::Manager,
            actorType: DailyMovementActor::Manager,
            subject: $subject,
            kind: $kind,
            title: $title,
            amount: $amount,
            branchId: $branchId,
            cashierVaultId: null,
        );
    }

    public static function record(
        WorkDay $workDay,
        User $actor,
        DailyMovementPrefix $prefix,
        DailyMovementActor $actorType,
        Model $subject,
        DailyMovementKind $kind,
        string $title,
        mixed $amount = null,
        ?int $branchId = null,
        ?int $cashierVaultId = null,
    ): DailyMovement {
        $sequence = self::nextSequence($workDay, $actor, $prefix);

        $movement = DailyMovement::query()->create([
            'work_day_id' => $workDay->id,
            'branch_id' => $branchId,
            'actor_type' => $actorType,
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'cashier_vault_id' => $cashierVaultId,
            'prefix' => $prefix,
            'sequence' => $sequence,
            'serial' => $prefix->value.$sequence,
            'kind' => $kind,
            'title' => $title,
            'amount' => self::money($amount),
            'movable_type' => $subject->getMorphClass(),
            'movable_id' => $subject->getKey(),
        ]);

        if ($prefix === DailyMovementPrefix::Cashier) {
            $connection = $movement->getConnectionName();
            CashierMovementNotice::remember(
                is_string($connection) && $connection !== '' ? $connection : (string) config('database.default'),
                (string) $movement->serial,
                $title,
            );
        }

        return $movement;
    }

    private static function nextSequence(WorkDay $workDay, User $actor, DailyMovementPrefix $prefix): int
    {
        try {
            DailyMovementCounter::query()->create([
                'work_day_id' => $workDay->id,
                'user_id' => $actor->id,
                'prefix' => $prefix,
                'last_sequence' => 0,
            ]);
        } catch (QueryException) {
            // العداد موجود لهذا الصراف أو المدير في هذا اليوم.
        }

        $counter = DailyMovementCounter::query()
            ->where('work_day_id', $workDay->id)
            ->where('user_id', $actor->id)
            ->where('prefix', $prefix->value)
            ->lockForUpdate()
            ->first();

        if (! $counter instanceof DailyMovementCounter) {
            $counter = DailyMovementCounter::query()->create([
                'work_day_id' => $workDay->id,
                'user_id' => $actor->id,
                'prefix' => $prefix,
                'last_sequence' => 0,
            ]);
        }

        $counter->last_sequence = (int) $counter->last_sequence + 1;
        $counter->save();

        return (int) $counter->last_sequence;
    }

    private static function money(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 3, '.', '');
    }
}
