<?php

namespace App\Http\Controllers;

use App\Models\Like;
use App\Models\Post;
use App\Notifications\SocialActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostLikeController extends Controller
{
    public function store(Request $request, Post $post): JsonResponse
    {
        $actor = $request->user();
        $like = DB::transaction(function () use ($post, $actor): Like {
            $like = $post->likes()->createOrFirst(['user_id' => $actor->id]);

            if ($like->wasRecentlyCreated) {
                (new SocialActivity('post_like', $actor, $post->id))->sendTo($post->user);
            }

            return $like;
        });

        return response()->json([
            'liked' => true,
            'likes_count' => $post->likes()->count(),
        ], $like->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Post $post): JsonResponse
    {
        $post->likes()->where('user_id', $request->user()->id)->delete();

        return response()->json([
            'liked' => false,
            'likes_count' => $post->likes()->count(),
        ]);
    }
}
