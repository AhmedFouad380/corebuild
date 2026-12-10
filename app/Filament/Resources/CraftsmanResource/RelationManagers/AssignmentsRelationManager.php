<?php

namespace App\Filament\Resources\CraftsmanResource\RelationManagers;

use App\Enums\CraftsmanAssignmentStatus;
use App\Filament\Resources\ProjectResource;
use App\Models\CraftsmanAssignment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The craftsman's calendar across projects: where he is booked, when, and whether he is late.
 * Bookings are managed from each project's "الصنايعية والمدد" tab.
 */
class AssignmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'assignments';

    protected static ?string $title = 'جدول شغله على المشاريع';

    protected static ?string $icon = 'heroicon-o-calendar-days';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view_craftsman_assignments');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->visibleTo(auth()->user())->with(['project', 'phase']))
            ->columns([
                Tables\Columns\TextColumn::make('project.name')
                    ->label('المشروع')
                    ->weight('bold')
                    ->url(fn (CraftsmanAssignment $record) => ProjectResource::getUrl('view', ['record' => $record->project_id]))
                    ->description(fn (CraftsmanAssignment $record) => $record->phase?->name),
                Tables\Columns\TextColumn::make('scope')
                    ->label('الشغل')
                    ->wrap()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('start_date')
                    ->label('من')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('end_date')
                    ->label('إلى')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('duration_days')
                    ->label('المدة')
                    ->suffix(' يوم'),
                Tables\Columns\TextColumn::make('timing')
                    ->label('الموقف')
                    ->state(fn (CraftsmanAssignment $record) => $record->timingLabel())
                    ->badge()
                    ->color(fn (CraftsmanAssignment $record) => $record->isLate() ? 'danger' : ($record->status === CraftsmanAssignmentStatus::Completed ? 'success' : 'gray')),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge(),
                Tables\Columns\TextColumn::make('agreed_amount')
                    ->label('المتفق عليه')
                    ->money('EGP')
                    ->placeholder('—')
                    ->visible(fn (): bool => (bool) auth()->user()?->canSeeProjectFinancials()),
            ])
            ->defaultSort('start_date', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(CraftsmanAssignmentStatus::class),
            ])
            ->emptyStateHeading('مش مربوط بأي مشروع لسه');
    }
}
