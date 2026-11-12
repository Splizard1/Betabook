<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class UserPostController extends Controller
{
    public function index(User $user): LengthAwarePaginator
    {
        return $user->posts()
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
