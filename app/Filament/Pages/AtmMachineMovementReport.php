<?php

namespace App\Filament\Pages;

use App\Models\AtmMachine;
use App\Models\User;
use App\Services\AtmMachineMovementReport as AtmMachineMovementReportData;
use App\Services\AtmMachineMovementReportPdf;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class AtmMachineMovementReport extends Page
{
    protected static ?string $navigationLabel = 'تقرير حركة ماكينة';

    protected static ?string $title = 'تقرير حركة ماكينة';

    protected static ?string $slug = 'atm-machine-movement-report';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 8;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected string $view = 'filament.pages.atm-machine-movement-report';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'atm_machine_id' => request()->integer('atm_machine_id') ?: null,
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
                ->disabled(fn (): bool => blank($this->data['atm_machine_id'] ?? null))
                ->action(function () {
                    $user = Auth::user();

                    try {
                        $binary = AtmMachineMovementReportPdf::binary(
                            isset($this->data['atm_machine_id']) ? (int) $this->data['atm_machine_id'] : null,
                            $this->data['from'] ?? null,
                            $this->data['to'] ?? null,
                            $user instanceof User ? $user : null,
                        );
                    } catch (InvalidArgumentException $exception) {
                        Notification::make()
                            ->title($exception->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    $name = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', (string) ($this->report()['machine'] ?? 'ماكينة')) ?: 'ماكينة';

                    return response()->streamDownload(function () use ($binary): void {
                        echo $binary;
                    }, 'حركة-ماكينة-'.$name.'.pdf', [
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
            Select::make('atm_machine_id')
                ->label('الماكينة')
                ->options(function (): array {
                    $user = Auth::user();

                    return AtmMachine::optionsFor(
                        $user instanceof User ? $user : null,
                        activeOnly: false,
                    );
                })
                ->searchable()
                ->preload()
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
        $user = Auth::user();
        $data = $this->data ?? [];

        return AtmMachineMovementReportData::make(
            isset($data['atm_machine_id']) ? (int) $data['atm_machine_id'] : null,
            $data['from'] ?? null,
            $data['to'] ?? null,
            $user instanceof User ? $user : null,
        );
    }
}
