<?php

namespace App\Filament\Resources\EmployeeAdvanceResource\Pages;

use App\Filament\Resources\EmployeeAdvanceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployeeAdvance extends CreateRecord
{
    protected static string $resource = EmployeeAdvanceResource::class;

    protected function afterCreate(): void
    {
        $advance = $this->record;
        if (in_array($advance->status, ['approved', 'disbursed'])) {
            $advance->generateInstallments();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
