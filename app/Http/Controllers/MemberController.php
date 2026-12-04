<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __invoke(Request $request, User $user): View
    {
        $user->load('profile')->loadCount(['posts', 'ascents', 'followers', 'following']);
        $posts = $user->posts()->forFeed($request->user()->id)->latest('id')->paginate(10);

        return view('members.show', ['member' => $user, 'posts' => $posts]);
    }
}
