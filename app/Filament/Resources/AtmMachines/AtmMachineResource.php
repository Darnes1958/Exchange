<?php

namespace App\Filament\Resources\AtmMachines;

use App\Enums\UserRole;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\AtmMachines\Pages\CreateAtmMachine;
use App\Filament\Resources\AtmMachines\Pages\EditAtmMachine;
use App\Filament\Resources\AtmMachines\Pages\ListAtmMachines;
use App\Filament\Resources\AtmMachines\Pages\ViewAtmMachine;
use App\Models\AtmBankAccount;
use App\Models\AtmExternalAccount;
use App\Models\AtmMachine;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\ExternalOffice;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AtmMachineResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = AtmMachine::class;

    protected static ?string $navigationLabel = 'ماكينات السحب';

    protected static ?string $modelLabel = 'ماكينة سحب';

    protected static ?string $pluralModelLabel = 'ماكينات السحب';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 3;

    public static function canView(Model $record): bool
    {
        return $record instanceof AtmMachine && static::userCanAccessMachine($record);
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof AtmMachine && static::userCanAccessMachine($record);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $user = Auth::user();

        return parent::getEloquentQuery()
            ->accessibleTo($user instanceof User ? $user : null)
            ->with(['bankAccount.bankBranch.bank', 'externalAccount', 'branch', 'externalOffice']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الماكينة')
                ->required()
                ->maxLength(255),
            Select::make('atm_bank_account_id')
                ->label('حساب الماكينات')
                ->options(fn (): array => AtmBankAccount::query()
                    ->with('bankBranch.bank')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->orderBy('account_number')
                    ->get()
                    ->mapWithKeys(fn (AtmBankAccount $account): array => [$account->id => $account->label()])
                    ->all())
                ->searchable()
                ->required()
                ->native(false)
                ->helperText('حسابات الماكينات فقط، وليست الحسابات الجارية.'),
            Select::make('atm_external_account_id')
                ->label('الحساب الخارجي للماكينة')
                ->options(fn (?AtmMachine $record): array => AtmExternalAccount::optionsAvailableFor($record))
                ->searchable()
                ->nullable()
                ->native(false)
                ->helperText('حساب خاص بهذه الماكينة (دولار/يورو) للتحويل للمكاتب الخارجية، ويُغذّى من حساب الماكينات المصرفي.'),
            Select::make('branch_id')
                ->label('الفرع')
                ->options(fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): mixed => static::defaultBranchId())
                ->visible(fn (): bool => ! CompanySetting::hidesBranchChoice())
                ->required(fn (): bool => ! CompanySetting::hidesBranchChoice() && static::canChooseBranch())
                ->disabled(fn (string $operation): bool => ! static::canChooseBranch()
                    || ($operation === 'edit' && ! static::currentUser()?->canTransferAtmMachines()))
                ->dehydrated()
                ->helperText(fn (): ?string => static::currentUser()?->canTransferAtmMachines()
                    ? 'نقل الماكينة بين الفروع متاح للمدير العام.'
                    : null)
                ->searchable()
                ->native(false),
            Select::make('external_office_id')
                ->label('المكتب الخارجي')
                ->options(fn (): array => ExternalOffice::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->nullable()
                ->native(false)
                ->helperText('اختياري. إن رُبطت الماكينة بمكتب، يُجبر الصراف على تسليم السحبة لهذا المكتب.'),
            TextInput::make('bank_fee_rate')
                ->label('عمولة المصرف %')
                ->numeric()
                ->minValue(0)
                ->required()
                ->extraInputAttributes(['data-number-decimals' => '3']),
            TextInput::make('current_balance')
                ->label('رصيد الماكينة $')
                ->disabled()
                ->dehydrated(false)
                ->formatStateUsing(fn (mixed $state): string => number_format((float) ($state ?? 0), 3, '.', ','))
                ->helperText('ناتج صافي السحوبات بعد العمولات ناقص ما صُرف كاشاً، ولا يُعدَّل يدوياً.')
                ->visibleOn(['edit', 'view']),
            Toggle::make('is_active')
                ->label('نشطة')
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
                TextColumn::make('name')->label('الماكينة')->searchable(),
                TextColumn::make('bankAccount.account_number')
                    ->label('حساب الماكينات')
                    ->formatStateUsing(fn (AtmMachine $record): string => $record->bankAccount?->label() ?? '—'),
                TextColumn::make('externalAccount.name')
                    ->label('الحساب الخارجي')
                    ->placeholder('—'),
                TextColumn::make('branch.name')
                    ->label('الفرع')
                    ->visible(fn (): bool => ! CompanySetting::hidesBranchChoice()),
                TextColumn::make('externalOffice.name')
                    ->label('المكتب الخارجي')
                    ->placeholder('—'),
                TextColumn::make('current_balance')
                    ->label('رصيد الماكينة $')
                    ->numeric(decimalPlaces: 3)
                    ->alignEnd(),
                TextColumn::make('bank_fee_rate')->label('عمولة المصرف %'),
                IconColumn::make('is_active')->label('نشطة')->boolean(),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAtmMachines::route('/'),
            'create' => CreateAtmMachine::route('/create'),
            'view' => ViewAtmMachine::route('/{record}'),
            'edit' => EditAtmMachine::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fillHiddenBranch(array $data): array
    {
        $user = static::currentUser();

        if ($user instanceof User && $user->role === UserRole::Admin) {
            $data['branch_id'] = $user->operationalBranchId();

            return $data;
        }

        if (CompanySetting::hidesBranchChoice() || blank($data['branch_id'] ?? null)) {
            $data['branch_id'] = static::defaultBranchId();
        }

        return $data;
    }

    protected static function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    protected static function canChooseBranch(): bool
    {
        $user = static::currentUser();

        if (! $user instanceof User) {
            return false;
        }

        return in_array($user->role, [UserRole::Prog, UserRole::SupperAdmin], true);
    }

    protected static function defaultBranchId(): mixed
    {
        $user = static::currentUser();

        if ($user instanceof User && filled($user->operationalBranchId())) {
            return $user->operationalBranchId();
        }

        if (CompanySetting::hidesBranchChoice()) {
            return Branch::query()->orderBy('id')->value('id');
        }

        return null;
    }

    protected static function userCanAccessMachine(AtmMachine $machine): bool
    {
        $user = static::currentUser();

        return $user instanceof User && $user->canAccessAtmMachineBranch($machine->branch_id);
    }
}
