<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Resources\Vouchers\VoucherResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateVoucher extends CreateRecord
{
    protected static string $resource = VoucherResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return parent::handleRecordCreation($data);
        } catch (ValidationException $exception) {
            $this->reportVoucherError($exception);
        }
    }

    private function reportVoucherError(ValidationException $exception): never
    {
        $message = (string) collect($exception->errors())->flatten()->first();

        Notification::make()
            ->title($message)
            ->danger()
            ->persistent()
            ->send();

        $this->addError('data.amount', $message);

        throw (new Halt)->rollBackDatabaseTransaction();
    }
}
