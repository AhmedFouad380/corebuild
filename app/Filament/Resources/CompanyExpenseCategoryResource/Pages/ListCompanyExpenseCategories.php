<?php

namespace App\Filament\Resources\CompanyExpenseCategoryResource\Pages;

use App\Filament\Resources\CompanyExpenseCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCompanyExpenseCategories extends ListRecords
{
    protected static string $resource = CompanyExpenseCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('إضافة تصنيف عام جديد'),
        ];
    }
}
