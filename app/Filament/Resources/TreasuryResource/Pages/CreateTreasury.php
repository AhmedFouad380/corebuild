<?php

namespace App\Filament\Resources\TreasuryResource\Pages;

use App\Enums\TreasuryTransactionType;
use App\Filament\Resources\TreasuryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTreasury extends CreateRecord
{
    protected static string $resource = TreasuryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
