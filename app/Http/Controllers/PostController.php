<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class PostController extends Controller
{
    public function store(StorePostRequest $request): RedirectResponse
    {
        $post = new Post(['body' => $request->validated('body')]);
        $storedPath = null;

        try {
            if ($request->hasFile('media')) {
                $file = $request->file('media');
                $storedPath = $file->store('posts', 'local');
                abort_unless(is_string($storedPath), 500, 'The attachment could not be uploaded. Please try again.');
                $column = str_starts_with($file->getMimeType(), 'image/') ? 'image_path' : 'video_path';
                $post->{$column} = $storedPath;
            }

            $request->user()->posts()->save($post);
        } catch (Throwable $exception) {
            if (is_string($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        return to_route('dashboard')->with('success', 'Your post has been shared.');
    }

    public function show(Request $request, Post $post): View
    {
        $post->load(['user.profile', 'media'])->loadCount(['likes', 'comments'])->loadExists([
            'likes as liked_by_viewer' => fn (Builder $query): Builder => $query->where('user_id', $request->user()->id),
        ]);
        $comments = $post->comments()->with('user.profile')->latest('id')->paginate(20);

        return view('posts.show', compact('post', 'comments'));
    }

    public function destroy(Post $post): RedirectResponse
    {
        Gate::authorize('delete', $post);
        $paths = array_filter([$post->image_path, $post->video_path]);
        $post->delete();
        Storage::disk('local')->delete($paths);

        return to_route('dashboard')->with('success', 'Your post has been deleted.');
    }
}
