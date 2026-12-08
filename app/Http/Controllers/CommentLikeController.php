<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentLikeController extends Controller
{
    public function store(Request $request, Post $post, Comment $comment): JsonResponse
    {
        $like = $comment->likes()->firstOrCreate(['user_id' => $request->user()->id]);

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
