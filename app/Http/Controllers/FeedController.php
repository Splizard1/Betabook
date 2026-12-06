<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $user = $request->user();

        return Post::query()
            ->forFollowing($user)
            ->forPublicFeed($user)
            ->paginate(20);
    }
}
