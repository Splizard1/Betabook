<?php

namespace App\Policies;

use App\Models\User;

class GymRequestPolicy
{
    public function review(User $user): bool
    {
        return in_array($user->role?->name, ['moderator', 'admin'], true);
    }
}
