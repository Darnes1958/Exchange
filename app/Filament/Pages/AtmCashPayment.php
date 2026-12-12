<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Forms\TextInput;
use App\Models\AtmMachine;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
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

class AtmCashPayment extends Page
{
    protected static ?string $navigationLabel = 'دفع كاش دولار';

    protected static ?string $title = 'دفع كاش دولار';

    protected static ?string $slug = 'atm-cash-payment';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 6;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->role === UserRole::Cashier
            && ! OpeningPhase::active()
            && ! WorkDayGate::blocksOperations();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        $this->form->fill([
            'atm_machine_id' => null,
            'amount_usd' => null,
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
                            ->label('صرف')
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
                        branchCashOnly: true,
                    );
                })
                ->searchable()
                ->required()
                ->live()
                ->native(false)
                ->helperText('ماكينات فرع الصراف فقط. رصيد الماكينة هو صافي السحوبات بعد العمولات ناقص ما صُرف كاشاً.'),
            Placeholder::make('machine_balance')
                ->label('رصيد الماكينة')
                ->content(function (Get $get): HtmlString|string {
                    $user = Auth::user();
                    $machine = AtmMachine::findAccessible(
                        $user instanceof User ? $user : null,
                        $get('atm_machine_id'),
                    );

                    if (! $machine instanceof AtmMachine) {
                        return '—';
                    }

                    return self::usdBalanceMarkup(AtmWithdrawalService::machineBalance($machine));
                }),
            Placeholder::make('vault_balance')
                ->label('رصيد خزينة الصراف')
                ->content(function (): HtmlString|string {
                    $vault = self::cashierVault();

                    if (! $vault instanceof CashierVault) {
                        return '—';
                    }

                    $usdId = Currency::query()->where('code', 'USD')->value('id');
                    $balance = CashierVaultBalance::query()
                        ->where('cashier_vault_id', $vault->id)
                        ->where('currency_id', $usdId)
                        ->value('current_balance') ?? 0;

                    return self::usdBalanceMarkup($balance);
                }),
            TextInput::make('amount_usd')
                ->label('المبلغ بالدولار')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live(onBlur: true)
                ->extraInputAttributes(['data-number-decimals' => '3']),
            Placeholder::make('shortage_notice')
                ->label('تنبيه')
                ->columnSpanFull()
                ->visible(function (Get $get): bool {
                    $user = Auth::user();
                    $machine = AtmMachine::findAccessible(
                        $user instanceof User ? $user : null,
                        $get('atm_machine_id'),
                    );
                    $amount = (float) str_replace([',', ' '], '', (string) ($get('amount_usd') ?? 0));

                    if (! $machine instanceof AtmMachine || $amount <= 0) {
                        return false;
                    }

                    return $amount > (float) AtmWithdrawalService::machineBalance($machine) + 0.0005;
                })
                ->content(function (Get $get): HtmlString {
                    $user = Auth::user();
                    $machine = AtmMachine::findAccessible(
                        $user instanceof User ? $user : null,
                        $get('atm_machine_id'),
                    );
                    $available = $machine instanceof AtmMachine
                        ? AtmWithdrawalService::machineBalance($machine)
                        : '0.000';

                    return new HtmlString(
                        '<div style="padding:.75rem 1rem;border-radius:.5rem;background:#fff7ed;color:#9a3412">'
                        .'رصيد الماكينة '.e(Numbers::format($available, 3)).' ولا يكفي لهذا المبلغ. يمكن إتمام الصرف، وسيُخصم من رصيد الماكينة.'
                        .'</div>'
                    );
                }),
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
            $deliveries = AtmWithdrawalService::payCashFromMachine($data, $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title((string) collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            $field = array_key_first($exception->errors()) ?: 'amount_usd';
            $this->addError('data.'.$field, (string) collect($exception->errors())->flatten()->first());

            return;
        }

        $total = Numbers::format(collect($deliveries)->sum(fn ($delivery): float => (float) $delivery->amount_usd), 3);

        Notification::make()
            ->title('تم صرف '.$total.' دولار لزبون عام')
            ->success()
            ->send();

        $this->form->fill([
            'atm_machine_id' => $data['atm_machine_id'] ?? null,
            'amount_usd' => null,
            'notes' => null,
        ]);
    }

    private static function cashierVault(): ?CashierVault
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->role !== UserRole::Cashier) {
            return null;
        }

        return CashierVault::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();
    }

    private static function usdBalanceMarkup(mixed $amount): HtmlString
    {
        $url = Currency::imageUrlForCode('USD');
        $flag = $url === null
            ? ''
            : '<img src="'.e($url).'" alt="" width="28" height="20" style="width:28px;height:20px;object-fit:cover;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.12);" />';

        return new HtmlString(
            '<span style="display:inline-flex;align-items:center;gap:0.55rem;direction:ltr;font-variant-numeric:tabular-nums">'
            .$flag
            .'<span>USD</span>'
            .'<span>'.e(Numbers::format($amount, 3)).'</span>'
            .'</span>'
        );
    }
}
