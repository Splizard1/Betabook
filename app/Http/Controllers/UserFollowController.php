<?php

namespace App\Http\Controllers;

use App\Models\Follow;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserFollowController extends Controller
{
    public function followers(User $user): Paginator
    {
        return $this->memberList($user->followers());
    }

    public function following(User $user): Paginator
    {
        return $this->memberList($user->following());
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $following = $request->user()->following()->whereKey($user->id)->exists();

        return $this->statusResponse($user, $following);
    }

    public function store(Request $request, User $user): JsonResponse
    {
        $follower = $request->user();

        if ($follower->is($user)) {
            throw ValidationException::withMessages([
                'user' => 'You cannot follow yourself.',
            ]);
        }

        $follow = Follow::query()->firstOrCreate([
            'follower_id' => $follower->id,
            'followed_id' => $user->id,
        ]);

        return $this->statusResponse($user, true, $follow->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        Follow::query()->where([
            'follower_id' => $request->user()->id,
            'followed_id' => $user->id,
        ])->delete();

        return $this->statusResponse($user, false);
    }

    private function memberList(BelongsToMany $members): Paginator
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

    private function statusResponse(User $user, bool $following, int $status = 200): JsonResponse
    {
        $user->loadCount(['followers', 'following']);

        return response()->json([
            'following' => $following,
            'followers_count' => $user->followers_count,
            'following_count' => $user->following_count,
        ], $status);
    }
}
