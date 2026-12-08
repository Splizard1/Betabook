<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Notifications\SocialActivity;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PostCommentController extends Controller
{
    public function index(Request $request, Post $post): LengthAwarePaginator|JsonResponse
    {
        $query = $post->comments()
            ->select(['id', 'post_id', 'user_id', 'parent_id', 'body', 'created_at', 'edited_at'])
            ->with('user:id,name')
            ->withCount('likes')
            ->withLikedByMe($request->user('sanctum'));

        $comments = (clone $query)
            ->oldest()
            ->oldest('id')
            ->paginate(20);

        $focusId = $request->integer('focus');
        if ($focusId < 1 || $comments->currentPage() !== 1) {
            return $comments;
        }

        // Include the target and its parent even if normal pagination hasn't reached them yet.
        $loaded = $comments->getCollection()->keyBy('id');
        $target = $loaded->get($focusId) ?? (clone $query)->find($focusId);
        $parentId = $target?->parent_id;
        $parent = $parentId === null ? null : ($loaded->get($parentId) ?? $query->find($parentId));

        return response()->json([
            ...$comments->toArray(),
            'focused_comments' => array_values(array_filter([$target, $parent])),
        ]);
    }

    public function store(Request $request, Post $post): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $comment = DB::transaction(function () use ($post, $request, $validated): Comment {
            $actor = $request->user();
            $parentId = $validated['parent_id'] ?? null;
            $parent = null;

            if ($parentId !== null) {
                $parent = $post->comments()->whereNull('parent_id')->lockForUpdate()->find($parentId);
                if (! $parent) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Choose an available top-level comment on this post.',
                    ]);
                }
            }

            $comment = new Comment;
            $comment->body = $validated['body'];
            $comment->user_id = $actor->id;
            $comment->parent_id = $parentId;
            $comment->edited_at = null;
            $post->comments()->save($comment);

            if ($parent) {
                (new SocialActivity('comment_reply', $actor, $post->id, $comment->id))->sendTo($parent->user);
            }

            // Owners who also wrote the parent comment get the reply notification once.
            if ($parent?->user_id !== $post->user_id) {
                (new SocialActivity('post_comment', $actor, $post->id, $comment->id))->sendTo($post->user);
            }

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
