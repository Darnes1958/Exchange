<?php

namespace App\Filament\Forms;

use App\Models\Country;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

class CountrySelect
{
    public static function make(): Select
    {
        return Select::make('country_id')
            ->label('الدولة')
            ->relationship('country', 'name', fn (Builder $query): Builder => $query->orderBy('sort_order')->orderBy('name'))
            ->getOptionLabelFromRecordUsing(fn (Country $country): string => $country->label())
            ->searchable()
            ->preload()
            ->required()
            ->native(false)
            ->manageOptionForm(fn (): array => [
                TextInput::make('name')
                    ->label('اسم الدولة')
                    ->required()
                    ->maxLength(255),
                TextInput::make('code')
                    ->label('رمز الدولة')
                    ->required()
                    ->length(2)
                    ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper($state))
                    ->live(),
                Placeholder::make('flag_preview')
                    ->label('العلم')
                    ->content(fn (Get $get): string => Country::flagFor((string) $get('code')) ?: '—'),
            ])
            ->createOptionAction(fn (Action $action): Action => $action
                ->label('دولة جديدة')
                ->modalHeading('دولة جديدة')
                ->modalSubmitActionLabel('حفظ'))
            ->editOptionAction(fn (Action $action): Action => $action
                ->label('تعديل الدولة')
                ->modalHeading('تعديل الدولة')
                ->modalSubmitActionLabel('حفظ'));
    }
}
