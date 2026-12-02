<?php

namespace App\Filament\Resources\Vouchers\Pages;

use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\Voucher;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditVoucher extends EditRecord
{
    protected static string $resource = VoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(function (Voucher $record, DeleteAction $action): ?bool {
                    try {
                        return $record->delete();
                    } catch (ValidationException $exception) {
                        $action->failureNotificationTitle(
                            (string) collect($exception->errors())->flatten()->first(),
                        );

                        return false;
                    }
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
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
