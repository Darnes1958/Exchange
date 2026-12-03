<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Forms\TextInput;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\User;
use App\Services\AccountToCashService;
use App\Support\Numbers;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class AccountToCash extends Page
{
    protected static ?string $navigationLabel = 'من حساب إلى كاش';

    protected static ?string $title = 'من حساب إلى كاش';

    protected static string|\UnitEnum|null $navigationGroup = 'الصرافة';

    protected static ?int $navigationSort = 3;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->role === UserRole::Cashier;
    }

    public function mount(): void
    {
        $usd = Currency::query()->where('code', 'USD')->first();

        $this->form->fill([
            'customer_id' => Customer::query()->where('is_general', true)->value('id'),
            'sell_rate' => $usd instanceof Currency ? Numbers::format($usd->sell_check_rate, 3) : null,
            'buy_rate' => $usd instanceof Currency ? Numbers::format($usd->buy_cash_rate, 3) : null,
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('تنفيذ')
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.account-to-cash-summary')
                ->viewData(fn (Get $get): array => AccountToCashService::preview(
                    $get('cash_amount'),
                    $get('sell_rate'),
                    $get('buy_rate'),
                ) ?? []),
            Select::make('customer_id')
                ->label('الزبون')
                ->options(fn (): array => Customer::query()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->preload()
                ->required(),
            Grid::make(3)->schema(LocalBankAccountSelect::make(
                'bank_account_id',
                fn (): bool => true,
                inline: true,
            )),
            Grid::make(3)->schema([
                TextInput::make('cash_amount')
                    ->label('المبلغ النقدي')
                    ->numeric()
                    ->minValue(0.001)
                    ->required()
                    ->live()
                    ->autofocus()
                    ->extraInputAttributes(['data-number-decimals' => '3']),
                TextInput::make('buy_rate')
                    ->label('سعر الشراء')
                    ->numeric()
                    ->minValue(0.001)
                    ->required()
                    ->live()
                    ->extraInputAttributes(['data-number-decimals' => '3']),
                TextInput::make('sell_rate')
                    ->label('سعر البيع')
                    ->numeric()
                    ->minValue(0.001)
                    ->required()
                    ->live()
                    ->extraInputAttributes(['data-number-decimals' => '3']),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        try {
            $result = AccountToCashService::execute($data, auth()->user() instanceof User ? auth()->user() : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title((string) collect($exception->errors())->flatten()->first())
                ->danger()
                ->persistent()
                ->send();

            $field = array_key_first($exception->errors()) ?: 'cash_amount';
            $this->addError('data.'.$field, (string) collect($exception->errors())->flatten()->first());

            return;
        }

        Notification::make()
            ->title('تم تسليم '.$result['cash'].' دينار كاش')
            ->body('دولار '.$result['quantity'].' — الحساب '.$result['bank'].' — الفرق '.$result['spread'])
            ->success()
            ->send();

        $this->data['cash_amount'] = null;
    }
}
