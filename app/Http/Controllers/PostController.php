<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostMedia;
use App\Services\VideoInspector;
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
    public function index(Request $request): LengthAwarePaginator
    {
        return Post::query()
            ->select(['id', 'user_id', 'climb_id', 'body', 'created_at'])
            ->with([
                'user:id,name',
                'climb:id,gym_id,grade,grade_system,colour,retired_at',
                'media',
            ])
            ->withCount(['likes', 'comments'])
            ->withLikedByMe($request->user('sanctum'))
            ->latest()
            ->latest('id')
            ->paginate(20);
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        return response()->json($post->load([
            'user:id,name',
            'climb:id,gym_id,grade,grade_system,colour,retired_at',
            'media',
        ])->loadCount(['likes', 'comments'])->loadLikedByMe($request->user('sanctum')));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'climb_id' => ['nullable', 'integer', 'exists:climbs,id'],
            'photos' => ['sometimes', 'array', 'list', 'max:5'],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'video' => ['bail', 'nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:51200'],
        ]);

        $uploads = [];

        foreach ($request->file('photos', []) as $photo) {
            $uploads[] = ['file' => $photo, 'type' => 'image', 'duration_seconds' => null];
        }

        if ($request->hasFile('video')) {
            $video = $request->file('video');
            $uploads[] = [
                'file' => $video,
                'type' => 'video',
                'duration_seconds' => app(VideoInspector::class)->duration($video),
            ];
        }

        $storedPaths = [];

        try {
            $post = DB::transaction(function () use ($request, $validated, $uploads, &$storedPaths): Post {
                $post = new Post;
                $post->body = $validated['body'];
                $post->user_id = $request->user()->id;
                $post->climb_id = $validated['climb_id'] ?? null;
                $post->save();

                foreach ($uploads as $position => $upload) {
                    $file = $upload['file'];
                    $path = $file->store('posts/'.$post->id, 'public');

                    if ($path === false) {
                        throw new RuntimeException('Unable to store the uploaded media.');
                    }

                    $storedPaths[] = $path;

                    $media = new PostMedia;
                    $media->type = $upload['type'];
                    $media->disk = 'public';
                    $media->path = $path;
                    $media->mime_type = $file->getMimeType();
                    $media->size = $file->getSize();
                    $media->duration_seconds = $upload['duration_seconds'];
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
        ])->loadCount(['likes', 'comments'])->loadLikedByMe($request->user('sanctum')), 201);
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
        ])->loadCount(['likes', 'comments'])->loadLikedByMe($request->user('sanctum')));
    }

    public function destroy(Post $post): Response
    {
        Gate::authorize('delete', $post);

        $post->delete();

        return response()->noContent();
    }
}
