<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $user = $request->user();
        $followedUsers = $user->following()->select('users.id')->toBase();
        $followedGyms = $user->followedGyms()->select('gyms.id')->toBase();

        return Post::query()
            ->where(function (Builder $query) use ($user, $followedUsers, $followedGyms): void {
                $query->where('user_id', $user->id)
                    ->orWhereIn('user_id', $followedUsers)
                    ->orWhereHas('climb', fn (Builder $climbs) => $climbs->whereIn('gym_id', $followedGyms));
            })
            ->select(['id', 'user_id', 'climb_id', 'body', 'created_at'])
            ->with([
                'user:id,name',
                'climb:id,gym_id,grade,grade_system,colour,retired_at',
                'media',
            ])
            ->withCount(['likes', 'comments'])
            ->withLikedByMe($user)
            ->latest()
            ->latest('id')
            ->paginate(20);
    }
}
