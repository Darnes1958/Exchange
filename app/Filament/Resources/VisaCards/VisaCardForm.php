<?php

namespace App\Filament\Resources\VisaCards;

use App\Enums\VisaCardSettlement;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Forms\TextInput;
use App\Models\VisaBank;
use App\Models\VisaBankBranch;
use App\Models\VisaCard;
use App\Models\VisaCardHolder;
use App\Models\VisaSupplier;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class VisaCardForm
{
    /**
     * @return list<Select|TextInput|Textarea|Placeholder>
     */
    public static function components(): array
    {
        return [
            TextInput::make('code')
                ->label('الكود')
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (string $operation): bool => $operation === 'view'),
            Placeholder::make('stage_view')
                ->label('المرحلة')
                ->visible(fn (string $operation): bool => $operation === 'view')
                ->content(fn (?VisaCard $record): string => $record?->stage?->label() ?? '—'),
            Placeholder::make('usd_view')
                ->label('رصيد البطاقة $')
                ->visible(fn (string $operation): bool => $operation === 'view')
                ->content(fn (?VisaCard $record): string => $record ? number_format((float) $record->usd_balance, 3, '.', ',') : '—'),
            Placeholder::make('cost_view')
                ->label('إجمالي التكلفة')
                ->visible(fn (string $operation): bool => $operation === 'view')
                ->content(fn (?VisaCard $record): string => $record ? number_format((float) $record->total_cost, 3, '.', ',') : '—'),
            Placeholder::make('delivery_view')
                ->label('التسليم لصاحب البطاقة')
                ->visible(fn (string $operation): bool => $operation === 'view')
                ->content(function (?VisaCard $record): HtmlString|string {
                    if (! $record instanceof VisaCard) {
                        return '—';
                    }

                    if ($record->isReturned()) {
                        return new HtmlString(
                            '<span style="color:#b91c1c;font-weight:700">مرجعة</span>'
                            .' بتاريخ '.$record->returned_at?->format('Y-m-d')
                            .' — توقفت العمليات عليها وتُعدّ مسلّمة.'
                        );
                    }

                    if (filled($record->delivered_at)) {
                        return new HtmlString(
                            '<span style="color:#15803d;font-weight:700">مسلمة</span>'
                            .' بتاريخ '.$record->delivered_at?->format('Y-m-d')
                        );
                    }

                    return new HtmlString('<span style="color:#b45309;font-weight:700">لم تسلم</span>');
                }),
            Select::make('visa_supplier_id')
                ->label('الزبون المورد')
                ->relationship('supplier', 'name', fn (Builder $query): Builder => $query->orderBy('id'))
                ->default(fn (): mixed => VisaSupplier::generalId())
                ->getOptionLabelFromRecordUsing(fn (VisaSupplier $supplier): string => $supplier->is_general ? 'بسام (عام)' : $supplier->name)
                ->searchable()
                ->preload()
                ->live()
                ->required()
                ->native(false)
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    if (static::supplierIsGeneral($get('visa_supplier_id'))) {
                        $set('paid_amount', $get('purchase_price'));
                    }
                })
                ->createOptionForm(fn (): array => [
                    TextInput::make('name')->label('الاسم')->required()->maxLength(255),
                    TextInput::make('phone')->label('الهاتف')->tel()->maxLength(30),
                ])
                ->createOptionUsing(fn (array $data): int => (int) VisaSupplier::query()->create($data)->getKey())
                ->createOptionAction(fn (Action $action): Action => $action
                    ->label('مورد جديد')
                    ->modalHeading('مورد بطاقات جديد')
                    ->modalSubmitActionLabel('حفظ')),
            Select::make('visa_bank_id')
                ->label('المصرف')
                ->relationship('bank', 'name', fn (Builder $query): Builder => $query->where('is_active', true)->orderBy('name'))
                ->searchable()
                ->preload()
                ->required()
                ->live()
                ->native(false)
                ->afterStateUpdated(fn (Set $set) => $set('visa_bank_branch_id', null))
                ->createOptionForm(fn (): array => [
                    TextInput::make('name')->label('اسم المصرف')->required()->maxLength(255),
                ])
                ->createOptionUsing(fn (array $data): int => (int) VisaBank::query()->create($data)->getKey())
                ->createOptionAction(fn (Action $action): Action => $action
                    ->label('مصرف جديد')
                    ->modalHeading('مصرف فيزا جديد')
                    ->modalSubmitActionLabel('حفظ')),
            Select::make('visa_bank_branch_id')
                ->label('الفرع')
                ->options(function (Get $get, ?VisaCard $record): array {
                    $bankId = $get('visa_bank_id');

                    if (blank($bankId)) {
                        return [];
                    }

                    return VisaBankBranch::query()
                        ->where('visa_bank_id', $bankId)
                        ->where(function (Builder $query) use ($record): void {
                            $query->where('is_active', true);

                            if ($record?->visa_bank_branch_id) {
                                $query->orWhereKey($record->visa_bank_branch_id);
                            }
                        })
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->visible(fn (Get $get): bool => filled($get('visa_bank_id')))
                ->searchable()
                ->required()
                ->native(false)
                ->helperText('فروع المصرف المختار فقط. تُضاف الفروع من شاشة المصرف بعد حفظه.'),
            TextInput::make('account_number')
                ->label('رقم الحساب')
                ->required()
                ->maxLength(255),
            TextInput::make('card_number')
                ->label('رقم البطاقة')
                ->required()
                ->minLength(16)
                ->maxLength(16)
                ->rules(['regex:/^\d{16}$/'])
                ->validationMessages([
                    'regex' => 'رقم البطاقة 16 رقماً.',
                ]),
            TextInput::make('national_id')
                ->label('الرقم الوطني')
                ->required()
                ->maxLength(40)
                ->live(onBlur: true)
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $holder = VisaCardHolder::query()->where('national_id', trim((string) $state))->first();

                    if (! $holder instanceof VisaCardHolder) {
                        return;
                    }

                    $set('holder_phone', $holder->phone);
                    $set('holder_name', $holder->name);
                    $set('holder_identity', $holder->identity);
                }),
            TextInput::make('holder_phone')
                ->label('الهاتف')
                ->required()
                ->maxLength(30)
                ->live(onBlur: true)
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    $holder = VisaCardHolder::query()->where('phone', trim((string) $state))->first();

                    if (! $holder instanceof VisaCardHolder) {
                        return;
                    }

                    $set('national_id', $holder->national_id);
                    $set('holder_name', $holder->name);
                    $set('holder_identity', $holder->identity);
                }),
            TextInput::make('holder_name')
                ->label('الاسم')
                ->required()
                ->maxLength(255),
            TextInput::make('holder_identity')
                ->label('الإثبات')
                ->required()
                ->maxLength(255),
            TextInput::make('purchase_usd_balance')
                ->label('رصيد البطاقة بالدولار')
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->required()
                ->live()
                ->extraInputAttributes(['data-number-decimals' => '3']),
            TextInput::make('purchase_price')
                ->label('سعر الشراء')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live(onBlur: true)
                ->afterStateUpdated(function (Get $get, Set $set, mixed $state): void {
                    if (static::supplierIsGeneral($get('visa_supplier_id'))) {
                        $set('paid_amount', $state);
                    }
                })
                ->extraInputAttributes(['data-number-decimals' => '3']),
            TextInput::make('paid_amount')
                ->label('المدفوع')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live(onBlur: true)
                ->default(fn (Get $get): mixed => $get('purchase_price'))
                ->disabled(fn (Get $get): bool => static::supplierIsGeneral($get('visa_supplier_id')))
                ->dehydrated()
                ->visible(fn (string $operation): bool => $operation !== 'view')
                ->helperText(fn (Get $get): string => static::supplierIsGeneral($get('visa_supplier_id'))
                    ? 'الزبون العام: يُدفع كامل ثمن البطاقة.'
                    : 'زبون معروف: أدخل المدفوع بما لا يتجاوز ثمن البطاقة.')
                ->extraInputAttributes(['data-number-decimals' => '3']),
            Radio::make('settlement')
                ->label('طريقة الدفع')
                ->options([
                    VisaCardSettlement::Cash->value => 'نقدي',
                    VisaCardSettlement::Bank->value => 'صك',
                ])
                ->default(VisaCardSettlement::Cash->value)
                ->inline()
                ->live()
                ->required()
                ->visible(fn (string $operation): bool => $operation !== 'view')
                ->helperText('نقدي من خزينة الصراف، وصك من حساب مصرفي محلي.'),
            ...LocalBankAccountSelect::make(
                'bank_account_id',
                fn (Get $get): bool => $get('settlement') === VisaCardSettlement::Bank->value,
            ),
            Placeholder::make('paid_view')
                ->label('المدفوع عند الشراء')
                ->visible(fn (string $operation): bool => $operation === 'view')
                ->content(function (?VisaCard $record): string {
                    if (! $record instanceof VisaCard) {
                        return '—';
                    }

                    $paid = number_format((float) ($record->paid_amount ?? $record->purchase_price), 3, '.', ',');
                    $method = match ($record->purchase_settlement) {
                        VisaCardSettlement::Bank => 'صك',
                        default => 'نقدي',
                    };

                    return $paid.' — '.$method;
                }),
            Placeholder::make('purchase_path')
                ->label('المسار')
                ->columnSpanFull()
                ->content(fn (Get $get): string => (float) str_replace(',', '', (string) $get('purchase_usd_balance')) > 0
                    ? 'البطاقة معبأة: تُحفظ بسعر الشراء ورصيدها في انتظار البيع أو السحب.'
                    : 'البطاقة فارغة: تمر بالمطابقة ثم الحجز ثم الإيداع، ويمكن بيعها في أي مرحلة.'),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->rows(2)
                ->columnSpanFull(),
        ];
    }

    private static function supplierIsGeneral(mixed $supplierId): bool
    {
        if (blank($supplierId)) {
            return true;
        }

        return VisaSupplier::query()->whereKey($supplierId)->where('is_general', true)->exists();
    }
}
