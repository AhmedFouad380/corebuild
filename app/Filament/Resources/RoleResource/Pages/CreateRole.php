<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use Filament\Resources\Pages\CreateRecord;
use Spatie\Permission\Models\Permission;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function afterCreate(): void
    {
        $allPermissions = [];
        $data = $this->form->getRawState();

        foreach ($data as $key => $values) {
            if (str_starts_with($key, 'permissions_group_') && is_array($values)) {
                $allPermissions = array_merge($allPermissions, $values);
            }
        }

        if (!empty($allPermissions)) {
            $this->record->syncPermissions($allPermissions);
        }
    }
}
