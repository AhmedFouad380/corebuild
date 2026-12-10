<?php

namespace App\Filament\Resources\CompanyExpenseCategoryResource\Pages;

use App\Filament\Resources\CompanyExpenseCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCompanyExpenseCategory extends EditRecord
{
    protected static string $resource = CompanyExpenseCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
