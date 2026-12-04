<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListClimbsRequest;
use App\Models\Gym;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GymClimbController extends Controller
{
    public function index(ListClimbsRequest $request, Gym $gym): LengthAwarePaginator
    {
        return $gym->climbs()
            ->select(['id', 'gym_id', 'grade', 'grade_system', 'colour', 'retired_at', 'created_at'])
            ->filtered($request->safe()->except(['gym_id']))
            ->withCount('posts')
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();
    }
}
