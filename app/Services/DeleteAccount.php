<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

class DeleteAccount
{
    public function handle(User $user): void
    {
        $user->getConnection()->transaction(function () use ($user): void {
            $user = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
            $avatarPath = $user->profile?->profile_picture_path;
            $avatarDirectory = 'avatars/'.$user->getKey();

            $user->posts()->eachById(function (Post $post): void {
                $post->delete();
            }, 100);

            $user->notifications()->delete();
            $user->tokens()->delete();
            Password::broker()->deleteToken($user);

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table'))
                    ->where('user_id', $user->getAuthIdentifier())
                    ->delete();
            }

            $user->delete();

            $user->getConnection()->afterCommit(function () use ($avatarPath, $avatarDirectory): void {
                $disk = Storage::disk('public');

                if ($avatarPath) {
                    $disk->delete($avatarPath);
                }

                $disk->deleteDirectory($avatarDirectory);
            });
        });
    }
}
