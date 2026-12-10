<?php

namespace App\Filament\Client\Resources\ProjectResource\RelationManagers;

use App\Enums\DeliverableStatus;
use App\Models\DesignDeliverable;
use App\Services\DesignDeliverableService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The client reviews the design deliverables sent to them: approve, or ask for changes. */
class DesignDeliverablesRelationManager extends RelationManager
{
    protected static string $relationship = 'designDeliverables';

    protected static ?string $title = 'التصميمات';

    protected static ?string $modelLabel = 'تصميم';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord, $pageClass) && $ownerRecord->designDeliverables()->exists();
    }

    public function table(Table $table): Table
    {
        $decide = fn (DesignDeliverable $record, bool $approve, ?string $comment) => app(DesignDeliverableService::class)
            ->decide($record, $approve, $comment, auth()->user(), request()->ip());
        $mine = fn (DesignDeliverable $record): bool => $record->isClientOf(auth()->user());

        return $table
            // Only what was sent to the client.
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['subPhase', 'latestVersion'])
                ->whereHas('versions', fn (Builder $q) => $q->whereNotNull('sent_at')))
            ->defaultGroup(Tables\Grouping\Group::make('subPhase.name')->label('المرحلة'))
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('التصميم')->weight('bold')
                    ->description(fn (DesignDeliverable $record) => $record->staff_note),
                Tables\Columns\TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (DeliverableStatus $state) => $state === DeliverableStatus::WithClient ? 'مستني رأيك' : $state->getLabel()),
                Tables\Columns\TextColumn::make('revisions')
                    ->label('التعديلات')
                    ->getStateUsing(fn (DesignDeliverable $record) => $record->revisionsLabel()),
            ])
            ->actions([
                Tables\Actions\Action::make('view')
                    ->label('عرض')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (DesignDeliverable $record) => $record->title)
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn (DesignDeliverable $record) => view('filament.design.deliverable-versions', [
                        'deliverable' => $record->load('versions.decider'),
                        'onlySent' => true,
                    ])),
                Tables\Actions\Action::make('approve')
                    ->label('موافق')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('موافقتك بتعتمد التصميم ده، والمرحلة بتكمل لما كل تصميماتها تتعتمد.')
                    ->visible(fn (DesignDeliverable $record) => $record->status === DeliverableStatus::WithClient && $mine($record))
                    ->action(function (DesignDeliverable $record) use ($decide) {
                        $decide($record, true, null);
                        Notification::make()->title('شكراً، اتسجلت موافقتك')->success()->send();
                    }),
                Tables\Actions\Action::make('request_changes')
                    ->label('طلب تعديل')
                    ->icon('heroicon-o-pencil')
                    ->color('warning')
                    ->visible(fn (DesignDeliverable $record) => $record->status === DeliverableStatus::WithClient && $mine($record))
                    ->modalDescription(fn (DesignDeliverable $record) => match ($record->revisionsLeft()) {
                        null => 'اكتب التعديلات اللي محتاجها.',
                        0 => 'خلصت التعديلات المجانية للتصميم ده، فالتعديل ده هيتراجع من الإدارة الأول.',
                        default => "باقي لك {$record->revisionsLeft()} تعديل مجاني على التصميم ده.",
                    })
                    ->form([Forms\Components\Textarea::make('comment')->label('التعديلات المطلوبة')->required()->rows(4)])
                    ->action(function (DesignDeliverable $record, array $data) use ($decide) {
                        $decide($record, false, $data['comment']);
                        Notification::make()->title('اتبعت طلب التعديل')->success()->send();
                    }),
            ])
            ->emptyStateHeading('مفيش تصميمات اتبعتت لسه');
    }
}
