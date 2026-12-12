<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Forms\TextInput;
use App\Models\AtmExternalAccount;
use App\Models\AtmMachine;
use App\Models\Currency;
use App\Models\ExternalOffice;
use App\Models\ExternalOfficeBalance;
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

class AtmExternalOfficeTransfer extends Page
{
    protected static ?string $navigationLabel = 'تحويل لمكتب خارجي';

    protected static ?string $title = 'تحويل دولار لمكتب خارجي';

    protected static ?string $slug = 'atm-external-office-transfer';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 7;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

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
            'external_office_id' => null,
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
                            ->label('تحويل')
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
                ->helperText('ماكينات فرع الصراف فقط. يُخصم التحويل من الحساب الخارجي المرتبط بالماكينة.'),
            Placeholder::make('machine_balance')
                ->label('رصيد الماكينة')
                ->content(function (Get $get): HtmlString|string {
                    $machine = self::selectedMachine($get('atm_machine_id'));

                    if (! $machine instanceof AtmMachine) {
                        return '—';
                    }

                    return self::usdBalanceMarkup(AtmWithdrawalService::machineBalance($machine));
                }),
            Placeholder::make('external_account_name')
                ->label('الحساب الخارجي للماكينة')
                ->content(function (Get $get): string {
                    $account = self::selectedExternalAccount($get('atm_machine_id'));

                    return $account instanceof AtmExternalAccount ? $account->label() : '— غير مربوط —';
                }),
            Placeholder::make('external_account_balance')
                ->label('رصيد الحساب الخارجي')
                ->content(function (Get $get): HtmlString|string {
                    $account = self::selectedExternalAccount($get('atm_machine_id'));

                    if (! $account instanceof AtmExternalAccount) {
                        return '—';
                    }

                    return self::usdBalanceMarkup($account->balanceFor('USD'));
                }),
            Select::make('external_office_id')
                ->label('المكتب / الشركة')
                ->options(fn (): array => ExternalOffice::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->required()
                ->live()
                ->native(false)
                ->helperText('الجهة المستلمة للتحويل.'),
            Placeholder::make('office_balance')
                ->label('رصيد المكتب')
                ->content(function (Get $get): HtmlString|string {
                    $office = ExternalOffice::query()->find($get('external_office_id'));

                    if (! $office instanceof ExternalOffice) {
                        return '—';
                    }

                    $usdId = Currency::query()->where('code', 'USD')->value('id');
                    $balance = ExternalOfficeBalance::query()
                        ->where('external_office_id', $office->id)
                        ->where('currency_id', $usdId)
                        ->value('balance') ?? 0;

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
                    $machine = self::selectedMachine($get('atm_machine_id'));
                    $amount = (float) str_replace([',', ' '], '', (string) ($get('amount_usd') ?? 0));

                    if (! $machine instanceof AtmMachine || $amount <= 0) {
                        return false;
                    }

                    return $amount > (float) AtmWithdrawalService::machineBalance($machine) + 0.0005;
                })
                ->content(function (Get $get): HtmlString {
                    $machine = self::selectedMachine($get('atm_machine_id'));
                    $available = $machine instanceof AtmMachine
                        ? AtmWithdrawalService::machineBalance($machine)
                        : '0.000';

                    return new HtmlString(
                        '<div style="padding:.75rem 1rem;border-radius:.5rem;background:#fff7ed;color:#9a3412">'
                        .'رصيد الماكينة '.e(Numbers::format($available, 3)).' ولا يكفي لهذا المبلغ. يمكن إتمام التحويل، وسيُخصم من رصيد الماكينة والحساب الخارجي (مكشوف مسموح).'
                        .'</div>'
                    );
                }),
            Placeholder::make('overdraft_notice')
                ->label('مكشوف الحساب الخارجي')
                ->columnSpanFull()
                ->visible(function (Get $get): bool {
                    $account = self::selectedExternalAccount($get('atm_machine_id'));
                    $amount = (float) str_replace([',', ' '], '', (string) ($get('amount_usd') ?? 0));

                    if (! $account instanceof AtmExternalAccount || $amount <= 0) {
                        return false;
                    }

                    return $amount > (float) $account->balanceFor('USD') + 0.0005;
                })
                ->content(function (Get $get): HtmlString {
                    $account = self::selectedExternalAccount($get('atm_machine_id'));
                    $available = $account instanceof AtmExternalAccount
                        ? $account->balanceFor('USD')
                        : '0.000';

                    return new HtmlString(
                        '<div style="padding:.75rem 1rem;border-radius:.5rem;background:#eff6ff;color:#1e3a8a">'
                        .'رصيد الحساب الخارجي '.e(Numbers::format($available, 3)).' ولا يكفي. التحويل مسموح وسيُصبح الحساب مكشوفاً.'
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
            $settlements = AtmWithdrawalService::transferFromExternalToOffice(
                $data,
                $user instanceof User ? $user : null,
            );
        } catch (ValidationException $exception) {
            Notification::make()
                ->title((string) collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            $field = array_key_first($exception->errors()) ?: 'amount_usd';
            $this->addError('data.'.$field, (string) collect($exception->errors())->flatten()->first());

            return;
        }

        $total = Numbers::format(collect($settlements)->sum(fn ($row): float => (float) $row->amount_usd), 3);

        Notification::make()
            ->title('تم تحويل '.$total.' دولار للمكتب الخارجي')
            ->success()
            ->send();

        $this->form->fill([
            'atm_machine_id' => $data['atm_machine_id'] ?? null,
            'external_office_id' => $data['external_office_id'] ?? null,
            'amount_usd' => null,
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
