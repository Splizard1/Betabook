<?php

namespace App\Policies;

use App\Models\Climb;
use App\Models\Gym;
use App\Models\User;

class ClimbPolicy
{
    public function create(User $user, Gym $gym): bool
    {
        return $user->can('update', $gym);
    }

    public function update(User $user, Climb $climb): bool
    {
        return $user->can('update', $climb->gym);
    }
}
