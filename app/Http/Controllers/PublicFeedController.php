<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicFeedController extends Controller
{
    public function __invoke(Request $request, ?string $post = null): Response
    {
        $viewer = $request->user();
        Inertia::encryptHistory($viewer !== null);

        $posts = Post::query()->forPublicFeed($viewer)->with('climb.gym:id,name,city');
        $activePost = $post === null ? null : (clone $posts)->findOrFail($post);

        return Inertia::render('PublicFeed', [
            'posts' => fn () => $posts->paginate(10)->withPath(route('home', absolute: false)),
            'activePost' => $activePost,
        ]);
    }
}
