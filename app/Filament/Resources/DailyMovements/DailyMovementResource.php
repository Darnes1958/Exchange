<?php

namespace App\Filament\Resources\DailyMovements;

use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use App\Enums\UserRole;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Resources\DailyMovements\Pages\ListDailyMovements;
use App\Models\DailyMovement;
use App\Models\User;
use App\Models\WorkDay;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class DailyMovementResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = DailyMovement::class;

    protected static ?string $navigationLabel = 'الحركة اليومية';

    protected static ?string $modelLabel = 'حركة يومية';

    protected static ?string $pluralModelLabel = 'الحركة اليومية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = 'الخزائن';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['workDay', 'branch', 'cashierVault']);
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Admin && filled($user->branch_id)) {
            $query->where('branch_id', $user->branch_id);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(static::journalColumns())
            ->filters([
                SelectFilter::make('work_day_id')
                    ->label('اليوم')
                    ->options(fn (): array => WorkDay::query()
                        ->orderByDesc('id')
                        ->get()
                        ->mapWithKeys(fn (WorkDay $day): array => [
                            $day->id => ($day->work_date?->format('Y-m-d') ?? '').' — '.$day->status->label(),
                        ])
                        ->all())
                    ->default(fn (): mixed => WorkDay::current()?->id ?? WorkDay::query()->latest('id')->value('id')),
                SelectFilter::make('prefix')
                    ->label('التصنيف')
                    ->options(DailyMovementPrefix::options()),
                SelectFilter::make('kind')
                    ->label('النوع')
                    ->options(DailyMovementKind::options()),
            ])
            ->defaultSort('id')
            ->recordActions([]);
    }

    /**
     * @return array<int, TextColumn>
     */
    public static function journalColumns(): array
    {
        return [
            TextColumn::make('serial')
                ->label('الحركة')
                ->searchable()
                ->sortable(),
            TextColumn::make('user_name')
                ->label('المستخدم')
                ->searchable(),
            TextColumn::make('branch.name')
                ->label('الفرع')
                ->placeholder('—'),
            TextColumn::make('kind')
                ->label('النوع')
                ->formatStateUsing(fn (DailyMovementKind|string|null $state): string => $state instanceof DailyMovementKind
                    ? $state->label()
                    : (DailyMovementKind::tryFrom((string) $state)?->label() ?? (string) $state)),
            TextColumn::make('title')
                ->label('البيان')
                ->searchable()
                ->wrap(),
            TextColumn::make('amount')
                ->label('المبلغ')
                ->numeric(decimalPlaces: 3)
                ->placeholder('—'),
            TextColumn::make('created_at')
                ->label('الوقت')
                ->dateTime('Y-m-d H:i:s'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDailyMovements::route('/'),
        ];
    }
}
