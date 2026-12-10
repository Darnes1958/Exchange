<?php

namespace App\Filament\Resources\AtmWithdrawals\Pages;

use App\Filament\Resources\AtmWithdrawals\AtmWithdrawalResource;
use App\Models\User;
use App\Services\AtmWithdrawalService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateAtmWithdrawal extends CreateRecord
{
    protected static string $resource = AtmWithdrawalResource::class;

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        try {
            return AtmWithdrawalService::postWithdrawal($data, $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
