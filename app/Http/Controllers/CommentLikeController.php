<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\CommentLike;
use App\Models\Post;
use App\Notifications\SocialActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommentLikeController extends Controller
{
    public function store(Request $request, Post $post, Comment $comment): JsonResponse
    {
        $actor = $request->user();
        $like = DB::transaction(function () use ($comment, $post, $actor): CommentLike {
            $like = $comment->likes()->createOrFirst(['user_id' => $actor->id]);

            if ($like->wasRecentlyCreated) {
                (new SocialActivity('comment_like', $actor, $post->id, $comment->id))->sendTo($comment->user);
            }

            return $like;
        });

        return response()->json([
            'liked' => true,
            'likes_count' => $comment->likes()->count(),
        ], $like->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Post $post, Comment $comment): JsonResponse
    {
        $comment->likes()->where('user_id', $request->user()->id)->delete();

        return response()->json([
            'liked' => false,
            'likes_count' => $comment->likes()->count(),
        ]);
    }
}
