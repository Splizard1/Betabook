<?php

namespace App\Policies;

use App\Models\Gym;
use App\Models\User;

class GymPolicy
{
    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function update(User $user, Gym $gym): bool
    {
        return $user->role?->name === 'admin' || (int) $gym->owner_id === (int) $user->id;
    }
}
