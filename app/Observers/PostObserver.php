<?php

namespace App\Observers;

use App\Models\Post;
use Illuminate\Support\Facades\Storage;

class PostObserver
{
    public function deleted(Post $post): void
    {
        $directory = 'posts/'.$post->id;
        $privatePaths = array_filter([$post->image_path, $post->video_path]);

        $post->getConnection()->afterCommit(function () use ($directory, $privatePaths): void {
            Storage::disk('public')->deleteDirectory($directory);
            Storage::disk('local')->delete($privatePaths);
        });
    }
}
