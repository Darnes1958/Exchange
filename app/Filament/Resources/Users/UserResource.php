<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class UserResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = User::class;

    protected static ?string $navigationLabel = 'المستخدمون';

    protected static ?string $modelLabel = 'مستخدم';

    protected static ?string $pluralModelLabel = 'المستخدمون';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'الإدارة';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $actor = Auth::user();

        if (! $actor instanceof User || blank($actor->company)) {
            return $query->whereRaw('0 = 1');
        }

        $query->where('company', $actor->company);

        $hiddenRoles = match ($actor->role) {
            UserRole::Admin => [UserRole::Prog->value, UserRole::SupperAdmin->value],
            UserRole::SupperAdmin => [UserRole::Prog->value],
            UserRole::Prog => [UserRole::SupperAdmin->value],
            default => [],
        };

        if ($hiddenRoles !== []) {
            $query->whereNotIn('role', $hiddenRoles);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function lockToCurrentCompany(array $data): array
    {
        $company = static::currentCompanyConnection();

        if ($company !== null) {
            $data['company'] = $company;
        }

        return $data;
    }

    public static function currentCompanyConnection(): ?string
    {
        $user = Auth::user();

        if (! $user instanceof User || blank($user->company)) {
            return null;
        }

        return (string) $user->company;
    }

    /**
     * @return array<string, string>
     */
    public static function currentCompanyOptions(): array
    {
        $connection = static::currentCompanyConnection();

        if ($connection === null) {
            return [];
        }

        $name = Company::query()->where('connection_name', $connection)->value('name');

        return [$connection => filled($name) ? (string) $name : $connection];
    }

    public static function canResetUserPasswords(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && in_array($user->role, [UserRole::Prog, UserRole::SupperAdmin], true);
    }

    public static function avatarUpload(): FileUpload
    {
        return FileUpload::make('avatar')
            ->label('الصورة الشخصية')
            ->avatar()
            ->disk('public')
            ->directory('avatars')
            ->visibility('public')
            ->maxSize(12288);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            static::avatarUpload(),
            TextInput::make('name')
                ->label('الاسم')
                ->required()
                ->maxLength(255),
            TextInput::make('email')
                ->label('البريد')
                ->email()
                ->required()
                ->unique(ignoreRecord: true)
                ->maxLength(255),
            Toggle::make('reset_password')
                ->label('تعيين كلمة سر جديدة')
                ->helperText('فعّله فقط عند الحاجة لتغيير كلمة السر، حتى لا يستبدلها المتصفح تلقائياً عند الحفظ.')
                ->dehydrated(false)
                ->live()
                ->visible(fn (string $operation): bool => $operation === 'edit' && static::canResetUserPasswords()),
            TextInput::make('password')
                ->label('كلمة السر')
                ->password()
                ->revealable()
                ->minLength(8)
                ->autocomplete('new-password')
                ->visible(fn (Get $get, string $operation): bool => $operation === 'create'
                    || ($operation === 'edit' && static::canResetUserPasswords() && (bool) $get('reset_password')))
                ->dehydrated(fn (?string $state, Get $get, string $operation): bool => filled($state)
                    && ($operation === 'create' || (bool) $get('reset_password')))
                ->required(fn (Get $get, string $operation): bool => $operation === 'create'
                    || ($operation === 'edit' && (bool) $get('reset_password'))),
            Select::make('role')
                ->label('التصنيف')
                ->options(function (?User $record): array {
                    $options = UserRole::assignableOptions(static::actorRole());

                    if ($record instanceof User && ! array_key_exists($record->role->value, $options)) {
                        $options = [$record->role->value => $record->role->label()] + $options;
                    }

                    return $options;
                })
                ->default(UserRole::Cashier->value)
                ->disabled(function (string $operation, ?User $record): bool {
                    if ($operation === 'view') {
                        return true;
                    }

                    if ($operation !== 'edit' || ! $record instanceof User) {
                        return false;
                    }

                    return ! $record->role->canBeAssignedBy(static::actorRole());
                })
                ->dehydrated(function (string $operation, ?User $record): bool {
                    if ($operation === 'view') {
                        return false;
                    }

                    if ($operation !== 'edit' || ! $record instanceof User) {
                        return true;
                    }

                    return $record->role->canBeAssignedBy(static::actorRole());
                })
                ->required(fn (string $operation): bool => $operation !== 'view')
                ->native(false)
                ->live(),
            Select::make('company')
                ->label('الشركة')
                ->options(fn (): array => static::currentCompanyOptions())
                ->default(fn (): ?string => static::currentCompanyConnection())
                ->disabled()
                ->dehydrated()
                ->native(false)
                ->required(),
            Select::make('branch_id')
                ->label('الفرع')
                ->options(fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->visible(fn (Get $get): bool => static::roleWorksInBranch($get('role')) && ! CompanySetting::hidesBranchChoice())
                ->required(fn (Get $get): bool => static::roleWorksInBranch($get('role')) && ! CompanySetting::hidesBranchChoice())
                ->dehydrated(fn (Get $get): bool => static::roleWorksInBranch($get('role')) && ! CompanySetting::hidesBranchChoice())
                ->native(false)
                ->helperText('لكل فرع مدير واحد على الأقل، والصراف يتبع فرعه.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar')
                    ->label('الصورة')
                    ->disk('public')
                    ->circular()
                    ->imageHeight(40),
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('email')->label('البريد')->searchable(),
                TextColumn::make('role')
                    ->label('التصنيف')
                    ->formatStateUsing(fn (UserRole|string|null $state): string => $state instanceof UserRole ? $state->label() : (string) $state),
                TextColumn::make('companyRecord.name')->label('الشركة'),
                TextColumn::make('branch_id')
                    ->label('الفرع')
                    ->formatStateUsing(fn (mixed $state): string => filled($state) ? (string) Branch::query()->whereKey($state)->value('name') : '')
                    ->visible(fn (): bool => ! CompanySetting::hidesBranchChoice()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    protected static function roleWorksInBranch(mixed $role): bool
    {
        $value = $role instanceof UserRole ? $role->value : $role;

        return in_array($value, [UserRole::Admin->value, UserRole::Cashier->value], true);
    }

    protected static function actorRole(): ?UserRole
    {
        $user = auth()->user();

        return $user instanceof User ? $user->role : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
