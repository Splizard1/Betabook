<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// This service class is used to paginate the followers and following of a user or gym.  Used in the UserFollowController and GymFollowController.

class FollowMemberList
{
    public static function paginate(BelongsToMany $members): Paginator
    {
        return $members
            ->with('profile:id,user_id,profile_picture_path')
            ->orderByPivotDesc('id')
            ->simplePaginate(20, ['users.id', 'users.name'])
            ->through(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'profile_picture_url' => $member->profile?->profile_picture_url,
            ]);
    }
}
