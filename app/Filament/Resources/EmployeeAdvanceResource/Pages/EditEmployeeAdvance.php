<?php

namespace App\Filament\Resources\EmployeeAdvanceResource\Pages;

use App\Filament\Resources\EmployeeAdvanceResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditEmployeeAdvance extends EditRecord
{
    protected static string $resource = EmployeeAdvanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $advance = $this->record;
        // If installments count or amount changed and no installments are paid yet, regenerate
        $paidCount = $advance->installments()->whereIn('status', ['deducted_from_payroll', 'paid_manually'])->count();
        if ($paidCount === 0 && in_array($advance->status, ['approved', 'disbursed'])) {
            $advance->generateInstallments();
        } else {
            $advance->recalculateBalance();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
