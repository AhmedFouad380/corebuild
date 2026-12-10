<?php

namespace App\Filament\Client\Resources;

use App\Filament\Client\Resources\ProjectResource\Pages;
use App\Filament\Client\Resources\ProjectResource\RelationManagers;
use App\Filament\Client\Resources\ProjectResource\Widgets\ProjectPhasesWidget;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\SubPhaseSubmission;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The client's own projects, read-only.
 */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $modelLabel = 'مشروع';

    protected static ?string $pluralModelLabel = 'مشاريعي';

    protected static ?string $navigationLabel = 'مشاريعي';

    protected static ?string $recordTitleAttribute = 'name';

    public const STATUSES = [
        'planned' => 'مخطط / لم يبدأ',
        'in_progress' => 'قيد التنفيذ',
        'on_hold' => 'معلق مؤقتاً',
        'completed' => 'مكتمل ومسلّم',
        'cancelled' => 'ملغي',
    ];

    public const STATUS_COLORS = [
        'planned' => 'gray',
        'in_progress' => 'warning',
        'on_hold' => 'danger',
        'completed' => 'success',
        'cancelled' => 'gray',
    ];

    /**
     * Only the projects of the logged-in client. Policies check the same rule again
     * (Project::scopeVisibleTo) for every record.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('client', fn (Builder $client) => $client->where('user_id', auth()->id()));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('المشروع')
                    ->description(fn (Project $record) => $record->project_code)
                    ->weight('bold')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('progress_percentage')
                    ->label('نسبة الإنجاز')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0).'%')
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        $state >= 100 => 'success',
                        $state >= 50 => 'info',
                        $state > 0 => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('expected_end_date')
                    ->label('موعد التسليم المتوقع')
                    ->date('Y-m-d')
                    ->placeholder('غير محدد'),
                Tables\Columns\TextColumn::make('client_balance')
                    ->label('رصيد العهدة')
                    ->money('EGP')
                    ->color(fn ($state) => $state >= 0 ? 'success' : 'danger'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Project $record) => static::getUrl('view', ['record' => $record]))
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('متابعة')
                    ->url(fn (Project $record) => static::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading('لا توجد مشاريع مسجلة باسمك بعد');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make('بيانات المشروع')
                    ->schema([
                        TextEntry::make('project_code')->label('كود المشروع'),
                        TextEntry::make('status')
                            ->label('الحالة')
                            ->badge()
                            ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                            ->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                        TextEntry::make('progress_percentage')
                            ->label('نسبة الإنجاز الكلية')
                            ->formatStateUsing(fn ($state) => number_format((float) $state, 0).'%')
                            ->weight('bold')
                            ->size(TextEntry\TextEntrySize::Large),
                        TextEntry::make('projectManager.name')
                            ->label('مهندس المشروع')
                            ->placeholder('لم يحدد بعد'),
                        TextEntry::make('start_date')->label('تاريخ البدء')->date('Y-m-d')->placeholder('لم يبدأ'),
                        TextEntry::make('expected_end_date')->label('موعد التسليم المتوقع')->date('Y-m-d')->placeholder('غير محدد'),
                        TextEntry::make('actual_end_date')->label('تاريخ التسليم الفعلي')->date('Y-m-d')->placeholder('—'),
                        TextEntry::make('location_address')->label('الموقع')->placeholder('—'),
                    ])
                    ->columns(4),

                Section::make('الملخص المالي')
                    ->description('المصروفات المعتمدة على مشروعك وما سددته من دفعات.')
                    ->schema([
                        TextEntry::make('total_expenses_amount')->label('إجمالي المصروفات الفعلية')->money('EGP'),
                        TextEntry::make('total_management_fees')
                            ->label(fn (Project $record) => 'أتعاب الإشراف ('.number_format((float) $record->management_fee_percentage, 0).'%)')
                            ->money('EGP'),
                        TextEntry::make('total_cost_to_client')->label('إجمالي المستحق')->money('EGP')->weight('bold'),
                        TextEntry::make('total_paid_by_client')->label('إجمالي ما سددته')->money('EGP')->color('success'),
                        TextEntry::make('client_balance')
                            ->label(fn (Project $record) => $record->client_balance >= 0 ? 'رصيد متبقٍ لك' : 'مبلغ مستحق عليك')
                            ->formatStateUsing(fn ($state) => number_format(abs((float) $state), 2).' ج.م')
                            ->badge()
                            ->color(fn ($state) => $state >= 0 ? 'success' : 'danger'),
                    ])
                    ->columns(5),

                Section::make('صور المراحل والفواتير')
                    ->description('صور الفحص والإنجاز وصور فواتير المصروفات، مرتبة حسب المرحلة.')
                    ->schema([
                        ViewEntry::make('gallery')
                            ->hiddenLabel()
                            ->view('filament.client.project-gallery'),
                    ])
                    ->collapsible(),
            ]);
    }

    /**
     * Every photo of a project the client may see, grouped by phase (in phase order):
     *  - inspection / progress photos of approved submissions only;
     *  - invoice images of approved expenses, under the expense's phase (or its
     *    sub-phase's phase). Expenses without a phase go to a final "general" group.
     *
     * @return list<array{title: string, submissions: Collection, invoices: Collection}>
     */
    public static function galleryFor(Project $project): array
    {
        $submissions = SubPhaseSubmission::query()
            ->where('review_status', 'approved')
            ->whereHas('subPhase.phase', fn (Builder $phase) => $phase->where('project_id', $project->id))
            ->with(['subPhase.phase', 'answers.question', 'attachments'])
            ->latest()
            ->get()
            ->filter(fn (SubPhaseSubmission $s) => $s->attachments->isNotEmpty()
                || $s->answers->contains(fn ($answer) => filled($answer->attachment_path))
                || filled($s->notes));

        $invoices = $project->expenses()
            ->where('status', 'approved')
            ->whereNotNull('invoice_receipt_file')
            ->where('invoice_receipt_file', '!=', '')
            ->with('subPhase')
            ->orderByDesc('expense_date')
            ->get();

        $phaseOf = fn (ProjectExpense $expense) => $expense->project_phase_id ?? $expense->subPhase?->project_phase_id;

        $groups = [];
        foreach ($project->phases()->orderBy('order_index')->get() as $phase) {
            $phaseSubmissions = $submissions->filter(fn ($s) => $s->subPhase?->project_phase_id === $phase->id)->values();
            $phaseInvoices = $invoices->filter(fn ($e) => $phaseOf($e) === $phase->id)->values();

            if ($phaseSubmissions->isNotEmpty() || $phaseInvoices->isNotEmpty()) {
                $groups[] = ['title' => $phase->name, 'submissions' => $phaseSubmissions, 'invoices' => $phaseInvoices];
            }
        }

        $general = $invoices->filter(fn ($e) => $phaseOf($e) === null)->values();
        if ($general->isNotEmpty()) {
            $groups[] = ['title' => 'فواتير عامة للمشروع', 'submissions' => collect(), 'invoices' => $general];
        }

        return $groups;
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\DesignDeliverablesRelationManager::class,
            RelationManagers\ExpensesRelationManager::class,
            RelationManagers\PaymentsRelationManager::class,
            RelationManagers\PaymentMilestonesRelationManager::class,
        ];
    }

    public static function getWidgets(): array
    {
        return [
            ProjectPhasesWidget::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'view' => Pages\ViewProject::route('/{record}'),
        ];
    }
}
