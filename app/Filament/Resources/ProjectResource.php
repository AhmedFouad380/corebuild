<?php

namespace App\Filament\Resources;

use App\Enums\ProjectType;
use App\Enums\ServiceScope;
use App\Filament\Resources\ProjectResource\Pages;
use App\Filament\Resources\ProjectResource\RelationManagers\ActivityLogsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\BudgetRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ClientPaymentsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\CraftsmanAssignmentsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\DesignDeliverablesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\DrawingAnalysesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\EstimatesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\MaterialRequestsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\PaymentMilestonesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\PhasesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectItemsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\PurchaseOrdersRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ScheduleRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\SubPhasesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\TakeoffSpacesRelationManager;
use App\Filament\Resources\ProjectResource\Support\ProjectSections;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Services\ProjectAlerts;
use App\Services\ProjectCloneService;
use App\Support\Excel\ExportExcelAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $modelLabel = 'مشروع';

    protected static ?string $pluralModelLabel = 'المشاريع التنفيذية';

    protected static ?string $navigationGroup = 'إدارة المشاريع والتنفيذ';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('معلومات المشروع والعقد')
                    ->schema([
                        Forms\Components\Select::make('contract_id')
                            ->label('العقد المرتبط')
                            ->relationship('contract', 'title')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                if ($contract = Contract::find($state)) {
                                    $set('client_id', $contract->client_id);
                                    $set('management_fee_percentage', $contract->management_fee_percentage);
                                }
                            }),
                        Forms\Components\Select::make('client_id')
                            ->label('العميل')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Forms\Components\TextInput::make('project_code')
                            ->label('كود المشروع')
                            ->default(fn () => 'PRJ-'.date('Y').'-'.rand(100, 999))
                            ->required()
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('name')
                            ->label('اسم / عنوان المشروع')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('project_type')
                            ->label('نوع المشروع')
                            ->options([
                                'finishing' => 'تشطيب وديكور',
                                'construction' => 'بناء ومقاولات عامة',
                                'renovation' => 'ترميم وتجديد',
                                'commercial' => 'تجاري وإداري',
                            ])
                            ->default('finishing')
                            ->required(),
                        Forms\Components\Select::make('service_scope')
                            ->label('نطاق الخدمة')
                            ->options(ServiceScope::class)
                            ->default(ServiceScope::Execution->value)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                // Suggest the template made for this scope, unless one is already picked.
                                // Projects with design get their phases on their own (see CreateProject).
                                $scope = $state instanceof ServiceScope ? $state : ServiceScope::tryFrom((string) $state);
                                if ($scope?->includesDesign()) {
                                    $set('project_template_id', null);

                                    return;
                                }

                                if (blank($get('project_template_id')) && filled($state)) {
                                    $set('project_template_id', ProjectTemplate::query()
                                        ->where('is_active', true)
                                        ->where('service_scope', $state instanceof ServiceScope ? $state->value : $state)
                                        ->value('id'));
                                }
                            }),
                        Forms\Components\TextInput::make('area_m2')
                            ->label('المساحة التقريبية')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('م²')
                            ->helperText('من المعاينة. بتتحسب منها مدة التنفيذ في الجدول المبدئي'),
                        Forms\Components\Select::make('project_template_id')
                            ->label('قالب شجرة المراحل')
                            ->relationship('template', 'name')
                            ->searchable()
                            ->preload()
                            ->visible(fn (Forms\Get $get, string $operation) => $operation !== 'create'
                                || ! ServiceScope::tryFrom((string) ($get('service_scope') instanceof ServiceScope ? $get('service_scope')->value : $get('service_scope')))?->includesDesign())
                            ->helperText('يمكنك اختيار قالب لاستنساخ المراحل والأسئلة تلقائياً لهذا المشروع'),
                        Forms\Components\Placeholder::make('design_phases_note')
                            ->label('المراحل')
                            ->visible(fn (Forms\Get $get, string $operation) => $operation === 'create'
                                && (bool) ServiceScope::tryFrom((string) ($get('service_scope') instanceof ServiceScope ? $get('service_scope')->value : $get('service_scope')))?->includesDesign())
                            ->content('مراحل التصميم (المعاينة، 2D، 3D، 2D الكامل، الحصر والمقايسة) هتتضاف لوحدها. مراحل التنفيذ وبنودها بتتبني من المقايسة لما العميل يوافق عليها.'),
                        Forms\Components\Select::make('project_manager_id')
                            ->label('مدير المشروع / المهندس المشرف')
                            ->relationship('projectManager', 'name')
                            ->searchable()
                            ->preload(),
                        Forms\Components\TextInput::make('management_fee_percentage')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('نسبة أتعاب الإشراف المطبقة (%)')
                            ->numeric()
                            ->suffix('%')
                            ->default(15.00),
                    ])->columns(2),

                Forms\Components\Section::make('📍 تحديد موقع المشروع على الخريطة التفاعلية')
                    ->description('انقر على الخريطة، أو ابحث باسم الحي/المدينة، أو اسحب الدبوس لتحديد إحداثيات الموقع بدقة.')
                    ->schema([
                        Forms\Components\ViewField::make('map_picker')
                            ->view('filament.forms.components.map-picker')
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('location_address')
                            ->label('عنوان الموقع بالتفصيل المكتوب')
                            ->placeholder('أدخل العنوان أو سيتم استخراجه تلقائياً من نقطة الخريطة')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('latitude')
                            ->label('إحداثيات خط العرض (Latitude)')
                            ->numeric()
                            ->reactive(),
                        Forms\Components\TextInput::make('longitude')
                            ->label('إحداثيات خط الطول (Longitude)')
                            ->numeric()
                            ->reactive(),
                    ])->columns(2),

                Forms\Components\Section::make('الجدول الزمني وحالة المشروع')
                    ->schema([
                        Forms\Components\DatePicker::make('start_date')
                            ->label('تاريخ البدء الفعلي'),
                        Forms\Components\DatePicker::make('expected_end_date')
                            ->label('تاريخ التسليم المتوقع'),
                        Forms\Components\Select::make('status')
                            ->label('حالة المشروع')
                            ->options([
                                'planned' => 'مخطط / لم يبدأ',
                                'in_progress' => 'قيد التنفيذ',
                                'on_hold' => 'معلق / متوقف مؤقتاً',
                                'completed' => 'مكتمل ومسلم',
                                'cancelled' => 'ملغي',
                            ])
                            ->default('planned')
                            ->required(),
                    ])->columns(3),

                Forms\Components\Section::make('الملخص المالي ومؤشرات الإنجاز (محسوبة آلياً)')
                    ->schema([
                        Forms\Components\TextInput::make('progress_percentage')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectProgress())
                            ->label('نسبة الإنجاز الكلية للمشروع')
                            ->suffix('%')
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\TextInput::make('total_expenses_amount')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('إجمالي المصروفات الفعلية')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\TextInput::make('total_management_fees')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('إجمالي أتعاب الإشراف المستحقة')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\TextInput::make('total_paid_by_client')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('إجمالي عهدة العميل المسددة')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\TextInput::make('client_balance')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('رصيد العميل المتبقي')
                            ->prefix('ج.م')
                            ->disabled()
                            ->dehydrated(false),
                    ])->columns(5),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with([
                    'client:id,name',
                    'contract:id,pricing_model',
                    'projectManager:id,name',
                    'phases.supervisor:id,name',
                    'phases.subPhases:id,project_phase_id,status,expected_end_date',
                    'approvedEstimate:id,version,cost_total,risk_total',
                ])
                ->withCount([
                    'items',
                    'craftsmanAssignments as active_craftsmen_count' => fn (Builder $query) => $query->where('status', 'active'),
                ]))
            ->contentGrid([
                'default' => 1,
                'md' => 2,
                'xl' => 3,
            ])
            ->paginated([12, 24, 48, 'all'])
            ->defaultPaginationPageOption(12)
            ->defaultSort('created_at', 'desc')
            // The cards link to the project themselves; a row link would wrap them in another <a>.
            ->recordUrl(null)
            // Search box over name / code / client / address (see ListProjects::applySearchToTableQuery).
            ->searchable()
            ->searchPlaceholder('ابحث بالاسم أو الكود أو العميل أو العنوان')
            ->headerActions([
                ExportExcelAction::make()
                    ->filename('المشاريع')
                    ->columns(function () {
                        $money = (bool) auth()->user()?->canSeeProjectFinancials();
                        $statuses = ['planned' => 'مخطط', 'in_progress' => 'قيد التنفيذ', 'on_hold' => 'معلق', 'completed' => 'مكتمل', 'cancelled' => 'ملغي'];

                        return array_filter([
                            'الكود' => 'project_code',
                            'المشروع' => 'name',
                            'العميل' => 'client.name',
                            'مدير المشروع' => 'projectManager.name',
                            'نطاق الخدمة' => 'service_scope',
                            'الحالة' => fn (Project $p) => $statuses[$p->status] ?? $p->status,
                            'البداية' => 'start_date',
                            'النهاية المتوقعة' => 'expected_end_date',
                            'الإنجاز %' => fn (Project $p) => (float) $p->progress_percentage,
                            'المصروفات المعتمدة' => $money ? fn (Project $p) => (float) $p->total_expenses_amount : null,
                            'أتعاب الإشراف' => $money ? fn (Project $p) => (float) $p->total_management_fees : null,
                            'إجمالي على العميل' => $money ? fn (Project $p) => (float) $p->total_cost_to_client : null,
                            'العهدة المسددة' => $money ? fn (Project $p) => (float) $p->total_paid_by_client : null,
                            'رصيد العهدة' => $money ? fn (Project $p) => (float) $p->client_balance : null,
                        ]);
                    })
                    ->totals(['المصروفات المعتمدة', 'أتعاب الإشراف', 'إجمالي على العميل', 'العهدة المسددة', 'رصيد العهدة']),
            ])
            ->columns([
                Tables\Columns\Layout\View::make('filament.resources.projects.project-card'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('حالة المشروع')
                    ->options([
                        'planned' => 'مخطط / لم يبدأ',
                        'in_progress' => 'قيد التنفيذ',
                        'on_hold' => 'معلق / متوقف مؤقتاً',
                        'completed' => 'مكتمل ومسلم',
                        'cancelled' => 'ملغي',
                    ]),
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('العميل')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('project_type')
                    ->label('نوع المشروع')
                    ->options([
                        'finishing' => 'تشطيب وديكور',
                        'construction' => 'بناء ومقاولات',
                        'renovation' => 'ترميم وتجديد',
                        'commercial' => 'تجاري وإداري',
                    ]),
                Tables\Filters\SelectFilter::make('service_scope')
                    ->label('نطاق الخدمة')
                    ->options(ServiceScope::class),
                Tables\Filters\SelectFilter::make('project_manager_id')
                    ->label('مدير المشروع / المشرف')
                    ->relationship('projectManager', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\Filter::make('start_date')
                    ->label('تاريخ البدء')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('start_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('start_date', '<=', $date));
                    }),
                Tables\Filters\Filter::make('expected_end_date')
                    ->label('تاريخ التسليم المتوقع')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('من تاريخ'),
                        Forms\Components\DatePicker::make('until')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('expected_end_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('expected_end_date', '<=', $date));
                    }),
            ], layout: Tables\Enums\FiltersLayout::Modal)
            ->filtersFormColumns(2)
            ->actions([
                Tables\Actions\Action::make('clone_template')
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('clone_templates'))
                    ->label('استنساخ شجرة القالب')
                    ->icon('heroicon-m-document-duplicate')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('استنساخ مراحل وأسئلة القالب للمشروع')
                    ->modalDescription('سيتم نسخ كافة المراحل والمهام وبنك الأسئلة من القالب المحدد إلى هذا المشروع.')
                    ->form([
                        Forms\Components\Select::make('template_id')
                            ->label('اختر القالب')
                            ->options(ProjectTemplate::where('is_active', true)->pluck('name', 'id'))
                            ->required(),
                    ])
                    ->action(function (Project $record, array $data) {
                        $template = ProjectTemplate::findOrFail($data['template_id']);
                        $service = new ProjectCloneService;
                        $service->cloneTemplateToProject($record, $template);
                        $record->update(['project_template_id' => $template->id]);

                        Notification::make()
                            ->title('تم استنساخ الشجرة بنجاح')
                            ->body("تم نسخ مراحل وأسئلة قالب [{$template->name}] إلى المشروع.")
                            ->success()
                            ->send();
                    })
                    ->visible(fn (Project $record) => $record->phases()->count() === 0),
            ]);
    }

    public static function infolist(Form|Infolists\Infolist $infolist): Infolists\Infolist
    {
        $canSeeMoney = fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials();

        // The summary header (ProjectPhasesCardsWidget) shows the headline numbers; this is the detail.
        return $infolist
            ->schema([
                Infolists\Components\Section::make('بيانات المشروع والعقد')
                    ->icon('heroicon-o-document-text')
                    ->schema([
                        Infolists\Components\TextEntry::make('contract.title')
                            ->label('العقد')
                            ->weight('bold')
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('client.name')
                            ->label('العميل')
                            ->weight('bold'),
                        Infolists\Components\TextEntry::make('projectManager.name')
                            ->label('مدير المشروع')
                            ->placeholder('غير محدد'),
                        Infolists\Components\TextEntry::make('project_type')
                            ->label('نوع المشروع')
                            ->badge()
                            ->formatStateUsing(fn (?string $state) => ProjectType::tryFrom((string) $state)?->getLabel() ?? $state),
                        Infolists\Components\TextEntry::make('service_scope')
                            ->label('نطاق الخدمة')
                            ->badge()
                            ->color(fn (?ServiceScope $state) => $state?->getColor() ?? 'gray'),
                        Infolists\Components\TextEntry::make('area_m2')
                            ->label('المساحة التقريبية')
                            ->suffix(' م²')
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('status')
                            ->label('الحالة')
                            ->badge()
                            ->formatStateUsing(fn (?string $state) => static::statusOptions()[$state] ?? $state)
                            ->color(fn (?string $state) => match ($state) {
                                'in_progress' => 'info',
                                'completed' => 'success',
                                'on_hold' => 'warning',
                                'cancelled' => 'danger',
                                default => 'gray',
                            }),
                        Infolists\Components\TextEntry::make('start_date')
                            ->label('تاريخ البدء')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('expected_end_date')
                            ->label('التسليم المتوقع')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('actual_end_date')
                            ->label('التسليم الفعلي')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('notes')
                            ->label('ملاحظات')
                            ->columnSpanFull()
                            ->visible(fn (Project $record) => filled($record->notes)),
                    ])
                    ->columns(4)
                    ->collapsible(),

                Infolists\Components\Section::make('الحسابات')
                    ->icon('heroicon-o-banknotes')
                    ->schema([
                        Infolists\Components\TextEntry::make('contract.pricing_model')
                            ->label('نوع التسعير')
                            ->badge()
                            ->formatStateUsing(fn ($state) => match ($state) {
                                'cost_plus_percent' => 'نسبة إشراف',
                                'fixed_price' => 'سعر مقطوع',
                                default => 'هجين',
                            })
                            ->color('warning'),
                        Infolists\Components\TextEntry::make('management_fee_percentage')
                            ->label('نسبة أتعاب الإشراف')
                            ->suffix('%')
                            ->weight('bold'),
                        Infolists\Components\TextEntry::make('total_expenses_amount')
                            ->label('إجمالي المصروفات بالفواتير')
                            ->money('EGP'),
                        Infolists\Components\TextEntry::make('total_management_fees')
                            ->label('أتعاب الإشراف المستحقة')
                            ->money('EGP')
                            ->color('warning'),
                        Infolists\Components\TextEntry::make('total_paid_by_client')
                            ->label('إجمالي العهدة المسددة')
                            ->money('EGP')
                            ->color('success'),
                        Infolists\Components\TextEntry::make('client_balance')
                            ->label('رصيد العهدة المتبقي')
                            ->money('EGP')
                            ->badge()
                            ->color(fn ($state) => $state >= 0 ? 'success' : 'danger'),
                        Infolists\Components\TextEntry::make('approvedEstimate.cost_total')
                            ->label('التكلفة في المقايسة المعتمدة')
                            ->money('EGP')
                            ->placeholder('مفيش مقايسة معتمدة'),
                        Infolists\Components\TextEntry::make('approvedEstimate.risk_total')
                            ->label('احتياطي المخاطرة')
                            ->money('EGP')
                            ->placeholder('—'),
                    ])
                    ->columns(4)
                    ->collapsible()
                    ->collapsed()
                    ->visible($canSeeMoney),

                Infolists\Components\Section::make('موقع المشروع')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Infolists\Components\TextEntry::make('location_address')
                            ->label('العنوان')
                            ->default('لم يحدد بالتفصيل')
                            ->columnSpan(2),
                        Infolists\Components\TextEntry::make('latitude')
                            ->label('خط العرض')
                            ->default('—'),
                        Infolists\Components\TextEntry::make('longitude')
                            ->label('خط الطول')
                            ->default('—'),
                    ])
                    ->columns(4)
                    ->collapsible()
                    ->collapsed(),
            ]);
    }

    public static function statusOptions(): array
    {
        return [
            'planned' => 'مخطط / لم يبدأ',
            'in_progress' => 'قيد التنفيذ',
            'on_hold' => 'معلق / متوقف مؤقتاً',
            'completed' => 'مكتمل ومسلم',
            'cancelled' => 'ملغي',
        ];
    }

    // Supervisors and workers only see their own projects (Project::scopeVisibleTo).
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getRelations(): array
    {
        return [
            DesignDeliverablesRelationManager::class,
            TakeoffSpacesRelationManager::class,
            DrawingAnalysesRelationManager::class,
            ProjectItemsRelationManager::class,
            EstimatesRelationManager::class,
            ScheduleRelationManager::class,
            BudgetRelationManager::class,
            MaterialRequestsRelationManager::class,
            PurchaseOrdersRelationManager::class,
            CraftsmanAssignmentsRelationManager::class,
            SubPhasesRelationManager::class,
            PhasesRelationManager::class,
            ExpensesRelationManager::class,
            PaymentMilestonesRelationManager::class,
            ClientPaymentsRelationManager::class,
            ActivityLogsRelationManager::class,
        ];
    }

    /**
     * The project's side menu: the overview, then a page per section, each with a count of what
     * waits there. Only on the new pages: the old page and the edit form keep their own layout.
     *
     * @return array<NavigationItem>
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        $onNewPages = ($page instanceof Pages\ViewProjectV2) || ($page instanceof Pages\ProjectSectionPage) || ($page instanceof Pages\ProjectStatement);

        if (! $onNewPages) {
            return [];
        }

        /** @var Project $project */
        $project = $page->getRecord();
        $counts = app(ProjectAlerts::class)->countsBySection(app(ProjectAlerts::class)->for($project, auth()->user()));

        $items = [
            NavigationItem::make('نظرة عامة')
                ->icon('heroicon-o-home')
                ->url(static::getUrl('view', ['record' => $project]))
                ->isActiveWhen(fn (): bool => $page instanceof Pages\ViewProjectV2)
                ->badge(array_sum($counts) ?: null, 'danger'),
        ];

        foreach (ProjectSections::visibleManagers($project) as $key => $managers) {
            $definition = ProjectSections::all()[$key];

            $items[] = NavigationItem::make($definition['label'])
                ->icon($definition['icon'])
                ->url(ProjectSections::url($project, $key))
                ->isActiveWhen(fn (): bool => ($page instanceof Pages\ProjectSectionPage && $page::sectionKey() === $key)
                    || ($key === 'accounts' && $page instanceof Pages\ProjectStatement))
                ->badge(($counts[$key] ?? 0) ?: null, 'danger');
        }

        return $items;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'view' => Pages\ViewProjectV2::route('/{record}'),
            'design' => Pages\ProjectDesign::route('/{record}/design'),
            'takeoff' => Pages\ProjectTakeoff::route('/{record}/takeoff'),
            'execution' => Pages\ProjectExecution::route('/{record}/execution'),
            'phases' => Pages\ProjectPhases::route('/{record}/phases'),
            'supply' => Pages\ProjectSupply::route('/{record}/supply'),
            'accounts' => Pages\ProjectAccounts::route('/{record}/accounts'),
            'activity' => Pages\ProjectActivity::route('/{record}/activity'),
            'view-old' => Pages\ViewProject::route('/{record}/old'),
            'statement' => Pages\ProjectStatement::route('/{record}/statement'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
