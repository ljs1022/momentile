<?php

namespace App\Notifications;

use App\Models\Post;
use App\Models\User;
use Illuminate\Notifications\Notification;

class PostActivity extends Notification
{
    public const LIKED = 'post_liked';

    public const COMMENTED = 'post_commented';

    public const REPLIED = 'comment_replied';

    public function __construct(
        private readonly string $event,
        private readonly User $actor,
        private readonly Post $post,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'actor_name' => $this->actor->name,
            'post_id' => $this->post->id,
        ];
    }
}
