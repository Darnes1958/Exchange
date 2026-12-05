<?php

namespace App\Filament\Resources\CustodyHandovers\Pages;

use App\Enums\CustodyMovement;
use App\Filament\Resources\CustodyHandovers\CustodyHandoverResource;
use App\Models\User;
use App\Services\DailyCustodyService;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateCustodyHandover extends CreateRecord
{
    protected static string $resource = CustodyHandoverResource::class;

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $movement = '';

    public function mount(): void
    {
        $this->authorizeAccess();

        $movement = CustodyMovement::tryFrom((string) request()->query('type'));

        if ($movement === CustodyMovement::Issue && WorkDayGate::blocksOperations()) {
            Notification::make()->title(WorkDayGate::message())->danger()->send();
            $this->redirect(static::getResource()::getUrl('index'));

            return;
        }

        if (! $movement instanceof CustodyMovement) {
            $this->redirect(static::getResource()::getUrl('index'));

            return;
        }

        $this->movement = $movement->value;
        $this->fillForm();
        $this->previousUrl = url()->previous();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->movementLabel();
    }

    public function getBreadcrumb(): string
    {
        return $this->movementLabel();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label($this->movementLabel());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = $this->movement;

        return $data;
    }

    public function movementLabel(): string
    {
        return CustodyMovement::tryFrom($this->movement)?->label() ?? 'عهدة';
    }

    protected function handleRecordCreation(array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        $user = auth()->user();

        try {
            return DailyCustodyService::handOver($data, is_array($lines) ? $lines : [], $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
