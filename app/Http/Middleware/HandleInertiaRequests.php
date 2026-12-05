<?php

namespace App\Http\Middleware;

use App\Models\Comment;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => function () use ($request): array {
                $user = $request->user();
                $emailVerified = $user?->hasVerifiedEmail();

                return ['user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'emailVerified' => $emailVerified,
                    'canDeleteAnyComment' => $emailVerified && $user->can('deleteAny', Comment::class),
                ] : null];
            },
        ];
    }
}
