<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostMedia;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PostController extends Controller
{
    public function index(): LengthAwarePaginator
    {
        return Post::query()
            ->select(['id', 'user_id', 'climb_id', 'body', 'created_at'])
            ->with([
                'user:id,name',
                'climb:id,gym_id,grade,grade_system,colour,retired_at',
                'media',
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
            'photos' => ['sometimes', 'array', 'list', 'max:5'],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $storedPaths = [];

        try {
            $post = DB::transaction(function () use ($request, $validated, &$storedPaths): Post {
                $post = new Post;
                $post->body = $validated['body'];
                $post->user_id = $request->user()->id;
                $post->climb_id = $validated['climb_id'] ?? null;
                $post->save();

                foreach ($request->file('photos', []) as $position => $photo) {
                    $path = $photo->store('posts/'.$post->id, 'public');

                    if ($path === false) {
                        throw new RuntimeException('Unable to store the uploaded photo.');
                    }

                    $storedPaths[] = $path;

                    $media = new PostMedia;
                    $media->type = 'image';
                    $media->disk = 'public';
                    $media->path = $path;
                    $media->mime_type = $photo->getMimeType();
                    $media->size = $photo->getSize();
                    $media->position = $position;
                    $post->media()->save($media);
                }

                return $post;
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('public')->delete($storedPaths);
            }

            throw $exception;
        }

        return response()->json($post->load([
            'user:id,name',
            'climb:id,gym_id,grade,grade_system,colour,retired_at',
            'media',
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
            'media',
        ])->loadCount(['likes', 'comments']));
    }

    public function destroy(Post $post): Response
    {
        Gate::authorize('delete', $post);

        $post->delete();

        return response()->noContent();
    }
}
