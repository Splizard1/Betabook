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

        $posts = Post::query()->forPublicFeed($viewer);
        // A shared post link can open any public post, regardless of the chosen feed.
        $activePost = $post === null ? null : (clone $posts)->findOrFail($post);
        $feedMode = 'all';

        if ($viewer !== null && $request->query('feed') === 'following') {
            $posts->forFollowing($viewer);
            $feedMode = 'following';
        }

        return Inertia::render('PublicFeed', [
            'posts' => Inertia::scroll(fn () => ($request->integer('page', 1) > 1
            ? $posts->paginate(10)
            : $posts->cursorPaginate(10))
                ->withPath(route('home', absolute: false))
                ->appends($feedMode === 'following' ? ['feed' => 'following'] : []))
                ->matchOn('data.id'),
            'feedMode' => $feedMode,
            'activePost' => $activePost,
            'today' => now()->toDateString(),
        ]);
    }
}
