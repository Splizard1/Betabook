<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class UserCommentController extends Controller
{
    public function index(User $user): LengthAwarePaginator
    {
        return $user->comments()
            ->select(['id', 'post_id', 'parent_id', 'body', 'created_at', 'edited_at'])
            ->with(['post:id,user_id,body', 'post.user:id,name'])
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->through(fn (Comment $comment): array => [
                'id' => $comment->id,
                'post_id' => $comment->post_id,
                'parent_id' => $comment->parent_id,
                'body' => $comment->body,
                'created_at' => $comment->created_at,
                'edited_at' => $comment->edited_at,
                'post_author' => $comment->post?->user?->name,
                'post_excerpt' => Str::limit(Str::squish($comment->post?->body ?? ''), 120),
            ]);
    }
}
