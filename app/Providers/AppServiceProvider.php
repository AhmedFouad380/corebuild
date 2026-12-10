<?php

namespace App\Providers;

use App\Exceptions\BusinessRuleException;
use App\Policies\RolePolicy;
use App\Services\TreasuryLedger;
use Filament\Actions\MountableAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Contracts\DrawingAnalyzer::class, \App\Services\Takeoff\ClaudeDrawingAnalyzer::class);
        $this->app->singleton(TreasuryLedger::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // App\Models\* policies are auto-discovered from App\Policies; Spatie's Role is not.
        Gate::policy(Role::class, RolePolicy::class);

        // Every Filament action (create/edit/delete modals, custom table actions, bulk actions)
        // runs inside one database transaction, so a refused treasury posting rolls back the
        // whole operation. Pages are covered by ->databaseTransactions() on the panel.
        MountableAction::configureUsing(fn (MountableAction $action) => $action->databaseTransaction());

        // Show business-rule violations (insufficient balance, locked records, missing approval
        // permission) as a notification instead of an error page. By the time this runs,
        // Filament has already rolled back the transaction.
        on('exception', function ($component, $exception, $stopPropagation) {
            if (! $exception instanceof BusinessRuleException) {
                return;
            }

            Notification::make()
                ->title('تعذر إتمام العملية')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();

            $stopPropagation();
        });
    }
}
