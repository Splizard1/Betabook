<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class UserProfileController extends Controller
{
    public function show(User $user): JsonResponse
    {
        $user->load('profile')->loadCount(['followers', 'following', 'posts']);
        $profile = $user->profile;

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'bio' => $profile?->bio,
            'profile_picture_url' => $profile?->profile_picture_path
                ? Storage::disk('public')->url($profile->profile_picture_path)
                : null,
            'climbing_grade' => $profile?->climbing_grade,
            'climbing_since' => $profile?->climbing_since?->toDateString(),
            'followers_count' => $user->followers_count,
            'following_count' => $user->following_count,
            'posts_count' => $user->posts_count,
        ]);
    }
}
