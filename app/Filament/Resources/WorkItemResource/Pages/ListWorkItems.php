<?php

namespace App\Filament\Resources\WorkItemResource\Pages;

use App\Filament\Resources\WorkItemResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListWorkItems extends ListRecords
{
    protected static string $resource = WorkItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
