<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\TextInput;
use App\Filament\Pages\CustomerMovementReport;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerBalance;
use App\Support\OpeningPhase;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CustomerResource extends Resource
{
    use ShowsInCashierDataLists;

    protected static ?string $model = Customer::class;

    protected static ?string $navigationLabel = 'الزبائن';

    protected static ?string $modelLabel = 'زبون';

    protected static ?string $pluralModelLabel = 'الزبائن';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'الزبائن';

    protected static ?int $navigationSort = 1;

    protected static ?int $cashierNavigationSort = 21;

    public static function canEdit(Model $record): bool
    {
        return ! ($record instanceof Customer && $record->is_general);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Customer
            && (int) $record->id !== 1
            && ! $record->is_general
            && ! $record->hasTransactions();
    }

    public static function statementAction(): Action
    {
        return Action::make('statement')
            ->label('الحركة')
            ->icon('heroicon-o-document-chart-bar')
            ->url(fn (Customer $record): string => CustomerMovementReport::urlFor($record))
            ->visible(fn (Customer $record): bool => ! $record->is_general);
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء الزبون')
            ->modalDescription('لا يمكن إلغاء الزبون العام أو من له معاملات.')
            ->modalSubmitActionLabel('إلغاء');
    }

    /**
     * @return list<TextInput|Textarea>
     */
    public static function formFields(): array
    {
        return [
            TextInput::make('name')
                ->label('الاسم')
                ->required()
                ->maxLength(255),
            TextInput::make('phone')
                ->label('الهاتف')
                ->tel()
                ->maxLength(30),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            ...static::formFields(),
            Repeater::make('balances')
                ->label('الأرصدة')
                ->helperText('الرصيد الحالي ناتج الرصيد المنقول والحركات، ولا يُعدَّل يدوياً. الرصيد المنقول يُعدَّل في مرحلة الرصيد الإفتتاحي فقط، ثم يُقفل على الجميع. الموجب يعني أن الزبون مدين للشركة، والسالب يعني أن الشركة مدينة للزبون.')
                ->relationship()
                ->addActionLabel('إضافة عملة')
                ->deletable(fn (): bool => static::canAdjustCarriedBalance())
                ->reorderable(false)
                ->columnSpanFull()
                ->visible(function (?Customer $record, string $operation): bool {
                    if ($record instanceof Customer && $record->is_general) {
                        return false;
                    }

                    return $operation !== 'create' || static::canAdjustCarriedBalance();
                })
                ->table([
                    TableColumn::make('العملة')->markAsRequired(),
                    TableColumn::make('الرصيد المنقول'),
                    TableColumn::make('الرصيد الحالي'),
                ])
                ->components([
                    Select::make('currency_id')
                        ->label('العملة')
                        ->hiddenLabel()
                        ->allowHtml()
                        ->options(fn (): array => Currency::query()
                            ->orderBy('id')
                            ->get()
                            ->mapWithKeys(fn (Currency $currency): array => [
                                $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                            ])
                            ->all())
                        ->searchable()
                        ->required()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('opening_balance')
                        ->label('الرصيد المنقول')
                        ->hiddenLabel()
                        ->numeric()
                        ->default(0)
                        ->extraInputAttributes(fn (Get $get): array => static::negativeAmountAttributes($get('opening_balance')))
                        ->disabled(fn (string $operation): bool => $operation === 'view' || ! static::canAdjustCarriedBalance())
                        ->dehydrated(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance())
                        ->required(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance()),
                    TextInput::make('current_balance')
                        ->label('الرصيد الحالي')
                        ->hiddenLabel()
                        ->numeric()
                        ->disabled()
                        ->dehydrated(false)
                        ->default(0)
                        ->extraInputAttributes(fn (Get $get): array => static::negativeAmountAttributes($get('current_balance'))),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('الرقم'),
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('phone')->label('الهاتف')->searchable(),
                TextColumn::make('balances_summary')
                    ->label('الرصيد الحالي')
                    ->html()
                    ->state(fn (Customer $record): string => static::balancesSummary($record)),
                TextColumn::make('is_general')
                    ->label('النوع')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'عام — سداد كامل' : 'معاملات'),
                TextColumn::make('notes')->label('ملاحظات')->limit(40),
            ])
            ->defaultSort('id')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('balances.currency'))
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                static::statementAction(),
                static::cancelAction(),
            ]);
    }

    public static function balancesSummary(Customer $record): string
    {
        if ($record->balances->isEmpty()) {
            return '—';
        }

        return $record->balances
            ->map(function (CustomerBalance $balance): string {
                $formatted = number_format((float) $balance->current_balance, 3, '.', '');
                $text = e(trim(($balance->currency?->code ?? '').' '.$formatted));

                if (! str_starts_with($formatted, '-')) {
                    return $text;
                }

                return '<span style="color:#dc2626;font-weight:600;">'.$text.'</span>';
            })
            ->implode(' · ');
    }

    /**
     * @return array<string, string>
     */
    protected static function negativeAmountAttributes(mixed $value): array
    {
        if (! is_numeric($value) || ! str_starts_with(number_format((float) $value, 3, '.', ''), '-')) {
            return [];
        }

        return ['style' => 'color:#dc2626 !important;font-weight:600'];
    }

    protected static function canAdjustCarriedBalance(): bool
    {
        return OpeningPhase::canEditOpeningBalances();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
