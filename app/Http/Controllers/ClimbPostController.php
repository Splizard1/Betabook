<?php

namespace App\Http\Controllers;

use App\Models\Climb;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class ClimbPostController extends Controller
{
    public function index(Request $request, Climb $climb): LengthAwarePaginator
    {
        $sort = $request->query('sort') === 'newest' ? 'newest' : 'most-liked';
        $posts = $climb->posts()->forPublicFeed($request->user('sanctum'));

        if ($sort === 'most-liked') {
            $posts->reorder()->orderByDesc('likes_count')->latest()->latest('id');
        }

        return $posts->paginate(20)->appends(['sort' => $sort]);
    }
}
