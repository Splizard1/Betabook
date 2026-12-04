<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicFeedController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('PublicFeed', [
            'posts' => fn () => Post::query()
                ->forPublicFeed($request->user())
                ->with('climb.gym:id,name')
                ->paginate(10),
        ]);
    }
}
