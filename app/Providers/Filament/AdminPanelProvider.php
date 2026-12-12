<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\ProjectResource;
use App\Filament\Widgets\ExpensesByCategoryChartWidget;
use App\Filament\Widgets\LatestProjectsTableWidget;
use App\Filament\Widgets\MonthlyFinancialChartWidget;
use App\Filament\Widgets\ProjectProgressComparisonWidget;
use App\Filament\Widgets\StatsOverviewWidget;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->databaseTransactions()
            ->profile(EditProfile::class, isSimple: false)
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('filament.hooks.topbar-now'))
            ->renderHook(
                PanelsRenderHook::PAGE_SUB_NAVIGATION_SIDEBAR_BEFORE,
                fn () => view('filament.hooks.project-subnav-toggle'),
                scopes: ProjectResource::class,
            )
            ->brandName('إتقان | Etqan')
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->colors([
                'primary' => Color::Amber,
                'gray' => Color::Slate,
                'info' => Color::Blue,
                'success' => Color::Emerald,
                'warning' => Color::Orange,
                'danger' => Color::Rose,
            ])
            ->font('Cairo')
            ->navigationGroups([
                'إدارة المشاريع والتنفيذ',
                'الخامات والتوريد',
                'التقارير والإحصائيات',
                'الإدارة المالية والمصروفات',
                'مالية الشركة والمصروفات العامة',
                'شؤون الموظفين والرواتب',
                'العملاء والعقود',
                'الإعدادات والقوالب',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                StatsOverviewWidget::class,
                MonthlyFinancialChartWidget::class,
                ExpensesByCategoryChartWidget::class,
                ProjectProgressComparisonWidget::class,
                LatestProjectsTableWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
