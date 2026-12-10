<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->before(function (Actions\DeleteAction $action) {
                    if ($this->record->name === 'admin') {
                        Notification::make()
                            ->title('غير مسموح بحذف دور المدير العام (Admin)')
                            ->danger()
                            ->send();
                        $action->halt();
                    }
                }),
        ];
    }

    protected function afterSave(): void
    {
        $allPermissions = [];
        $data = $this->form->getRawState();

        foreach ($data as $key => $values) {
            if (str_starts_with($key, 'permissions_group_') && is_array($values)) {
                $allPermissions = array_merge($allPermissions, $values);
            }
        }

        $this->record->syncPermissions($allPermissions);
    }
}
