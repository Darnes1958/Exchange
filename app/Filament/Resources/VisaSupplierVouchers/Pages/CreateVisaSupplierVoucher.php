<?php

namespace App\Filament\Resources\VisaSupplierVouchers\Pages;

use App\Filament\Resources\VisaSupplierVouchers\VisaSupplierVoucherResource;
use App\Models\User;
use App\Services\VisaSupplierVoucherService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreateVisaSupplierVoucher extends CreateRecord
{
    protected static string $resource = VisaSupplierVoucherResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $user = Auth::user();

            return VisaSupplierVoucherService::post($data, $user instanceof User ? $user : null);
        } catch (ValidationException $exception) {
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
}
