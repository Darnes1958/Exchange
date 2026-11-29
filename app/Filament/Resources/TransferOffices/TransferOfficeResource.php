<?php

namespace App\Filament\Resources\TransferOffices;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\TransferOffices\Pages\CreateTransferOffice;
use App\Filament\Resources\TransferOffices\Pages\EditTransferOffice;
use App\Filament\Resources\TransferOffices\Pages\ListTransferOffices;
use App\Filament\Resources\TransferOffices\Pages\ViewTransferOffice;
use App\Models\TransferOffice;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TransferOfficeResource extends Resource
{
    use ShowsInCashierDataLists;

    protected static ?string $model = TransferOffice::class;

    protected static ?string $navigationLabel = 'المكاتب الداخلية';

    protected static ?string $modelLabel = 'مكتب داخلي';

    protected static ?string $pluralModelLabel = 'المكاتب الداخلية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static string|\UnitEnum|null $navigationGroup = 'الحوالات';

    protected static ?int $navigationSort = 4;

    protected static ?int $cashierNavigationSort = 4;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof TransferOffice && $record->transfers()->doesntExist();
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء المكتب')
            ->modalDescription('لا يمكن إلغاء مكتب له حوالات.')
            ->modalSubmitActionLabel('إلغاء');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم المكتب')
                ->required()
                ->maxLength(255),
            TextInput::make('city')
                ->label('المدينة')
                ->required()
                ->maxLength(255),
            TextInput::make('balance')
                ->label('الرصيد')
                ->numeric()
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (string $operation): bool => $operation !== 'create')
                ->extraInputAttributes(['data-number-decimals' => '3']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('المكتب')->searchable(),
                TextColumn::make('city')->label('المدينة')->searchable(),
                TextColumn::make('balance')->label('الرصيد')->numeric(decimalPlaces: 3),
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
            'index' => ListTransferOffices::route('/'),
            'create' => CreateTransferOffice::route('/create'),
            'view' => ViewTransferOffice::route('/{record}'),
            'edit' => EditTransferOffice::route('/{record}/edit'),
        ];
    }
}
