<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectResource\Pages;
use App\Filament\Resources\ProjectResource\RelationManagers\ActivityLogsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ClientPaymentsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ExpensesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\PhasesRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\ProjectItemsRelationManager;
use App\Filament\Resources\ProjectResource\RelationManagers\SubPhasesRelationManager;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Services\ProjectCloneService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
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
                            ->default(fn () => 'PRJ-' . date('Y') . '-' . rand(100, 999))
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
                        Forms\Components\Select::make('project_template_id')
                            ->label('قالب شجرة المراحل')
                            ->relationship('template', 'name')
                            ->searchable()
                            ->preload()
                            ->helperText('يمكنك اختيار قالب لاستنساخ المراحل والأسئلة تلقائياً لهذا المشروع'),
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
            ->contentGrid([
                'default' => 1,
                'md' => 2,
                'xl' => 2,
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
                        $service = new ProjectCloneService();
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

    public static function infolist(Forms\Form|\Filament\Infolists\Infolist $infolist): \Filament\Infolists\Infolist
    {
        return $infolist
            ->schema([
                \Filament\Infolists\Components\Section::make('البيانات التعاقدية والمالية للمشروع')
                    ->schema([
                        \Filament\Infolists\Components\TextEntry::make('contract.title')
                            ->label('العقد المرتبط')
                            ->weight('bold'),
                        \Filament\Infolists\Components\TextEntry::make('client.name')
                            ->label('العميل')
                            ->weight('bold'),
                        \Filament\Infolists\Components\TextEntry::make('contract.pricing_model')
                            ->label('نوع التسعير')
                            ->badge()
                            ->formatStateUsing(fn ($state) => match ($state) {
                                'cost_plus_percent' => 'نسبة إشراف',
                                'fixed_price' => 'سعر مقطوع',
                                default => 'هجين',
                            })
                            ->color('warning'),
                        \Filament\Infolists\Components\TextEntry::make('management_fee_percentage')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('نسبة أتعاب الإشراف')
                            ->suffix('%')
                            ->weight('bold'),
                        \Filament\Infolists\Components\TextEntry::make('total_expenses_amount')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('إجمالي المصروفات بالفواتير')
                            ->money('EGP'),
                        \Filament\Infolists\Components\TextEntry::make('total_management_fees')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('أتعاب الإشراف المستحقة')
                            ->money('EGP')
                            ->color('warning'),
                        \Filament\Infolists\Components\TextEntry::make('total_paid_by_client')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('إجمالي العهدة المسددة')
                            ->money('EGP')
                            ->color('success'),
                        \Filament\Infolists\Components\TextEntry::make('client_balance')
                            ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                            ->label('رصيد العهدة المتبقي')
                            ->money('EGP')
                            ->badge()
                            ->color(fn ($state) => $state >= 0 ? 'success' : 'danger'),
                    ])->columns(4),

                \Filament\Infolists\Components\Section::make('📍 موقع المشروع الجغرافي')
                    ->schema([
                        \Filament\Infolists\Components\TextEntry::make('location_address')
                            ->label('العنوان المكتوب')
                            ->default('لم يحدد بالتفصيل')
                            ->columnSpan(2),
                        \Filament\Infolists\Components\TextEntry::make('latitude')
                            ->label('خط العرض (Lat)')
                            ->default('—'),
                        \Filament\Infolists\Components\TextEntry::make('longitude')
                            ->label('خط الطول (Lng)')
                            ->default('—'),
                        \Filament\Infolists\Components\Actions::make([
                            \Filament\Infolists\Components\Actions\Action::make('open_google_maps')
                                ->label('🗺️ فتح الموقع المباشر في خرائط Google')
                                ->icon('heroicon-m-map-pin')
                                ->color('info')
                                ->url(fn (Project $record) => ($record->latitude && $record->longitude) ? "https://www.google.com/maps?q={$record->latitude},{$record->longitude}" : null, shouldOpenInNewTab: true)
                                ->visible(fn (Project $record) => filled($record->latitude) && filled($record->longitude)),
                        ])->columnSpanFull(),
                    ])->columns(4)->collapsible(),
            ]);
    }

    // Supervisors and workers only see their own projects (Project::scopeVisibleTo).
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function getRelations(): array
    {
        return [
            ProjectItemsRelationManager::class,
            SubPhasesRelationManager::class,
            PhasesRelationManager::class,
            ExpensesRelationManager::class,
            ClientPaymentsRelationManager::class,
            ActivityLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'view' => Pages\ViewProject::route('/{record}'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
