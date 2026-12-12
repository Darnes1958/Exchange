<?php

namespace App\Filament\Resources\VisaSuppliers;

use App\Filament\Concerns\ShowsInCashierVisaGroup;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\VisaSuppliers\Pages\CreateVisaSupplier;
use App\Filament\Resources\VisaSuppliers\Pages\EditVisaSupplier;
use App\Filament\Resources\VisaSuppliers\Pages\ListVisaSuppliers;
use App\Models\VisaSupplier;
use App\Services\VisaSupplierBalanceLedger;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VisaSupplierResource extends Resource
{
    use ShowsInCashierVisaGroup;

    protected static ?string $model = VisaSupplier::class;

    protected static ?string $navigationLabel = 'زبائن الفيزا';

    protected static ?string $modelLabel = 'زبون فيزا';

    protected static ?string $pluralModelLabel = 'زبائن الفيزا';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'الفيزا';

    protected static ?int $navigationSort = 3;

    protected static ?int $cashierNavigationSort = 6;

    public static function canEdit(Model $record): bool
    {
        return $record instanceof VisaSupplier && ! $record->is_general;
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof VisaSupplier
            && ! $record->is_general
            && $record->cards()->doesntExist();
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء زبون الفيزا')
            ->modalDescription('لا يمكن إلغاء الزبون العام أو من له بطاقات.')
            ->modalSubmitActionLabel('إلغاء');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('الاسم')
                ->required()
                ->maxLength(255)
                ->disabled(fn (?VisaSupplier $record): bool => $record?->is_general ?? false),
            TextInput::make('phone')
                ->label('الهاتف')
                ->tel()
                ->maxLength(30)
                ->disabled(fn (?VisaSupplier $record): bool => $record?->is_general ?? false),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('phone')->label('الهاتف')->searchable(),
                IconColumn::make('is_general')->label('عام')->boolean(),
                TextColumn::make('balance')
                    ->label('الرصيد')
                    ->state(fn (VisaSupplier $record): string => $record->is_general
                        ? '—'
                        : number_format((float) VisaSupplierBalanceLedger::currentLyd((int) $record->id), 3, '.', ','))
                    ->alignEnd(),
                TextColumn::make('cards_count')->counts('cards')->label('البطاقات'),
            ])
            ->defaultSort('id')
            ->recordActions([
                EditAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVisaSuppliers::route('/'),
            'create' => CreateVisaSupplier::route('/create'),
            'edit' => EditVisaSupplier::route('/{record}/edit'),
        ];
    }
}
