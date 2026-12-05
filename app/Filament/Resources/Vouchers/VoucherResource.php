<?php

namespace App\Filament\Resources\Vouchers;

use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Filament\Concerns\CashierTopLevelNavigation;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\EditVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\Vouchers\Pages\ViewVoucher;
use App\Models\User;
use App\Models\Voucher;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class VoucherResource extends Resource
{
    use CashierTopLevelNavigation;

    protected static ?string $model = Voucher::class;

    protected static ?string $navigationLabel = 'إيصالات القبض والدفع';

    protected static ?string $modelLabel = 'إيصال';

    protected static ?string $pluralModelLabel = 'إيصالات القبض والدفع';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'الزبائن';

    protected static ?int $navigationSort = 2;

    protected static ?int $cashierNavigationSort = 5;

    public static function canCreate(): bool
    {
        return ! OpeningPhase::active() && ! WorkDayGate::blocksOperations() && parent::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->role !== UserRole::Cashier
            && $record instanceof Voucher
            && blank($record->exchange_deal_id)
            && ! $record->isCancelled();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('dailyMovements');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('type')
                ->label('النوع')
                ->options(VoucherType::options())
                ->default(VoucherType::Receipt->value)
                ->inline()
                ->required()
                ->columnSpanFull(),
            Select::make('customer_id')
                ->label('الزبون')
                ->relationship('customer', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                ->default(1)
                ->searchable()
                ->preload()
                ->required()
                ->manageOptionForm(fn (): array => CustomerResource::formFields())
                ->createOptionAction(fn (Action $action): Action => $action
                    ->label('زبون جديد')
                    ->modalHeading('زبون جديد')
                    ->modalSubmitActionLabel('حفظ'))
                ->editOptionAction(fn (Action $action): Action => $action
                    ->label('تعديل الزبون')
                    ->modalHeading('تعديل الزبون')
                    ->modalSubmitActionLabel('حفظ')),
            TextInput::make('amount')
                ->label('المبلغ بالدينار')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->autofocus()
                ->helperText('القبض والدفع اليدوي بالدينار الليبي فقط. القبض ينقص ما على الزبون، والدفع يزيده.')
                ->extraInputAttributes(['data-initial-focus' => '1', 'data-number-decimals' => '3']),
            DatePicker::make('voucher_date')
                ->label('التاريخ')
                ->default(now())
                ->required()
                ->native(false),
            TextInput::make('exchange_deal_id')
                ->label('رقم عملية البيع')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (?Voucher $record): bool => filled($record?->exchange_deal_id)),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('الرقم'),
                TextColumn::make('voucher_date')->label('التاريخ')->date('Y-m-d'),
                TextColumn::make('type')
                    ->label('النوع')
                    ->formatStateUsing(fn (VoucherType|string|null $state): string => $state instanceof VoucherType ? $state->label() : (string) $state),
                TextColumn::make('customer.name')->label('الزبون')->searchable(),
                TextColumn::make('amount')->label('المبلغ بالدينار')->numeric(decimalPlaces: 3),
                TextColumn::make('exchange_deal_id')->label('رقم عملية البيع')->placeholder('—'),
                TextColumn::make('state')
                    ->label('الحالة')
                    ->state(fn (Voucher $record): string => $record->isCancelled() ? 'ملغى' : 'قائم')
                    ->color(fn (Voucher $record): string => $record->isCancelled() ? 'danger' : 'success'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('إلغاء')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('إلغاء الإيصال')
            ->modalDescription('يُعكس أثر الإيصال على الخزينة ورصيد الزبون، ويُحفظ رقم حركة الإلغاء.')
            ->visible(fn (Voucher $record): bool => Auth::user() instanceof User
                && Auth::user()->role === UserRole::Cashier
                && blank($record->exchange_deal_id)
                && ! $record->isCancelled())
            ->action(function (Voucher $record): void {
                $user = Auth::user();

                if (! $user instanceof User) {
                    return;
                }

                try {
                    $record->cancel($user);
                    Notification::make()->title('أُلغي الإيصال')->success()->send();
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title((string) collect($exception->errors())->flatten()->first())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVouchers::route('/'),
            'create' => CreateVoucher::route('/create'),
            'view' => ViewVoucher::route('/{record}'),
            'edit' => EditVoucher::route('/{record}/edit'),
        ];
    }
}
