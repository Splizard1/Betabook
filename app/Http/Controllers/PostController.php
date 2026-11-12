<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PostController extends Controller
{
    public function index(): LengthAwarePaginator
    {
        return Post::query()
            ->select(['id', 'user_id', 'climb_id', 'body', 'created_at'])
            ->with([
                'user:id,name',
                'climb:id,gym_id,grade,grade_system,colour,retired_at',
            ])
            ->withCount(['likes', 'comments'])
            ->latest()
            ->latest('id')
            ->paginate(20);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'climb_id' => ['nullable', 'integer', 'exists:climbs,id'],
        ]);

        $post = new Post;
        $post->body = $validated['body'];
        $post->user_id = $request->user()->id;
        $post->climb_id = $validated['climb_id'] ?? null;
        $post->save();

        return response()->json($post->load([
            'user:id,name',
            'climb:id,gym_id,grade,grade_system,colour,retired_at',
        ])->loadCount(['likes', 'comments']), 201);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('update', $post);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'climb_id' => ['nullable', 'integer', 'exists:climbs,id'],
        ]);

        $post->body = $validated['body'];

        if (array_key_exists('climb_id', $validated)) {
            $post->climb_id = $validated['climb_id'];
        }

        $post->save();

        return response()->json($post->load([
            'user:id,name',
            'climb:id,gym_id,grade,grade_system,colour,retired_at',
        ])->loadCount(['likes', 'comments']));
    }

    public function destroy(Post $post): Response
    {
        Gate::authorize('delete', $post);

        $post->delete();

        return response()->noContent();
    }
}
