<?php

namespace App\Filament\Resources\WorkDays\RelationManagers;

use App\Enums\UserRole;
use App\Filament\Resources\DailyMovements\DailyMovementResource;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class WorkDayDailyMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'dailyMovements';

    protected static ?string $title = 'الحركة اليومية';

    public function table(Table $table): Table
    {
        return $table
            ->columns(DailyMovementResource::journalColumns())
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query = DailyMovementResource::prepareJournalQuery($query);
                $user = Auth::user();

                if ($user instanceof User && $user->role === UserRole::Admin && filled($user->branch_id)) {
                    $query->where('branch_id', $user->branch_id);
                }

                return $query;
            })
            ->defaultSort('id')
            ->headerActions([])
            ->recordActions([]);
    }
}
