<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class SocialActivity extends Notification
{
    public function __construct(
        private string $action,
        private User $actor,
        private int $postId,
        private ?int $commentId = null,
    ) {}

    public function sendTo(?User $recipient): void
    {
        if ($recipient && ! $recipient->is($this->actor)) {
            $recipient->notify($this);
        }
    }

    public function via(User $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(User $notifiable): array
    {
        return [
            'action' => $this->action,
            'actor_id' => $this->actor->id,
            'post_id' => $this->postId,
            'comment_id' => $this->commentId,
        ];
    }
}
