<?php

namespace App\Filament\Pages;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Project;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Every notification of the signed-in user (the bell shows the latest ones): filters by type,
 * level, project and read state, and a link to where each one is acted on.
 */
class NotificationCenter extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'مركز الإشعارات';

    protected static ?string $title = 'مركز الإشعارات';

    protected static ?string $slug = 'notifications';

    protected static ?int $navigationSort = -1;

    protected static string $view = 'filament.pages.notification-center';

    public static function getNavigationBadge(): ?string
    {
        $count = auth()->user()?->unreadNotifications()->count() ?? 0;

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => DatabaseNotification::query()
                ->whereMorphedTo('notifiable', auth()->user())
                ->where('data->format', 'filament'))
            ->defaultSort('created_at', 'desc')
            ->poll('30s')
            ->recordClasses(fn (DatabaseNotification $record) => $record->read_at ? 'opacity-60' : null)
            ->columns([
                Tables\Columns\IconColumn::make('level')
                    ->label('')
                    ->getStateUsing(fn (DatabaseNotification $record) => NotificationLevel::tryFrom($record->data['level'] ?? '') ?? NotificationLevel::Info)
                    ->icon(fn (NotificationLevel $state) => $state->getIcon())
                    ->color(fn (NotificationLevel $state) => $state->getColor())
                    ->tooltip(fn (NotificationLevel $state) => $state->getLabel())
                    ->grow(false),
                Tables\Columns\TextColumn::make('title')
                    ->label('الإشعار')
                    ->getStateUsing(fn (DatabaseNotification $record) => $record->data['title'] ?? '—')
                    ->weight(fn (DatabaseNotification $record) => $record->read_at ? 'normal' : 'bold')
                    ->description(fn (DatabaseNotification $record) => $this->detailsLine($record))
                    ->wrap(),
                Tables\Columns\TextColumn::make('type')
                    ->label('النوع')
                    ->formatStateUsing(fn (string $state) => NotificationType::tryFrom($state)?->getLabel() ?? $state)
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('الوقت')
                    ->since()
                    ->dateTimeTooltip('d/m/Y h:i A')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('read')
                    ->label('الحالة')
                    ->placeholder('الكل')
                    ->trueLabel('مقروء')
                    ->falseLabel('مش مقروء')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('read_at'),
                        false: fn (Builder $query) => $query->whereNull('read_at'),
                    ),
                Tables\Filters\SelectFilter::make('type')
                    ->label('النوع')
                    ->options(NotificationType::grouped())
                    ->multiple(),
                Tables\Filters\SelectFilter::make('level')
                    ->label('الأهمية')
                    ->options(collect(NotificationLevel::cases())->mapWithKeys(fn (NotificationLevel $level) => [$level->value => $level->getLabel()])->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value']) ? $query->where('data->level', $data['value']) : $query),
                Tables\Filters\SelectFilter::make('project')
                    ->label('المشروع')
                    ->options(fn () => $this->projectOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => filled($data['value']) ? $query->where('data->project_id', (int) $data['value']) : $query),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label('افتح')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->button()
                    ->size('sm')
                    ->visible(fn (DatabaseNotification $record) => filled($record->data['url'] ?? null))
                    ->action(function (DatabaseNotification $record) {
                        $record->markAsRead();
                        $this->redirect($record->data['url']);
                    }),
                Tables\Actions\Action::make('toggle_read')
                    ->label(fn (DatabaseNotification $record) => $record->read_at ? 'مش مقروء' : 'مقروء')
                    ->icon(fn (DatabaseNotification $record) => $record->read_at ? 'heroicon-m-envelope' : 'heroicon-m-envelope-open')
                    ->color('gray')
                    ->iconButton()
                    ->action(fn (DatabaseNotification $record) => $record->read_at ? $record->markAsUnread() : $record->markAsRead()),
            ])
            ->recordAction('open')
            ->headerActions([
                Tables\Actions\Action::make('read_all')
                    ->label('تعليم الكل كمقروء')
                    ->icon('heroicon-m-check')
                    ->color('gray')
                    ->visible(fn () => auth()->user()->unreadNotifications()->exists())
                    ->action(function () {
                        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
                        Notification::make()->title('اتعلّم الكل كمقروء')->success()->send();
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('mark_read')
                    ->label('تعليم كمقروء')
                    ->icon('heroicon-m-envelope-open')
                    ->action(fn (Collection $records) => $records->each->markAsRead())
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make()->label('مسح'),
            ])
            ->emptyStateIcon('heroicon-o-bell-slash')
            ->emptyStateHeading('مفيش إشعارات')
            ->emptyStateDescription('أول ما حاجة تخصّك تحصل هتلاقيها هنا وفي الجرس اللي فوق.');
    }

    private function detailsLine(DatabaseNotification $record): ?string
    {
        $body = (string) ($record->data['body'] ?? '');

        return filled($body) ? str($body)->replace("\n", ' · ')->limit(220)->toString() : null;
    }

    /** @return array<int, string> projects the user has notifications about */
    private function projectOptions(): array
    {
        $ids = auth()->user()->notifications()->pluck('data')
            ->map(fn ($data) => is_array($data) ? ($data['project_id'] ?? null) : null)
            ->filter()
            ->unique()
            ->all();

        return Project::whereKey($ids)->orderBy('name')->pluck('name', 'id')->all();
    }
}
