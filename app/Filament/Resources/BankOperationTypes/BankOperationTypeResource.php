<?php

namespace App\Filament\Resources\BankOperationTypes;

use App\Enums\BankOperationEffect;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\BankOperationTypes\Pages\CreateBankOperationType;
use App\Filament\Resources\BankOperationTypes\Pages\EditBankOperationType;
use App\Filament\Resources\BankOperationTypes\Pages\ListBankOperationTypes;
use App\Filament\Resources\BankOperationTypes\Pages\ViewBankOperationType;
use App\Models\BankOperationType;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BankOperationTypeResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = BankOperationType::class;

    protected static ?string $navigationLabel = 'أنواع العمليات المصرفية';

    protected static ?string $modelLabel = 'نوع عملية مصرفية';

    protected static ?string $pluralModelLabel = 'أنواع العمليات المصرفية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 6;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof BankOperationType && $record->operations()->doesntExist();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('النوع')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            Select::make('effect')
                ->label('الأثر على الرصيد')
                ->options(BankOperationEffect::options())
                ->required()
                ->native(false)
                ->disabled(fn (?BankOperationType $record): bool => $record instanceof BankOperationType && $record->operations()->exists())
                ->dehydrated(),
            Toggle::make('is_active')
                ->label('يظهر في القائمة')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('النوع')->searchable(),
                TextColumn::make('effect')
                    ->label('الأثر على الرصيد')
                    ->formatStateUsing(fn (BankOperationEffect|string|null $state): string => $state instanceof BankOperationEffect ? $state->label() : (string) $state),
                IconColumn::make('is_active')->label('في القائمة')->boolean(),
                TextColumn::make('operations_count')->counts('operations')->label('عدد العمليات'),
            ])
            ->defaultSort('id')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->label('إلغاء')
                    ->visible(fn (BankOperationType $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankOperationTypes::route('/'),
            'create' => CreateBankOperationType::route('/create'),
            'view' => ViewBankOperationType::route('/{record}'),
            'edit' => EditBankOperationType::route('/{record}/edit'),
        ];
    }
}
