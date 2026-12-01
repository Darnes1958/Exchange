<?php

namespace App\Filament\Forms;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;

class CitySelect
{
    public static function make(): Select
    {
        return Select::make('city_id')
            ->label('المدينة')
            ->relationship('city', 'name', fn ($query) => $query->orderBy('name'))
            ->searchable()
            ->preload()
            ->required()
            ->native(false)
            ->manageOptionForm(fn (): array => [
                TextInput::make('name')
                    ->label('اسم المدينة')
                    ->required()
                    ->maxLength(255),
            ])
            ->createOptionAction(fn (Action $action): Action => $action
                ->label('مدينة جديدة')
                ->modalHeading('مدينة جديدة')
                ->modalSubmitActionLabel('حفظ'))
            ->editOptionAction(fn (Action $action): Action => $action
                ->label('تعديل المدينة')
                ->modalHeading('تعديل المدينة')
                ->modalSubmitActionLabel('حفظ'));
    }
}
