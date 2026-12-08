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
                $profile = $user?->profile()->first(['main_gym_id', 'profile_picture_path']);

                return ['user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'mainGymId' => $profile?->main_gym_id,
                    'profilePictureUrl' => $profile?->profile_picture_url,
                    'emailVerified' => $emailVerified,
                    'canDeleteAnyComment' => $emailVerified && $user->can('deleteAny', Comment::class),
                    'canDeleteAnyPost' => $emailVerified && $user->can('deleteAny', Post::class),
                ] : null];
            },
        ];
    }
}
