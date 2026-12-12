<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Forms\TextInput;
use App\Models\AtmBankAccount;
use App\Models\AtmBankAccountBalance;
use App\Models\AtmExternalAccount;
use App\Models\AtmMachine;
use App\Models\Currency;
use App\Models\User;
use App\Services\AtmWithdrawalService;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class AtmExternalFunding extends Page
{
    protected static ?string $navigationLabel = 'تغذية حساب ماكينة خارجي';

    protected static ?string $title = 'تغذية حساب ماكينة خارجي';

    protected static ?string $slug = 'atm-external-funding';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 4;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->role !== UserRole::Cashier
            && ! OpeningPhase::active()
            && ! WorkDayGate::blocksOperations();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        $usd = Currency::query()->where('code', 'USD')->value('id');

        $this->form->fill([
            'atm_machine_id' => null,
            'currency_id' => $usd,
            'amount' => null,
            'notes' => null,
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
                            ->label('تغذية')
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
        return $schema->columns(2)->components([
            Select::make('atm_machine_id')
                ->label('الماكينة')
                ->options(function (): array {
                    $user = Auth::user();

                    return AtmMachine::optionsFor(
                        $user instanceof User ? $user : null,
                        activeOnly: true,
                    );
                })
                ->searchable()
                ->required()
                ->live()
                ->native(false)
                ->helperText('يُخصم من حساب الماكينات المصرفي المرتبط، ويُضاف للحساب الخارجي الخاص بالماكينة.'),
            Placeholder::make('external_account_name')
                ->label('الحساب الخارجي')
                ->content(function (Get $get): string {
                    $account = self::selectedExternalAccount($get('atm_machine_id'));

                    return $account instanceof AtmExternalAccount ? $account->label() : '— غير مربوط —';
                }),
            Placeholder::make('bank_account_name')
                ->label('حساب الماكينات')
                ->content(function (Get $get): string {
                    $bank = self::selectedBankAccount($get('atm_machine_id'));

                    return $bank instanceof AtmBankAccount ? $bank->label() : '—';
                }),
            Select::make('currency_id')
                ->label('العملة')
                ->options(fn (): array => Currency::query()
                    ->whereIn('code', AtmExternalAccount::CURRENCY_CODES)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(fn (Currency $currency): array => [
                        $currency->id => $currency->code.' — '.$currency->name,
                    ])
                    ->all())
                ->required()
                ->live()
                ->native(false),
            Placeholder::make('bank_balance')
                ->label('رصيد حساب الماكينات')
                ->content(function (Get $get): HtmlString|string {
                    $bank = self::selectedBankAccount($get('atm_machine_id'));
                    $currency = Currency::query()->find($get('currency_id'));

                    if (! $bank instanceof AtmBankAccount || ! $currency instanceof Currency) {
                        return '—';
                    }

                    $balance = AtmBankAccountBalance::query()
                        ->where('atm_bank_account_id', $bank->id)
                        ->where('currency_id', $currency->id)
                        ->value('current_balance') ?? 0;

                    return self::currencyBalanceMarkup($currency->code, $balance);
                }),
            Placeholder::make('external_balance')
                ->label('رصيد الحساب الخارجي')
                ->content(function (Get $get): HtmlString|string {
                    $account = self::selectedExternalAccount($get('atm_machine_id'));
                    $currency = Currency::query()->find($get('currency_id'));

                    if (! $account instanceof AtmExternalAccount || ! $currency instanceof Currency) {
                        return '—';
                    }

                    return self::currencyBalanceMarkup($currency->code, $account->balanceFor($currency->code));
                }),
            TextInput::make('amount')
                ->label('المبلغ')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live(onBlur: true)
                ->extraInputAttributes(['data-number-decimals' => '3']),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = Auth::user();

        try {
            $funding = AtmWithdrawalService::fundExternalAccount(
                $data,
                $user instanceof User ? $user : null,
            );
        } catch (ValidationException $exception) {
            Notification::make()
                ->title((string) collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            $field = array_key_first($exception->errors()) ?: 'amount';
            $this->addError('data.'.$field, (string) collect($exception->errors())->flatten()->first());

            return;
        }

        $code = $funding->currency?->code ?? '';
        $amount = Numbers::format($funding->amount, 3);

        Notification::make()
            ->title('تمت تغذية الحساب الخارجي بـ '.$amount.' '.$code)
            ->success()
            ->send();

        $this->form->fill([
            'atm_machine_id' => $data['atm_machine_id'] ?? null,
            'currency_id' => $data['currency_id'] ?? null,
            'amount' => null,
            'notes' => null,
        ]);
    }

    private static function selectedMachine(mixed $id): ?AtmMachine
    {
        $user = Auth::user();

        return AtmMachine::findAccessible(
            $user instanceof User ? $user : null,
            $id,
        );
    }

    private static function selectedExternalAccount(mixed $machineId): ?AtmExternalAccount
    {
        $machine = self::selectedMachine($machineId);

        if (! $machine instanceof AtmMachine || blank($machine->atm_external_account_id)) {
            return null;
        }

        $account = AtmExternalAccount::query()->find($machine->atm_external_account_id);

        return $account instanceof AtmExternalAccount ? $account : null;
    }

    private static function selectedBankAccount(mixed $machineId): ?AtmBankAccount
    {
        $machine = self::selectedMachine($machineId);

        if (! $machine instanceof AtmMachine || blank($machine->atm_bank_account_id)) {
            return null;
        }

        $bank = AtmBankAccount::query()->find($machine->atm_bank_account_id);

        return $bank instanceof AtmBankAccount ? $bank : null;
    }

    private static function currencyBalanceMarkup(string $code, mixed $amount): HtmlString
    {
        $url = Currency::imageUrlForCode($code);
        $flag = $url === null
            ? ''
            : '<img src="'.e($url).'" alt="" width="28" height="20" style="width:28px;height:20px;object-fit:cover;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.12);" />';

        return new HtmlString(
            '<span style="display:inline-flex;align-items:center;gap:0.55rem;direction:ltr;font-variant-numeric:tabular-nums">'
            .$flag
            .'<span>'.e(strtoupper($code)).'</span>'
            .'<span>'.e(Numbers::format($amount, 3)).'</span>'
            .'</span>'
        );
    }
}
