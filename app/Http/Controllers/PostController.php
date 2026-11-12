<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PostController extends Controller
{
    public function index(): LengthAwarePaginator
    {
        return Post::query()
            ->select(['id', 'user_id', 'body', 'created_at'])
            ->with('user:id,name')
            ->latest()
            ->latest('id')
            ->paginate(20);
    }
}
