<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class PostCommentController extends Controller
{
    public function store(StoreCommentRequest $request, Post $post): RedirectResponse
    {
        $comment = $post->comments()->make(['body' => $request->validated('body')]);
        $comment->user()->associate($request->user());
        $comment->save();

        return redirect()->to(route('posts.show', $post).'#comments')->with('success', 'Your comment has been added.');
    }

    public function destroy(Post $post, Comment $comment): RedirectResponse
    {
        Gate::authorize('delete', $comment);
        $comment->delete();

        return redirect()->to(route('posts.show', $post).'#comments')->with('success', 'Your comment has been deleted.');
    }
}
