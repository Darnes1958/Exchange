<?php

namespace App\Filament\Resources\VisaSupplierVouchers;

use App\Enums\UserRole;
use App\Enums\VisaCardSettlement;
use App\Enums\VoucherType;
use App\Filament\Concerns\ShowsInCashierVisaGroup;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\VisaSupplierVouchers\Pages\CreateVisaSupplierVoucher;
use App\Filament\Resources\VisaSupplierVouchers\Pages\ListVisaSupplierVouchers;
use App\Filament\Resources\VisaSupplierVouchers\Pages\ViewVisaSupplierVoucher;
use App\Models\User;
use App\Models\VisaSupplier;
use App\Models\VisaSupplierVoucher;
use App\Services\VisaSupplierBalanceLedger;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class VisaSupplierVoucherResource extends Resource
{
    use ShowsInCashierVisaGroup;

    protected static ?string $model = VisaSupplierVoucher::class;

    protected static ?string $navigationLabel = 'دفع وقبض زبائن الفيزا';

    protected static ?string $modelLabel = 'إيصال زبون فيزا';

    protected static ?string $pluralModelLabel = 'دفع وقبض زبائن الفيزا';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'الفيزا';

    protected static ?int $navigationSort = 2;

    protected static ?int $cashierNavigationSort = 5;

    public static function canCreate(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->role === UserRole::Cashier
            && ! OpeningPhase::active()
            && ! WorkDayGate::blocksOperations();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['supplier', 'card', 'dailyMovements']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('type')
                ->label('النوع')
                ->options(VoucherType::options())
                ->default(VoucherType::Payment->value)
                ->inline()
                ->required()
                ->columnSpanFull()
                ->helperText('الافتراضي دفع. الدفع يسدّد مستحق زبون الفيزا، والقبض يزيده.'),
            Select::make('visa_supplier_id')
                ->label('زبون الفيزا')
                ->options(fn (): array => VisaSupplier::query()
                    ->where('is_general', false)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->live()
                ->required()
                ->helperText('التعامل اليدوي لزبائن الفيزا المعروفين فقط.'),
            Placeholder::make('supplier_balance')
                ->label('الرصيد الحالي')
                ->content(function (Get $get): string {
                    $id = $get('visa_supplier_id');

                    if (blank($id)) {
                        return '—';
                    }

                    return number_format((float) VisaSupplierBalanceLedger::currentLyd((int) $id), 3, '.', ',').' د.ل';
                }),
            TextInput::make('amount')
                ->label('المبلغ بالدينار')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->autofocus()
                ->extraInputAttributes(['data-initial-focus' => '1', 'data-number-decimals' => '3']),
            Radio::make('settlement')
                ->label('طريقة التسوية')
                ->options([
                    VisaCardSettlement::Cash->value => 'نقدي',
                    VisaCardSettlement::Bank->value => 'صك',
                ])
                ->default(VisaCardSettlement::Cash->value)
                ->inline()
                ->live()
                ->required(),
            ...LocalBankAccountSelect::make(
                'bank_account_id',
                fn (Get $get): bool => $get('settlement') === VisaCardSettlement::Bank->value,
            ),
            DatePicker::make('voucher_date')
                ->label('التاريخ')
                ->default(now())
                ->required()
                ->native(false),
            TextInput::make('visa_card_id')
                ->label('بطاقة مرتبطة')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (?VisaSupplierVoucher $record): bool => filled($record?->visa_card_id)),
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
                TextColumn::make('supplier.name')->label('الزبون')->searchable(),
                TextColumn::make('amount')->label('المبلغ')->numeric(decimalPlaces: 3),
                TextColumn::make('settlement')
                    ->label('التسوية')
                    ->formatStateUsing(function (VisaCardSettlement|string|null $state): string {
                        $settlement = $state instanceof VisaCardSettlement
                            ? $state
                            : VisaCardSettlement::tryFrom((string) $state);

                        return $settlement === VisaCardSettlement::Bank ? 'صك' : 'نقدي';
                    }),
                TextColumn::make('card.code')->label('البطاقة')->placeholder('—'),
                TextColumn::make('state')
                    ->label('الحالة')
                    ->state(fn (VisaSupplierVoucher $record): string => $record->isCancelled() ? 'ملغى' : 'قائم')
                    ->color(fn (VisaSupplierVoucher $record): string => $record->isCancelled() ? 'danger' : 'success'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('إلغاء')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('إلغاء إيصال زبون الفيزا')
            ->modalDescription('يُعكس أثر الإيصال على الخزينة ورصيد زبون الفيزا.')
            ->visible(fn (VisaSupplierVoucher $record): bool => Auth::user() instanceof User
                && Auth::user()->role === UserRole::Cashier
                && ! $record->isLinkedToCard()
                && ! $record->isCancelled())
            ->action(function (VisaSupplierVoucher $record): void {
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
            'index' => ListVisaSupplierVouchers::route('/'),
            'create' => CreateVisaSupplierVoucher::route('/create'),
            'view' => ViewVisaSupplierVoucher::route('/{record}'),
        ];
    }
}
