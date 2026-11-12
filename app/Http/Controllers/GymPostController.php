<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class GymPostController extends Controller
{
    public function index(Gym $gym): LengthAwarePaginator
    {
        return Post::query()
            ->whereHas('climb', fn (Builder $query) => $query->where('gym_id', $gym->id))
            ->select(['id', 'user_id', 'climb_id', 'body', 'created_at'])
            ->with([
                'user:id,name',
                'climb:id,gym_id,grade,grade_system,colour,retired_at',
                'media',
            ])
            ->withCount(['likes', 'comments'])
            ->latest()
            ->latest('id')
            ->paginate(20);
    }
}
