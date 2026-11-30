<?php

namespace App\Filament\Resources\LocalBanks;

use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\LocalBanks\Pages\CreateLocalBank;
use App\Filament\Resources\LocalBanks\Pages\EditLocalBank;
use App\Filament\Resources\LocalBanks\Pages\ListLocalBanks;
use App\Filament\Resources\LocalBanks\RelationManagers\LocalBankBranchesRelationManager;
use App\Models\LocalBank;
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

class LocalBankResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = LocalBank::class;

    protected static ?string $navigationLabel = 'المصارف المحلية';

    protected static ?string $modelLabel = 'مصرف محلي';

    protected static ?string $pluralModelLabel = 'المصارف المحلية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 1;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof LocalBank && $record->accounts()->doesntExist();
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء المصرف')
            ->modalDescription('لا يمكن إلغاء مصرف له حسابات.')
            ->modalSubmitActionLabel('إلغاء');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم المصرف')
                ->required()
                ->maxLength(255)
                ->helperText('بعد حفظ المصرف تُضاف فروعه من جدول الفروع، ثم تُربط الحسابات بالفرع من شاشة الحسابات المصرفية.'),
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
                TextColumn::make('accounts_count')->counts('accounts')->label('الحسابات'),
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
            LocalBankBranchesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocalBanks::route('/'),
            'create' => CreateLocalBank::route('/create'),
            'edit' => EditLocalBank::route('/{record}/edit'),
        ];
    }
}
