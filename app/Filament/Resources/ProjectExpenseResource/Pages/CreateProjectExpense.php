<?php

namespace App\Filament\Resources\ProjectExpenseResource\Pages;

use App\Filament\Resources\ProjectExpenseResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateProjectExpense extends CreateRecord
{
    protected static string $resource = ProjectExpenseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id() ?? 1;
        return $data;
    }

    protected function afterCreate(): void
    {
        $this->getRecord()->syncAmountFromItems();
    }
}
