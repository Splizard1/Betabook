<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostCommentController extends Controller
{
    public function index(Post $post): LengthAwarePaginator
    {
        return $post->comments()
            ->select(['id', 'post_id', 'user_id', 'body', 'created_at'])
            ->with('user:id,name')
            ->oldest()
            ->oldest('id')
            ->paginate(20);
    }

    public function store(Request $request, Post $post): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $comment = new Comment;
        $comment->body = $validated['body'];
        $comment->user_id = $request->user()->id;
        $post->comments()->save($comment);

        return response()->json($comment->load('user:id,name'), 201);
    }
}
