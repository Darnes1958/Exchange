<?php

namespace App\Filament\Resources\ExternalTransfers;

use App\Enums\IncomingCommission;
use App\Enums\InternalTransferDirection;
use App\Enums\InternalTransferSettlement;
use App\Enums\OutgoingCommission;
use App\Filament\Forms\CountrySelect;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Forms\TextInput;
use App\Models\Country;
use App\Models\Currency;
use App\Models\ExternalOffice;
use App\Models\ExternalTransfer;
use App\Services\ExternalTransferService;
use App\Support\Numbers;
use App\Support\TransferReference;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class ExternalTransferForm
{
    /**
     * @return list<Radio|Select|TextInput|Placeholder|Section|Grid>
     */
    public static function components(): array
    {
        return [
            Radio::make('direction')
                ->label('النوع')
                ->options(InternalTransferDirection::options())
                ->default(InternalTransferDirection::Incoming->value)
                ->inline()
                ->live()
                ->required()
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->dehydrated()
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    $set('commission_type', IncomingCommission::Deducted->value);
                    $set('settlement', InternalTransferSettlement::Cash->value);
                    static::fillRate($get, $set);
                })
                ->columnSpanFull(),
            Select::make('external_office_id')
                ->label('المكتب الخارجي')
                ->relationship('office', 'name', fn (Builder $query): Builder => $query->with('country')->orderBy('name'))
                ->getOptionLabelFromRecordUsing(function (ExternalOffice $office): string {
                    $country = $office->country instanceof Country ? $office->country->label() : '';

                    return trim($office->name.' '.$country).' — '.$office->balancesSummary();
                })
                ->searchable()
                ->preload()
                ->live()
                ->required()
                ->native(false)
                ->manageOptionForm(fn (): array => [
                    TextInput::make('name')
                        ->label('اسم المكتب')
                        ->required()
                        ->maxLength(255),
                    CountrySelect::make(),
                ])
                ->createOptionAction(fn (Action $action): Action => $action
                    ->label('مكتب جديد')
                    ->modalHeading('مكتب خارجي جديد')
                    ->modalSubmitActionLabel('حفظ'))
                ->editOptionAction(fn (Action $action): Action => $action
                    ->label('تعديل')
                    ->modalHeading('تعديل المكتب')
                    ->modalSubmitActionLabel('حفظ')),
            Placeholder::make('office_balance')
                ->label('رصيد المكتب')
                ->content(function (Get $get): string {
                    $office = ExternalOffice::query()->find($get('external_office_id'));

                    if (! $office instanceof ExternalOffice) {
                        return '—';
                    }

                    $currencyId = (int) $get('currency_id');

                    if ($currencyId > 0) {
                        $currency = Currency::query()->find($currencyId);
                        $code = $currency instanceof Currency ? $currency->code : '';

                        return trim(number_format((float) $office->currencyBalance($currencyId), 3, '.', ',').' '.$code);
                    }

                    return $office->balancesSummary();
                }),
            Grid::make(3)
                ->columnSpanFull()
                ->schema([
                    Select::make('currency_id')
                        ->label('العملة')
                        ->hiddenLabel()
                        ->prefix('العملة')
                        ->allowHtml()
                        ->options(fn (): array => Currency::query()
                            ->where('is_active', true)
                            ->where('code', '!=', 'LYD')
                            ->orderBy('id')
                            ->get()
                            ->mapWithKeys(fn (Currency $currency): array => [
                                $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                            ])
                            ->all())
                        ->searchable()
                        ->live()
                        ->default(fn (): mixed => Currency::query()->where('code', 'USD')->value('id'))
                        ->required()
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            static::fillRate($get, $set);
                        }),
                    TextInput::make('amount')
                        ->label('الكمية')
                        ->hiddenLabel()
                        ->prefix('الكمية')
                        ->numeric()
                        ->minValue(0.001)
                        ->live()
                        ->required()
                        ->extraInputAttributes(['data-initial-focus' => '1', 'data-number-decimals' => '3']),
                    TextInput::make('rate')
                        ->label('السعر')
                        ->hiddenLabel()
                        ->prefix('السعر')
                        ->numeric()
                        ->minValue(0.001)
                        ->live()
                        ->required()
                        ->extraInputAttributes(['data-number-decimals' => '3']),
                ]),
            TextInput::make('reference')
                ->label('إشاري الحوالة')
                ->required(fn (Get $get, string $operation): bool => $operation === 'create' && ! self::outgoing($get))
                ->visible(fn (Get $get, string $operation): bool => $operation !== 'create' || ! self::outgoing($get))
                ->disabled(fn (string $operation): bool => $operation !== 'create')
                ->dehydrated(fn (Get $get, string $operation): bool => $operation === 'create' && ! self::outgoing($get))
                ->maxLength(255)
                ->autofocus(),
            Placeholder::make('outgoing_reference')
                ->label('إشاري الحوالة')
                ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && self::outgoing($get))
                ->content(fn (): HtmlString => new HtmlString(
                    TransferReference::markup(TransferReference::peek('F', ExternalTransfer::class))
                )),
            TextInput::make('sender_name')
                ->label('الاسم')
                ->required()
                ->maxLength(255),
            TextInput::make('sender_phone')
                ->label('رقم الهاتف')
                ->required()
                ->maxLength(30),
            TextInput::make('sender_identity')
                ->label(fn (Get $get): string => self::outgoing($get) ? 'إثبات الهوية' : 'رقم الهوية')
                ->maxLength(255)
                ->required(fn (Get $get): bool => self::outgoing($get)),
            TextInput::make('commission')
                ->label('قيمة العمولة')
                ->numeric()
                ->minValue(0)
                ->live()
                ->required()
                ->extraInputAttributes(['data-number-decimals' => '3']),
            Radio::make('commission_type')
                ->label('نوع العمولة')
                ->options(fn (Get $get): array => self::outgoing($get)
                    ? OutgoingCommission::options()
                    : IncomingCommission::options())
                ->default(IncomingCommission::Deducted->value)
                ->inline()
                ->live()
                ->required()
                ->columnSpanFull(),
            Radio::make('settlement')
                ->label('طريقة القبض')
                ->options(InternalTransferSettlement::options())
                ->default(InternalTransferSettlement::Cash->value)
                ->inline()
                ->live()
                ->required(fn (Get $get): bool => self::outgoing($get))
                ->visible(fn (Get $get): bool => self::outgoing($get))
                ->dehydrated(fn (Get $get): bool => self::outgoing($get)),
            ...LocalBankAccountSelect::make(
                'bank_account_id',
                fn (Get $get): bool => self::outgoing($get) && $get('settlement') === InternalTransferSettlement::Bank->value,
            ),
            Placeholder::make('transfer_preview')
                ->label('النتيجة')
                ->columnSpanFull()
                ->content(function (Get $get): string {
                    $direction = InternalTransferDirection::tryFrom((string) $get('direction')) ?? InternalTransferDirection::Incoming;

                    return ExternalTransferService::preview(
                        $direction,
                        (string) $get('commission_type'),
                        $get('amount'),
                        $get('commission'),
                        $get('rate'),
                        (string) $get('settlement'),
                    );
                }),
            Section::make('المستلم')
                ->visible(fn (Get $get): bool => self::outgoing($get))
                ->schema([
                    TextInput::make('recipient_name')
                        ->label('الاسم')
                        ->required(fn (Get $get): bool => self::outgoing($get))
                        ->dehydrated(fn (Get $get): bool => self::outgoing($get))
                        ->maxLength(255),
                    TextInput::make('recipient_identity')
                        ->label('الإثبات')
                        ->required(fn (Get $get): bool => self::outgoing($get))
                        ->dehydrated(fn (Get $get): bool => self::outgoing($get))
                        ->maxLength(255),
                    TextInput::make('recipient_phone')
                        ->label('الهاتف')
                        ->required(fn (Get $get): bool => self::outgoing($get))
                        ->dehydrated(fn (Get $get): bool => self::outgoing($get))
                        ->maxLength(30),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ];
    }

    public static function fillRate(Get $get, Set $set): void
    {
        $currency = Currency::query()->find($get('currency_id'));

        if (! $currency instanceof Currency) {
            return;
        }

        $attribute = self::outgoing($get) ? 'sell_cash_rate' : 'buy_cash_rate';
        $set('rate', Numbers::format($currency->{$attribute}, 3));
    }

    private static function outgoing(Get $get): bool
    {
        return $get('direction') === InternalTransferDirection::Outgoing->value;
    }
}
