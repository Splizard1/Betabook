<?php

namespace App\Http\Middleware;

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

                return ['user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'emailVerified' => $user->hasVerifiedEmail(),
                ] : null];
            },
        ];
    }
}
