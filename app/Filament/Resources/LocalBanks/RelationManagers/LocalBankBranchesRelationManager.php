<?php

namespace App\Filament\Resources\LocalBanks\RelationManagers;

use App\Filament\Forms\TextInput;
use App\Models\LocalBankBranch;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LocalBankBranchesRelationManager extends RelationManager
{
    protected static string $relationship = 'branches';

    protected static ?string $title = 'فروع المصرف';

    protected static ?string $modelLabel = 'فرع';

    protected static ?string $pluralModelLabel = 'الفروع';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الفرع')
                ->required()
                ->maxLength(255),
            Toggle::make('is_active')
                ->label('نشط')
                ->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الفرع')->searchable(),
                TextColumn::make('accounts_count')->counts('accounts')->label('الحسابات'),
                IconColumn::make('is_active')->label('نشط')->boolean(),
            ])
            ->defaultSort('name')
            ->headerActions([
                CreateAction::make()->label('فرع جديد'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('إلغاء')
                    ->visible(fn (LocalBankBranch $record): bool => $record->accounts()->doesntExist()),
            ]);
    }
}
