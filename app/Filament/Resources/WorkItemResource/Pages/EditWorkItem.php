<?php

namespace App\Filament\Resources\WorkItemResource\Pages;

use App\Filament\Resources\WorkItemResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditWorkItem extends EditRecord
{
    protected static string $resource = WorkItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
        ];
    }
}
