<?php

namespace App\Policies;

use App\Models\Ascent;
use App\Models\User;

class AscentPolicy
{
    public function view(User $user, Ascent $ascent): bool
    {
        return (int) $user->id === (int) $ascent->user_id;
    }

    public function update(User $user, Ascent $ascent): bool
    {
        return (int) $user->id === (int) $ascent->user_id;
    }

    public function delete(User $user, Ascent $ascent): bool
    {
        return (int) $user->id === (int) $ascent->user_id;
    }
}
