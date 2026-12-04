<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function update(User $user, Comment $comment): bool
    {
        return (int) $user->id === (int) $comment->user_id;
    }

    public function delete(User $user, Comment $comment): bool
    {
        return (int) $user->id === (int) $comment->user_id
            || in_array($user->role?->name, ['moderator', 'admin'], true);
    }
}
