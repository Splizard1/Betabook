<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PostCommentController extends Controller
{
    public function index(Post $post): LengthAwarePaginator
    {
        return $post->comments()
            ->select(['id', 'post_id', 'user_id', 'body', 'created_at', 'edited_at'])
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
        $comment->edited_at = null;
        $post->comments()->save($comment);

        return response()->json($comment->load('user:id,name'), 201)
            ->header('X-Comments-Count', (string) $post->comments()->count());
    }

    public function update(Request $request, Post $post, Comment $comment): JsonResponse
    {
        Gate::authorize('update', $comment);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $comment->body = $validated['body'];
        if ($comment->isDirty('body')) {
            $comment->edited_at = now();
        }

        $comment->save();

        return response()->json($comment->load('user:id,name'));
    }

    public function destroy(Post $post, Comment $comment): Response
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return response()->noContent()
            ->header('X-Comments-Count', (string) $post->comments()->count());
    }
}
