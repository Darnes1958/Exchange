<?php

namespace App\Filament\Resources\ExternalTransfers\Pages;

use App\Filament\Resources\ExternalTransfers\ExternalTransferResource;
use App\Models\ExternalTransfer;
use App\Models\User;
use App\Services\ExternalTransferService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditExternalTransfer extends EditRecord
{
    protected static string $resource = ExternalTransferResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $user = auth()->user();

        try {
            return ExternalTransferService::update(
                $record instanceof ExternalTransfer ? $record : new ExternalTransfer,
                $data,
                $user instanceof User ? $user : null,
            );
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
