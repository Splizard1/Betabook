<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class GymPostController extends Controller
{
    public function index(Request $request, Gym $gym): LengthAwarePaginator
    {
        return Post::query()
            ->atGyms([$gym->id])
            ->forPublicFeed($request->user('sanctum'))
            ->paginate(20);
    }
}
