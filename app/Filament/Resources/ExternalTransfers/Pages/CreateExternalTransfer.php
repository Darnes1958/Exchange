<?php

namespace App\Filament\Resources\ExternalTransfers\Pages;

use App\Filament\Resources\ExternalTransfers\ExternalTransferResource;
use App\Models\User;
use App\Services\ExternalTransferService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateExternalTransfer extends CreateRecord
{
    protected static string $resource = ExternalTransferResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        try {
            return ExternalTransferService::post($data, $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
