<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $request->validate(['feed' => ['nullable', 'string', Rule::in(['community', 'beta', 'mine'])]]);
        $feed = $request->query('feed', 'community');
        $viewer = $request->user()->loadMissing('profile')->loadCount(['posts', 'ascents', 'followers', 'following']);

        $posts = Post::query()->forFeed($viewer->id)
            ->when($feed === 'beta', fn (Builder $query): Builder => $query->where(function (Builder $videos): void {
                $videos->whereNotNull('video_path')->orWhereHas('media', fn (Builder $media): Builder => $media->where('type', 'video'));
            }))
            ->when($feed === 'mine', fn (Builder $query): Builder => $query->where('user_id', $viewer->id))
            ->latest('id')->paginate(10)->withQueryString();

        return view('dashboard', compact('posts', 'viewer', 'feed'));
    }
}
