<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GymClimbController extends Controller
{
    public function index(Gym $gym): LengthAwarePaginator
    {
        return $gym->climbs()
            ->select(['id', 'gym_id', 'grade', 'grade_system', 'colour', 'retired_at', 'created_at'])
            ->whereNull('retired_at')
            ->withCount('posts')
            ->latest()
            ->latest('id')
            ->paginate(20);
    }
}
