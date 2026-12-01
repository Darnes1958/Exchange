<?php

namespace App\Filament\Resources\Vouchers;

use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\EditVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\Vouchers\Pages\ViewVoucher;
use App\Models\Currency;
use App\Models\User;
use App\Models\Voucher;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class VoucherResource extends Resource
{
    protected static ?string $model = Voucher::class;

    protected static ?string $navigationLabel = 'إيصالات القبض والدفع';

    protected static ?string $modelLabel = 'إيصال';

    protected static ?string $pluralModelLabel = 'إيصالات القبض والدفع';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'الزبائن';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Cashier) {
            return 'الصرافة';
        }

        return static::$navigationGroup;
    }

    public static function getNavigationSort(): ?int
    {
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Cashier) {
            return 2;
        }

        return static::$navigationSort;
    }

    public static function canCreate(): bool
    {
        return ! \App\Support\OpeningPhase::active() && parent::canCreate();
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
            Select::make('currency_id')
                ->label('العملة')
                ->allowHtml()
                ->options(fn (): array => Currency::query()
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(fn (Currency $currency): array => [
                        $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                    ])
                    ->all())
                ->searchable()
                ->default(fn (): mixed => Currency::query()->where('code', 'LYD')->value('id'))
                ->live()
                ->required()
                ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                    $rate = static::defaultRate($state);
                    $set('rate', $rate);
                    $set('lyd_amount', static::lydCounterpart($state, $get('amount'), $rate));
                }),
            TextInput::make('amount')
                ->label('المبلغ')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live()
                ->autofocus()
                ->extraInputAttributes(['data-initial-focus' => '1', 'data-number-decimals' => '3'])
                ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                    $set('lyd_amount', static::lydCounterpart($get('currency_id'), $state, $get('rate')));
                }),
            TextInput::make('rate')
                ->label('السعر')
                ->numeric()
                ->minValue(0.001)
                ->required(fn (Get $get): bool => ! static::currencyIsLyd($get('currency_id')))
                ->visible(fn (Get $get): bool => ! static::currencyIsLyd($get('currency_id')))
                ->dehydrated(fn (Get $get): bool => ! static::currencyIsLyd($get('currency_id')))
                ->live()
                ->helperText('سعر الوحدة مقابل الدينار الليبي.')
                ->extraInputAttributes(['data-number-decimals' => '3'])
                ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                    $set('lyd_amount', static::lydCounterpart($get('currency_id'), $get('amount'), $state));
                }),
            TextInput::make('lyd_amount')
                ->label('المقابل بالدينار')
                ->numeric()
                ->disabled()
                ->dehydrated(false)
                ->helperText('رصيد الزبون يُرصد بهذه القيمة بالدينار، سواء كانت عملة الإيصال أجنبية أو ديناراً. القبض ينقص ما على الزبون، والدفع يزيده.')
                ->extraInputAttributes(['data-number-decimals' => '3']),
            DatePicker::make('voucher_date')
                ->label('التاريخ')
                ->default(now())
                ->required()
                ->native(false),
            TextInput::make('exchange_deal_id')
                ->label('رقم عملية البيع')
                ->disabled()
                ->dehydrated(false),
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
                TextColumn::make('currency.code')->label('العملة'),
                TextColumn::make('amount')->label('المبلغ')->numeric(decimalPlaces: 3),
                TextColumn::make('rate')->label('السعر')->numeric(decimalPlaces: 3),
                TextColumn::make('lyd_amount')->label('المقابل بالدينار')->numeric(decimalPlaces: 3),
                TextColumn::make('exchange_deal_id')->label('رقم عملية البيع')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function currencyIsLyd(mixed $currencyId): bool
    {
        if (blank($currencyId)) {
            return true;
        }

        $currency = Currency::query()->find($currencyId);

        return $currency instanceof Currency && $currency->isLibyanDinar();
    }

    public static function lydCounterpart(mixed $currencyId, mixed $amount, mixed $rate): string
    {
        $value = static::numericValue($amount);
        $price = static::currencyIsLyd($currencyId) ? 1 : static::numericValue($rate);

        return number_format(round($value * $price, 3), 3, '.', '');
    }

    public static function defaultRate(mixed $currencyId): string
    {
        if (static::currencyIsLyd($currencyId)) {
            return '1.000';
        }

        $currency = Currency::query()->find($currencyId);
        $rate = $currency instanceof Currency ? (float) $currency->sell_cash_rate : 0;

        return $rate > 0 ? number_format($rate, 3, '.', '') : '';
    }

    protected static function numericValue(mixed $value): float
    {
        if (! is_numeric(str_replace([',', ' '], '', trim((string) $value)))) {
            return 0;
        }

        return (float) str_replace([',', ' '], '', trim((string) $value));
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
