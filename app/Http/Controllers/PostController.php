<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index(): LengthAwarePaginator
    {
        return Post::query()
            ->select(['id', 'user_id', 'body', 'created_at'])
            ->with('user:id,name')
            ->withCount(['likes', 'comments'])
            ->latest()
            ->latest('id')
            ->paginate(20);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $post = new Post;
        $post->body = $validated['body'];
        $post->user_id = $request->user()->id;
        $post->save();

        return response()->json($post->load('user:id,name')->loadCount(['likes', 'comments']), 201);
    }
}
