<?php

namespace App\Filament\Resources\VisaCards\Pages;

use App\Filament\Resources\VisaCards\VisaCardResource;
use App\Models\User;
use App\Models\VisaCard;
use App\Services\VisaCardService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateVisaCard extends CreateRecord
{
    protected static string $resource = VisaCardResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        try {
            return VisaCardService::purchase($data, $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            throw new Halt;
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        $record = $this->getRecord();

        return $record instanceof VisaCard
            ? 'حُفظت البطاقة بالكود '.$record->code
            : 'حُفظت البطاقة';
    }
}
