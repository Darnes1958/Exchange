<?php

namespace App\Filament\Resources\VisaCards\Pages;

use App\Enums\VisaCardStage;
use App\Filament\Resources\VisaCards\VisaCardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVisaCards extends ListRecords
{
    protected static string $resource = VisaCardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('الكل'),
            'filling' => Tab::make('قيد التعبئة')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('stage', [
                    VisaCardStage::New->value,
                    VisaCardStage::Matching->value,
                    VisaCardStage::Reserved->value,
                ])),
            'loaded' => Tab::make('معبأة')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('stage', [
                    VisaCardStage::Deposited->value,
                    VisaCardStage::Loaded->value,
                ])),
            'sold' => Tab::make('مباعة')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('stage', VisaCardStage::Sold->value)),
            'withdrawn' => Tab::make('مسحوبة')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('stage', VisaCardStage::Withdrawn->value)),
        ];
    }
}
