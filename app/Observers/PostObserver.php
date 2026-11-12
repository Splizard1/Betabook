<?php

namespace App\Observers;

use App\Models\Post;
use Illuminate\Support\Facades\Storage;

class PostObserver
{
    public function deleted(Post $post): void
    {
        $directory = 'posts/'.$post->id;

        $post->getConnection()->afterCommit(function () use ($directory): void {
            Storage::disk('public')->deleteDirectory($directory);
        });
    }
}
