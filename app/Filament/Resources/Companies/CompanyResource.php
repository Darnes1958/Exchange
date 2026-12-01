<?php

namespace App\Filament\Resources\Companies;

use App\Enums\UserRole;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $navigationLabel = 'الشركات';

    protected static ?string $modelLabel = 'شركة';

    protected static ?string $pluralModelLabel = 'الشركات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = 'الإدارة';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && in_array($user->role, [UserRole::Prog, UserRole::SupperAdmin], true);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $company = static::currentCompanyConnection();

        if ($company === null) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where('connection_name', $company);
    }

    public static function currentCompanyConnection(): ?string
    {
        $user = Auth::user();

        if (! $user instanceof User || blank($user->company)) {
            return null;
        }

        return (string) $user->company;
    }

    public static function showsConnectionDetails(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->role === UserRole::Prog;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الشركة')
                ->required()
                ->maxLength(255),
            TextInput::make('connection_name')
                ->label('اسم الاتصال')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (): bool => static::showsConnectionDetails()),
            TextInput::make('database_name')
                ->label('قاعدة البيانات')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (): bool => static::showsConnectionDetails()),
            Toggle::make('is_active')
                ->label('نشطة')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('اسم الشركة')->searchable(),
                TextColumn::make('connection_name')
                    ->label('الاتصال')
                    ->visible(fn (): bool => static::showsConnectionDetails()),
                TextColumn::make('database_name')
                    ->label('قاعدة البيانات')
                    ->visible(fn (): bool => static::showsConnectionDetails()),
                IconColumn::make('is_active')->label('نشطة')->boolean(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
