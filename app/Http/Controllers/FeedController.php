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
                    ->orWhere(fn (Builder $posts) => $posts->atGyms($followedGyms));
            })
            ->forPublicFeed($user)
            ->paginate(20);
    }
}
