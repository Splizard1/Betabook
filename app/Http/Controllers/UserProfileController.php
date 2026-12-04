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
        $avatarUrl = null;

        if ($profile?->profile_picture_path) {
            $avatarUrl = Storage::disk('local')->exists($profile->profile_picture_path)
                ? route('members.avatar', $user)
                : Storage::disk('public')->url($profile->profile_picture_path);
        }

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'bio' => $profile?->bio,
            'profile_picture_url' => $avatarUrl,
            'climbing_grade' => $profile?->climbing_grade,
            'climbing_since' => $profile?->climbing_since?->toDateString(),
            'followers_count' => $user->followers_count,
            'following_count' => $user->following_count,
            'posts_count' => $user->posts_count,
        ]);
    }
}
