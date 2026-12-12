<?php

namespace App\Notifications;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * One notification in the bell (Filament database notifications). The data carries the
 * Filament message plus type, level, project and url, for the notification centre's filters.
 */
class SystemNotification extends Notification
{
    public function __construct(
        public readonly NotificationType $type,
        public readonly NotificationLevel $level,
        public readonly string $title,
        public readonly ?string $body = null,
        public readonly ?string $url = null,
        public readonly ?int $projectId = null,
        public readonly ?string $projectName = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type->value;
    }

    public function toDatabase(object $notifiable): array
    {
        $message = FilamentNotification::make()
            ->title($this->title)
            ->body(collect([$this->projectName ? "المشروع: {$this->projectName}" : null, $this->body])->filter()->join("\n"))
            ->icon($this->type->icon())
            ->iconColor($this->level->getColor())
            ->actions($this->url ? [
                Action::make('open')->label('افتح')->url($this->url)->markAsRead()->button()->size('sm'),
                Action::make('read')->label('تم')->markAsRead()->link()->color('gray'),
            ] : [])
            ->getDatabaseMessage();

        return $message + [
            'type' => $this->type->value,
            'level' => $this->level->value,
            'url' => $this->url,
            'project_id' => $this->projectId,
            'project_name' => $this->projectName,
        ];
    }
}
