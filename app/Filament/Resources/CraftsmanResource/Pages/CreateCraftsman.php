<?php

namespace App\Filament\Resources\CraftsmanResource\Pages;

use App\Filament\Resources\CraftsmanResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCraftsman extends CreateRecord
{
    protected static string $resource = CraftsmanResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
