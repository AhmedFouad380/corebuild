<?php

namespace App\Models\Concerns;

use App\Exceptions\BusinessRuleException;

/**
 * Some status changes carry money or approval (approving an expense, disbursing an advance,
 * paying a payroll). This makes sure the logged-in user holds the matching permission,
 * whatever form or action the change comes from.
 *
 * Changes made without a logged-in user (seeders, console commands) are not checked.
 */
trait GuardsStatusPermissions
{
    /**
     * @return array<string, string> status => required permission
     */
    abstract protected static function statusPermissions(): array;

    public static function bootGuardsStatusPermissions(): void
    {
        static::saving(function ($model) {
            if (! $model->isDirty('status')) {
                return;
            }

            $permission = static::statusPermissions()[$model->status] ?? null;
            $user = auth()->user();

            if ($permission && $user && ! $user->can($permission)) {
                throw BusinessRuleException::unauthorizedStatus(static::statusLabel((string) $model->status));
            }
        });
    }

    public static function userCanSetStatus(string $status): bool
    {
        $permission = static::statusPermissions()[$status] ?? null;

        return $permission === null || (bool) auth()->user()?->can($permission);
    }

    protected static function statusLabel(string $status): string
    {
        return [
            'approved' => 'معتمد',
            'disbursed' => 'مصروفة',
            'paid' => 'تم الصرف',
            'paid_manually' => 'مسدد نقداً',
        ][$status] ?? $status;
    }
}
