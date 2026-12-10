<?php

namespace App\Filament\Resources\MaterialResource\Pages;

use App\Filament\Resources\MaterialResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMaterial extends EditRecord
{
    protected static string $resource = MaterialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MaterialResource::recordPriceAction(Actions\Action::make('record_price')),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
        ];
    }
}
