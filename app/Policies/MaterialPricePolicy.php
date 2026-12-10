<?php

namespace App\Policies;

use App\Enums\MaterialPriceSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The price history is append-only: prices can be recorded and (manual ones) deleted, never
 * edited. Invoice prices follow their invoice.
 */
class MaterialPricePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_materials';

    protected ?string $create = 'manage_materials';

    protected ?string $update = null;

    protected ?string $delete = 'manage_materials';

    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record) && $record->source !== MaterialPriceSource::Invoice;
    }
}
