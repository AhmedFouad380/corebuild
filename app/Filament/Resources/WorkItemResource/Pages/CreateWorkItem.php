<?php

namespace App\Filament\Resources\WorkItemResource\Pages;

use App\Filament\Resources\WorkItemResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWorkItem extends CreateRecord
{
    protected static string $resource = WorkItemResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
