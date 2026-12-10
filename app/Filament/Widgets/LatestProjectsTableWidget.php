<?php

namespace App\Filament\Widgets;

use App\Models\Project;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class LatestProjectsTableWidget extends BaseWidget
{
    protected static ?int $sort = 2;
    protected int | string | array $columnSpan = 'full';
    protected static ?string $heading = 'أحدث المشاريع التنفيذية ونسب الإنجاز الحية';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('view_projects');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Project::query()->visibleTo(auth()->user())->latest()->limit(5)
            )
            ->columns([
                Tables\Columns\TextColumn::make('project_code')
                    ->label('كود المشروع')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('name')
                    ->label('اسم المشروع'),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('العميل'),
                Tables\Columns\TextColumn::make('progress_percentage')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectProgress())
                    ->label('نسبة الإنجاز')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 1) . '%')
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        $state >= 100 => 'success',
                        $state >= 50 => 'info',
                        $state > 0 => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('total_expenses_amount')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                    ->label('المصروفات')
                    ->money('EGP'),
                Tables\Columns\TextColumn::make('total_management_fees')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                    ->label('أتعاب الإشراف')
                    ->money('EGP'),
                Tables\Columns\TextColumn::make('client_balance')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials())
                    ->label('رصيد العهدة')
                    ->money('EGP')
                    ->badge()
                    ->color(fn ($state) => $state >= 0 ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'planned' => 'مخطط',
                        'in_progress' => 'قيد التنفيذ',
                        'completed' => 'مكتمل',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'in_progress' => 'warning',
                        'completed' => 'success',
                        default => 'gray',
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('view_project')
                    ->label('عرض وتفاصيل')
                    ->icon('heroicon-m-arrow-left')
                    ->url(fn (Project $record): string => route('filament.admin.resources.projects.edit', $record)),
            ]);
    }
}
