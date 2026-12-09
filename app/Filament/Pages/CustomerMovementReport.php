<?php

namespace App\Filament\Pages;

use App\Models\Customer;
use App\Services\CustomerMovementReport as CustomerMovementReportData;
use App\Services\CustomerMovementReportPdf;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use InvalidArgumentException;

class CustomerMovementReport extends Page
{
    protected static ?string $navigationLabel = 'تقرير حركة زبون';

    protected static ?string $title = 'تقرير حركة زبون';

    protected static string|\UnitEnum|null $navigationGroup = 'التقارير';

    protected static ?int $navigationSort = 10;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user';

    protected string $view = 'filament.pages.customer-movement-report';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'customer_id' => request()->integer('customer_id') ?: null,
            'from' => null,
            'to' => null,
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportPdf')
                ->label('تصدير PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->disabled(fn (): bool => blank($this->data['customer_id'] ?? null))
                ->action(function () {
                    try {
                        $binary = CustomerMovementReportPdf::binary(
                            isset($this->data['customer_id']) ? (int) $this->data['customer_id'] : null,
                            $this->data['from'] ?? null,
                            $this->data['to'] ?? null,
                        );
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()
                            ->title($exception->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    $name = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', (string) ($this->report()['customer']['name'] ?? 'زبون')) ?: 'زبون';

                    return response()->streamDownload(function () use ($binary): void {
                        echo $binary;
                    }, 'حركة-زبون-'.$name.'.pdf', [
                        'Content-Type' => 'application/pdf',
                    ]);
                }),
        ];
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('customer_id')
                ->label('الزبون')
                ->options(fn (): array => Customer::query()
                    ->where('is_general', false)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->live()
                ->required()
                ->columnSpan(1),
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

        return CustomerMovementReportData::make(
            isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            $data['from'] ?? null,
            $data['to'] ?? null,
        );
    }

    public static function urlFor(Customer $customer): string
    {
        return static::getUrl().'?customer_id='.$customer->id;
    }
}
