<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class FollowActivity extends Notification
{
    public const FOLLOWED = 'followed';

    public const REQUESTED = 'follow_requested';

    public const ACCEPTED = 'follow_accepted';

    public const ACCOUNT_PUBLIC = 'follow_activated';

    public function __construct(private readonly string $event, private readonly User $actor) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'actor_id' => $this->actor->id,
            'actor_name' => $this->actor->name,
        ];
    }
}
