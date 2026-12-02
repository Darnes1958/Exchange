<?php

namespace App\Filament\Resources\VisaBanks;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\VisaBanks\Pages\CreateVisaBank;
use App\Filament\Resources\VisaBanks\Pages\EditVisaBank;
use App\Filament\Resources\VisaBanks\Pages\ListVisaBanks;
use App\Filament\Resources\VisaBanks\RelationManagers\VisaBankBranchesRelationManager;
use App\Models\VisaBank;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VisaBankResource extends Resource
{
    use ShowsInCashierDataLists;

    protected static ?string $model = VisaBank::class;

    protected static ?string $navigationLabel = 'مصارف الفيزا';

    protected static ?string $modelLabel = 'مصرف فيزا';

    protected static ?string $pluralModelLabel = 'مصارف الفيزا';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static string|\UnitEnum|null $navigationGroup = 'البطاقات';

    protected static ?int $navigationSort = 1;

    protected static ?int $cashierNavigationSort = 23;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof VisaBank && $record->cards()->doesntExist();
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء مصرف الفيزا')
            ->modalDescription('لا يمكن إلغاء مصرف له بطاقات.')
            ->modalSubmitActionLabel('إلغاء');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم المصرف')
                ->required()
                ->maxLength(255)
                ->helperText('بعد حفظ المصرف تُضاف فروعه من جدول الفروع في شاشة التعديل.'),
            Toggle::make('is_active')
                ->label('نشط')
                ->default(true),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('المصرف')->searchable(),
                TextColumn::make('branches_count')->counts('branches')->label('الفروع'),
                TextColumn::make('cards_count')->counts('cards')->label('البطاقات'),
                IconColumn::make('is_active')->label('نشط')->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            VisaBankBranchesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVisaBanks::route('/'),
            'create' => CreateVisaBank::route('/create'),
            'edit' => EditVisaBank::route('/{record}/edit'),
        ];
    }
}
