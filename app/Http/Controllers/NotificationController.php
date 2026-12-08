<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('Notifications', [
            'notifications' => fn () => $this->inbox($request->user()),
        ]);
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['count' => $request->user()->unreadNotifications()->count()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $entry = $request->user()->notifications()->findOrFail($notification);
        $entry->markAsRead();

        $postId = $entry->data['post_id'];
        $commentId = $entry->data['comment_id'] ?? null;
        $destination = ['post' => $postId];
        if ($commentId !== null) {
            $destination['comment'] = $commentId;
        }

        return Post::whereKey($postId)->exists()
            ? to_route('posts.show', $destination)
            : back(fallback: route('notifications.index'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back(fallback: route('notifications.index'));
    }

    private function inbox(User $user): array
    {
        $entries = $user->notifications()->orderByDesc('id')->simplePaginate(20);
        $actors = User::whereKey($entries->pluck('data.actor_id')->unique())->pluck('name', 'id');
        $posts = Post::whereKey($entries->pluck('data.post_id')->unique())->pluck('id')->flip();

        return $entries->through(fn (DatabaseNotification $entry): array => [
            'id' => $entry->id,
            'action' => $entry->data['action'],
            'actor' => $actors->get($entry->data['actor_id']),
            'post_available' => $posts->has($entry->data['post_id']),
            'read' => $entry->read_at !== null,
            'created_at' => $entry->created_at->toIso8601String(),
            'time_ago' => $entry->created_at->diffForHumans(),
        ])->toArray();
    }
}
