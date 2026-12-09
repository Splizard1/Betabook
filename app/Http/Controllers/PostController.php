<?php

namespace App\Http\Controllers;

use App\Models\Ascent;
use App\Models\Post;
use App\Models\PostMedia;
use App\Services\PhotoOptimizer;
use App\Services\VideoInspector;
use App\Services\VideoPlayback;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\File;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PostController extends Controller
{
    private const MAX_PHOTOS = 5;

    public function index(Request $request): LengthAwarePaginator
    {
        return Post::query()
            ->forPublicFeed($request->user('sanctum'))
            ->paginate(20);
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        return response()->json($post->load(Post::PUBLIC_RELATIONS)
            ->loadCount(['likes', 'comments'])->loadLikedByMe($request->user('sanctum')));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'gym_id' => ['nullable', 'integer', 'exists:gyms,id'],
            'climb_id' => [Rule::requiredIf($request->boolean('is_beta_request')), 'required_with:climb_log', 'nullable', 'integer', 'exists:climbs,id'],
            'is_beta_request' => ['sometimes', 'boolean'],
            'climb_log' => ['sometimes', 'required', 'array:completed_on,sent,attempts'],
            'climb_log.completed_on' => ['required_with:climb_log', 'date_format:Y-m-d', 'before_or_equal:today'],
            'climb_log.sent' => ['required_with:climb_log', 'boolean'],
            'climb_log.attempts' => ['nullable', 'integer', 'min:1', 'max:'.Ascent::MAX_ATTEMPTS],
            ...$this->mediaRules(),
        ], [
            'climb_id.required' => 'Choose the climb you want help with.',
        ], [
            'climb_log.completed_on' => 'climb log date',
            'climb_log.sent' => 'sent status',
            'climb_log.attempts' => 'attempts',
        ]);

        $uploads = $this->mediaUploads($validated);
        $storedPaths = [];

        try {
            $post = DB::transaction(function () use ($request, $validated, $uploads, &$storedPaths): Post {
                $post = new Post;
                $post->body = $validated['body'];
                $post->user_id = $request->user()->id;
                $post->is_beta_request = (bool) ($validated['is_beta_request'] ?? false);
                $this->setLocation($post, ['gym_id' => null, 'climb_id' => null, ...$validated]);
                $post->save();

                $this->storeMedia($post, $uploads, 0, $storedPaths);

                if (isset($validated['climb_log'])) {
                    // Save the private entry in the same transaction as the post and its media records.
                    $ascent = $request->user()->ascents()->make($validated['climb_log']);
                    $ascent->climb()->associate($post->climb_id);
                    $ascent->save();
                }

                return $post;
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('public')->delete($storedPaths);
            }

            throw $exception;
        }

        return response()->json($post->load(Post::PUBLIC_RELATIONS)
            ->loadCount(['likes', 'comments'])->loadLikedByMe($request->user('sanctum')), 201);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('update', $post);

        $validated = $request->validate([
            'body' => [
                $request->hasAny(['gym_id', 'climb_id']) ? 'sometimes' : 'required_without_all:photos,video,remove_media_ids',
                'filled',
                'string',
                'max:5000',
            ],
            'gym_id' => ['nullable', 'integer', 'exists:gyms,id'],
            'climb_id' => ['nullable', 'integer', 'exists:climbs,id'],
            'remove_media_ids' => ['sometimes', 'array', 'list'],
            'remove_media_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ...$this->mediaRules(),
        ]);

        $uploads = $this->mediaUploads($validated);
        $storedPaths = [];

        try {
            [$post, $removedMedia] = DB::transaction(function () use ($post, $validated, $uploads, &$storedPaths): array {
                $post = Post::query()->lockForUpdate()->findOrFail($post->id);
                $post->body = $validated['body'] ?? $post->body;

                $this->setLocation($post, $validated);

                // A request only applies while the post has a climb tag.
                if ($post->is_beta_request && $post->climb_id === null) {
                    $post->is_beta_request = false;
                }

                $removedMedia = $this->updateMedia($post, $validated, $uploads, $storedPaths);

                if ($uploads !== [] || $removedMedia !== []) {
                    $post->updateTimestamps();
                }

                $post->save();

                return [$post, $removedMedia];
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('public')->delete($storedPaths);
            }

            throw $exception;
        }

        $post->getConnection()->afterCommit(function () use ($removedMedia): void {
            foreach ($removedMedia as $media) {
                $paths = $media->type === 'video'
                    ? [$media->path, $media->playbackPath()]
                    : [$media->path];
                Storage::disk($media->disk)->delete($paths);
            }
        });

        return response()->json($post->load(Post::PUBLIC_RELATIONS)
            ->loadCount(['likes', 'comments'])->loadLikedByMe($request->user('sanctum')));
    }

    public function destroy(Post $post): Response
    {
        Gate::authorize('delete', $post);

        $post->delete();

        return response()->noContent();
    }

    private function setLocation(Post $post, array $validated): void
    {
        $hasGym = array_key_exists('gym_id', $validated);
        $hasClimb = array_key_exists('climb_id', $validated);

        if (! $hasGym && ! $hasClimb) {
            return;
        }

        if ($hasGym) {
            $post->gym_id = $validated['gym_id'];
        }
        if ($hasClimb) {
            $post->climb_id = $validated['climb_id'];
        }

        if ($post->gym_id === null || $post->climb_id === null) {
            return;
        }

        if ($post->gym_id === (int) $post->climb()->value('gym_id')) {
            return;
        }

        if ($hasGym) {
            throw ValidationException::withMessages([
                'climb_id' => 'The linked climb must belong to the tagged gym.',
            ]);
        }

        // If the climb is set but the gym is not, we can just clear the gym_id.
        $post->gym_id = null;
    }

    private function mediaRules(): array
    {
        return [
            'photos' => ['sometimes', 'array', 'list', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'video' => ['bail', 'nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:51200'],
        ];
    }

    private function mediaUploads(array $validated): array
    {
        $uploads = [];

        foreach ($validated['photos'] ?? [] as $photo) {
            $optimized = app(PhotoOptimizer::class)->makeWebp($photo);
            $uploads[] = [
                'file' => $optimized === null ? $photo : new File(stream_get_meta_data($optimized)['uri']),
                // Keep the temporary file open until it has been stored.
                'temporary_file' => $optimized,
                'type' => 'image',
                'duration_seconds' => null,
            ];
        }

        if (isset($validated['video'])) {
            $video = $validated['video'];
            $source = $video->getPathname();
            $details = app(VideoInspector::class)->inspect($source);

            // Prepare HDR playback before opening the database transaction.
            // (wierd glitch causing HDr to be overexposed)
            $uploads[] = [
                'file' => $video,
                'type' => 'video',
                'duration_seconds' => $details['duration'],
                'playback' => $details['is_hdr'] ? app(VideoPlayback::class)->makeSdr($source) : null,
            ];
        }

        return $uploads;
    }

    private function updateMedia(Post $post, array $validated, array $uploads, array &$storedPaths): array
    {
        $removeIds = $validated['remove_media_ids'] ?? [];

        if ($removeIds === [] && $uploads === []) {
            return [];
        }

        $currentMedia = $post->media()->get();
        $removedMedia = $currentMedia->whereIn('id', $removeIds);

        if ($removedMedia->count() !== count($removeIds)) {
            throw ValidationException::withMessages([
                'remove_media_ids' => 'Every attachment selected for removal must belong to this post.',
            ]);
        }

        if (isset($validated['video'])) {
            $removedMedia = $removedMedia->merge($currentMedia->where('type', 'video'));
        }

        $keptMedia = $currentMedia->diff($removedMedia)->values();

        if ($keptMedia->where('type', 'image')->count() + count($validated['photos'] ?? []) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages([
                'photos' => 'A post can have at most '.self::MAX_PHOTOS.' photos.',
            ]);
        }

        foreach ($removedMedia as $media) {
            $media->delete();
        }

        foreach ($keptMedia as $position => $media) {
            $media->position = $position;
            $media->save();
        }

        $this->storeMedia($post, $uploads, $keptMedia->count(), $storedPaths);

        return $removedMedia->all();
    }

    private function storeMedia(Post $post, array $uploads, int $position, array &$storedPaths): void
    {
        foreach ($uploads as $upload) {
            $file = $upload['file'];
            $path = Storage::disk('public')->putFile('posts/'.$post->id, $file);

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
            $media->position = $position++;

            if (isset($upload['playback'])) {
                $playbackPath = $media->playbackPath();
                $storedPaths[] = $playbackPath;
                if (! Storage::disk('public')->put($playbackPath, $upload['playback'], 'public')) {
                    throw new RuntimeException('Unable to store the video playback copy.');
                }
            }

            $post->media()->save($media);
        }
    }
}
