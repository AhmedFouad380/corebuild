<?php

namespace App\Services\Notifications;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Project;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one way the system notifies people:
 *
 *   Notifier::send(NotificationType::ExpensePendingReview, Recipients::staff()->permission('approve_expenses'),
 *       title: 'مصروف مستني مراجعتك', project: $project, url: $url, actor: $user);
 *
 * Sent after the surrounding transaction commits (a rolled back change notifies nobody), and
 * never fails the caller: an approval goes through even if a notification cannot be written.
 */
class Notifier
{
    public static function send(
        NotificationType $type,
        Recipients $to,
        string $title,
        ?string $body = null,
        ?string $url = null,
        ?Project $project = null,
        User|int|null $actor = null,
        ?NotificationLevel $level = null,
    ): void {
        $actorId = $actor instanceof User ? $actor->getKey() : ($actor ?? auth()->id());

        DB::afterCommit(function () use ($type, $to, $title, $body, $url, $project, $actorId, $level) {
            try {
                $recipients = $to->resolve($project)->reject(fn (User $user) => $user->getKey() === $actorId);

                if ($recipients->isEmpty()) {
                    return;
                }

                $notification = new SystemNotification(
                    type: $type,
                    level: $level ?? $type->level(),
                    title: $title,
                    body: $body,
                    url: $url,
                    projectId: $project?->getKey(),
                    projectName: $project?->name,
                );

                foreach ($recipients as $user) {
                    $user->notifyNow($notification);
                }
            } catch (Throwable $e) {
                Log::warning('Notification not sent', ['type' => $type->value, 'error' => $e->getMessage()]);
                report($e);
            }
        });
    }
}
