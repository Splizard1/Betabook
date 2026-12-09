<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SavedPostController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $viewer = $request->user();

        return $viewer->savedPosts()
            ->forPublicFeed($viewer)
            ->reorder()
            ->orderByPivotDesc('id')
            ->paginate(20);
    }

    public function store(Request $request, Post $post): Response
    {
        $post->saves()->createOrFirst(['user_id' => $request->user()->id]);

        return response()->noContent();
    }

    public function destroy(Request $request, Post $post): Response
    {
        $post->saves()->where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }
}
