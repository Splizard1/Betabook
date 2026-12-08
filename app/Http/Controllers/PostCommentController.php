<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PostCommentController extends Controller
{
    public function index(Request $request, Post $post): LengthAwarePaginator
    {
        return $post->comments()
            ->select(['id', 'post_id', 'user_id', 'parent_id', 'body', 'created_at', 'edited_at'])
            ->with('user:id,name')
            ->withCount('likes')
            ->withLikedByMe($request->user('sanctum'))
            ->oldest()
            ->oldest('id')
            ->paginate(20);
    }

    public function store(Request $request, Post $post): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $comment = DB::transaction(function () use ($post, $request, $validated): Comment {
            $parentId = $validated['parent_id'] ?? null;

            // A comment can only be a reply to a top-level comment on the same post.
            if ($parentId !== null && !$post->comments()->whereNull('parent_id')->lockForUpdate()->find($parentId)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Choose an available top-level comment on this post.',
                ]);
            }

            $comment = new Comment;
            $comment->body = $validated['body'];
            $comment->user_id = $request->user()->id;
            $comment->parent_id = $parentId;
            $comment->edited_at = null;
            $post->comments()->save($comment);

            return $comment;
        });

        return response()->json($comment->load('user:id,name')->loadCount('likes')->loadLikedByMe($request->user()), 201)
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

        return response()->json($comment->load('user:id,name')->loadCount('likes')->loadLikedByMe($request->user()));
    }

    public function destroy(Post $post, Comment $comment): Response
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return response()->noContent()
            ->header('X-Comments-Count', (string) $post->comments()->count());
    }
}
