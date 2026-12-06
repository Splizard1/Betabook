<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Services\FollowMemberList;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller for handling gym follow actions.
 */
class GymFollowController extends Controller
{
    public function followers(Gym $gym): Paginator
    {
        return FollowMemberList::paginate($gym->followers());
    }

    public function show(Request $request, Gym $gym): JsonResponse
    {
        $following = $request->user()->followedGyms()->whereKey($gym->id)->exists();

        return $this->statusResponse($gym, $following);
    }

    public function store(Request $request, Gym $gym): JsonResponse
    {
        $follow = $gym->follows()->firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        return $this->statusResponse($gym, true, $follow->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Gym $gym): JsonResponse
    {
        $gym->follows()->where('user_id', $request->user()->id)->delete();

        return $this->statusResponse($gym, false);
    }

    private function statusResponse(Gym $gym, bool $following, int $status = 200): JsonResponse
    {
        $gym->loadCount('followers');

        return response()->json([
            'following' => $following,
            'followers_count' => $gym->followers_count,
        ], $status);
    }
}
