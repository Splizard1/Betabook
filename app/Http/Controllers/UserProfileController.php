<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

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

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile()->firstOrNew();
        $previousAvatar = $profile->profile_picture_path;
        $newAvatar = null;
        $profile->fill($request->safe()->only(['bio', 'climbing_grade', 'climbing_since']));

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

        return $this->show($user);
    }
}
