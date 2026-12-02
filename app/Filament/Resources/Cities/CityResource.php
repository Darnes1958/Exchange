<?php

namespace App\Filament\Resources\Cities;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\Cities\Pages\CreateCity;
use App\Filament\Resources\Cities\Pages\EditCity;
use App\Filament\Resources\Cities\Pages\ListCities;
use App\Filament\Resources\Cities\Pages\ViewCity;
use App\Models\City;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CityResource extends Resource
{
    use ShowsInCashierDataLists;

    protected static ?string $model = City::class;

    protected static ?string $navigationLabel = 'المدن';

    protected static ?string $modelLabel = 'مدينة';

    protected static ?string $pluralModelLabel = 'المدن';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static string|\UnitEnum|null $navigationGroup = 'الحوالات';

    protected static ?int $navigationSort = 5;

    protected static ?int $cashierNavigationSort = 26;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof City && $record->offices()->doesntExist();
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء المدينة')
            ->modalDescription('لا يمكن إلغاء مدينة مرتبطة بمكتب.')
            ->modalSubmitActionLabel('إلغاء');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم المدينة')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('المدينة')->searchable(),
                TextColumn::make('offices_count')->counts('offices')->label('عدد المكاتب'),
            ])
            ->defaultSort('name')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCities::route('/'),
            'create' => CreateCity::route('/create'),
            'view' => ViewCity::route('/{record}'),
            'edit' => EditCity::route('/{record}/edit'),
        ];
    }
}
