<?php

namespace App\Filament\Resources\CompanyExpenseCategoryResource\Pages;

use App\Filament\Resources\CompanyExpenseCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCompanyExpenseCategory extends CreateRecord
{
    protected static string $resource = CompanyExpenseCategoryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
