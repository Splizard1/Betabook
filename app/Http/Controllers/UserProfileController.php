<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class UserProfileController extends Controller
{
    public function show(Request $request, User $user): JsonResponse
    {
        $user->load('profile.mainGym:id,name,city')->loadCount(['followers', 'following', 'posts']);
        $profile = $user->profile;
        $viewer = $request->user('sanctum');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'bio' => $profile?->bio,
            'profile_picture_url' => $profile?->profile_picture_url,
            'climbing_grade' => $profile?->climbing_grade,
            'climbing_since' => $profile?->climbing_since?->toDateString(),
            'main_gym' => $profile?->mainGym,
            'followers_count' => $user->followers_count,
            'following_count' => $user->following_count,
            'followed_by_me' => $viewer !== null && ! $viewer->is($user)
                && $viewer->following()->whereKey($user->id)->exists(),
            'posts_count' => $user->posts_count,
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile()->firstOrNew();
        $previousAvatar = $profile->profile_picture_path;
        $newAvatar = null;
        $profile->fill($request->safe()->only(['bio', 'climbing_grade', 'climbing_since', 'main_gym_id']));

        try {
            if ($request->hasFile('avatar')) {
                $newAvatar = $request->file('avatar')->store('avatars/'.$user->id, 'public');

                if ($newAvatar === false) {
                    throw new RuntimeException('Unable to store the profile photo.');
                }

                $profile->profile_picture_path = $newAvatar;
            } elseif ($request->boolean('remove_avatar')) {
                $profile->profile_picture_path = null;
            }

            $user->profile()->save($profile);
        } catch (Throwable $exception) {
            if (is_string($newAvatar)) {
                Storage::disk('public')->delete($newAvatar);
            }

            throw $exception;
        }

        if ($previousAvatar && $previousAvatar !== $profile->profile_picture_path) {
            Storage::disk('public')->delete($previousAvatar);
        }

        return $this->show($request, $user);
    }
}
