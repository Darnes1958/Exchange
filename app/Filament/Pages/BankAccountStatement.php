<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExceptCashiers;
use App\Models\BankAccount;
use App\Models\Currency;
use App\Services\BankAccountStatement as BankAccountStatementData;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;

class BankAccountStatement extends Page
{
    use ExceptCashiers;

    protected static ?string $navigationLabel = 'كشف حساب مصرفي';

    protected static ?string $title = 'كشف حساب مصرفي';

    protected static ?string $slug = 'bank-account-statement';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 8;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected string $view = 'filament.pages.bank-account-statement';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'bank_account_id' => request()->integer('bank_account_id') ?: null,
            'currency_id' => request()->integer('currency_id') ?: Currency::query()->where('code', 'LYD')->value('id'),
            'from' => null,
            'to' => null,
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(4);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('bank_account_id')
                ->label('الحساب')
                ->options(fn (): array => BankAccount::query()
                    ->with('bankBranch.bank')
                    ->where('is_active', true)
                    ->orderBy('account_number')
                    ->get()
                    ->mapWithKeys(fn (BankAccount $account): array => [$account->id => $account->label()])
                    ->all())
                ->searchable()
                ->preload()
                ->live()
                ->required()
                ->native(false),
            Select::make('currency_id')
                ->label('العملة')
                ->allowHtml()
                ->options(fn (): array => Currency::query()
                    ->where('is_active', true)
                    ->whereIn('code', ['LYD', 'USD'])
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(fn (Currency $currency): array => [
                        $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                    ])
                    ->all())
                ->searchable()
                ->live()
                ->required()
                ->native(false),
            DatePicker::make('from')
                ->label('من تاريخ')
                ->native(false)
                ->live(),
            DatePicker::make('to')
                ->label('إلى تاريخ')
                ->native(false)
                ->live(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form'),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function report(): ?array
    {
        $data = $this->data ?? [];

        return BankAccountStatementData::make(
            isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null,
            isset($data['currency_id']) ? (int) $data['currency_id'] : null,
            $data['from'] ?? null,
            $data['to'] ?? null,
        );
    }
}
