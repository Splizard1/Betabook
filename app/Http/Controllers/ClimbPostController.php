<?php

namespace App\Http\Controllers;

use App\Models\Climb;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ClimbPostController extends Controller
{
    public function index(Climb $climb): LengthAwarePaginator
    {
        return $climb->posts()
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
