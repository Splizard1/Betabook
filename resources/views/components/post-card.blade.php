@props(['post'])
<article id="post-{{ $post->id }}" class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-xs dark:border-gray-700 dark:bg-gray-800">
    <div class="flex items-start justify-between gap-3 p-5">
        <a href="{{ route('members.show', $post->user) }}" class="flex min-w-0 items-center gap-3 rounded-lg focus-visible:outline-2 focus-visible:outline-emerald-600">
            <x-member-avatar :user="$post->user" />
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-ink dark:text-gray-100">{{ $post->user->name }}</p>
                <p class="mt-0.5 text-xs text-gray-400">
                    <time datetime="{{ $post->created_at->toIso8601String() }}" title="{{ $post->created_at->format('d M Y, H:i') }}">{{ $post->created_at->diffForHumans() }}</time>
                    @if ($post->user->profile?->climbing_grade)
                        <span class="mx-1" aria-hidden="true">·</span>{{ $post->user->profile->climbing_grade }}
                    @endif
                </p>
            </div>
        </a>
        <div class="flex shrink-0 items-center gap-2">
            @if ($post->video_path || $post->media->contains('type', 'video'))
                <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"><x-app-icon name="video" class="size-3.5" />Beta clip</span>
            @endif
            @can('delete', $post)
                <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('Delete this post and its comments?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-lg p-2 text-gray-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/50" aria-label="Delete your post">
                        <x-app-icon name="trash" class="size-4" />
                    </button>
                </form>
            @endcan
        </div>
    </div>
    <p class="whitespace-pre-wrap break-words px-5 pb-5 text-sm leading-7 text-gray-700 dark:text-gray-200">{{ $post->body }}</p>
    @if ($post->image_path)
        <a href="{{ route('posts.media', $post) }}" target="_blank" rel="noopener" class="block bg-gray-100 dark:bg-gray-900">
            <img src="{{ route('posts.media', $post) }}" alt="Climbing photo shared by {{ $post->user->name }}" class="max-h-[560px] w-full object-contain" loading="lazy">
        </a>
    @elseif ($post->video_path)
        <div class="bg-gray-950">
            <video controls playsinline preload="metadata" src="{{ route('posts.media', $post) }}" class="max-h-[560px] w-full">
                <a href="{{ route('posts.media', $post) }}">Open the beta video</a>
            </video>
        </div>
    @endif
    @foreach ($post->media as $media)
        @if ($media->type === 'image')
            <a href="{{ $media->url }}" target="_blank" rel="noopener" class="block bg-gray-100 dark:bg-gray-900">
                <img src="{{ $media->url }}" alt="Climbing photo shared by {{ $post->user->name }}" class="max-h-[560px] w-full object-contain" loading="lazy">
            </a>
        @elseif ($media->type === 'video')
            <div class="bg-gray-950">
                <video controls playsinline preload="metadata" src="{{ $media->url }}" class="max-h-[560px] w-full">
                    <a href="{{ $media->url }}">Open the beta video</a>
                </video>
            </div>
        @endif
    @endforeach
    <div class="flex items-center gap-5 border-t border-gray-100 px-5 py-3 dark:border-gray-700">
        <form method="POST" action="{{ $post->liked_by_viewer ? route('posts.likes.destroy', $post) : route('posts.likes.store', $post) }}">
            @csrf
            @if ($post->liked_by_viewer)
                @method('DELETE')
            @endif
            <button type="submit" aria-pressed="{{ $post->liked_by_viewer ? 'true' : 'false' }}"
                @class(['inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium transition hover:bg-rose-50 dark:hover:bg-rose-950/40', 'text-rose-600 dark:text-rose-400' => $post->liked_by_viewer, 'text-gray-500 dark:text-gray-400' => ! $post->liked_by_viewer])>
                <x-app-icon name="heart" :class="$post->liked_by_viewer ? 'size-4 fill-current' : 'size-4'" />
                <span>{{ $post->likes_count }} <span class="hidden sm:inline">{{ \Illuminate\Support\Str::plural('like', $post->likes_count) }}</span></span>
                <span class="sr-only">{{ $post->liked_by_viewer ? 'Unlike this post' : 'Like this post' }}</span>
            </button>
        </form>
        <a href="{{ route('posts.show', $post) }}#comments" class="inline-flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-gray-500 hover:bg-gray-100 hover:text-emerald-700 dark:text-gray-400 dark:hover:bg-gray-700">
            <x-app-icon name="comment" class="size-4" />
            {{ $post->comments_count }} {{ \Illuminate\Support\Str::plural('comment', $post->comments_count) }}
        </a>
        <a href="{{ route('posts.show', $post) }}" class="ms-auto rounded-lg p-1.5 text-gray-400 hover:text-emerald-700" aria-label="Open post">
            <x-app-icon name="arrow" class="size-4" />
        </a>
    </div>
</article>
