<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class UserPostController extends Controller
{
    public function index(Request $request, User $user): LengthAwarePaginator
    {
        return $user->posts()
            ->forPublicFeed($request->user('sanctum'))
            ->paginate(20);
    }
}
