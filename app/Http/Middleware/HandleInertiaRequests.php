<?php

namespace App\Http\Middleware;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'unreadNotifications' => fn (): int => $request->user()?->unreadNotifications()->count() ?? 0,
            'auth' => function () use ($request): array {
                $user = $request->user();
                $emailVerified = $user?->hasVerifiedEmail();

                return ['user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'mainGymId' => $user->profile()->value('main_gym_id'),
                    'emailVerified' => $emailVerified,
                    'canDeleteAnyComment' => $emailVerified && $user->can('deleteAny', Comment::class),
                    'canDeleteAnyPost' => $emailVerified && $user->can('deleteAny', Post::class),
                ] : null];
            },
        ];
    }
}
