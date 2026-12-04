<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateClimbingProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ClimbingProfileController extends Controller
{
    public function update(UpdateClimbingProfileRequest $request): RedirectResponse
    {
        $profile = $request->user()->profile()->firstOrCreate();
        $previousAvatar = $profile->profile_picture_path;
        $newAvatar = null;
        $profile->fill($request->safe()->only(['bio', 'climbing_grade', 'climbing_since']));

        try {
            if ($request->hasFile('avatar')) {
                $newAvatar = $request->file('avatar')->store('avatars', 'local');
                abort_unless(is_string($newAvatar), 500, 'The photo could not be uploaded. Please try again.');
                $profile->profile_picture_path = $newAvatar;
            } elseif ($request->boolean('remove_avatar')) {
                $profile->profile_picture_path = null;
            }

            $profile->save();
        } catch (Throwable $exception) {
            if (is_string($newAvatar)) {
                Storage::disk('local')->delete($newAvatar);
            }

            throw $exception;
        }

        if ($previousAvatar && $previousAvatar !== $profile->profile_picture_path) {
            Storage::disk('local')->delete($previousAvatar);
        }

        return redirect()->to(route('profile.edit').'#climbing-profile')->with('success', 'Your climbing profile has been updated.');
    }
}
