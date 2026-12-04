<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700 dark:text-emerald-400">Meet the people behind the sends</p>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-ink dark:text-gray-100">{{ $member->name }}’s climbing profile</h1>
    </x-slot>
    <div class="mx-auto grid max-w-6xl items-start gap-6 px-4 py-7 sm:px-6 lg:grid-cols-[300px_minmax(0,1fr)] lg:px-8">
        <aside class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white dark:border-gray-700 dark:bg-gray-800">
            <div class="flex h-24 items-center justify-end bg-emerald-800 px-5 text-emerald-500"><x-app-icon name="mountain" class="size-16" /></div>
            <div class="-mt-12 px-6 pb-6">
                <x-member-avatar :user="$member" size="xl" />
                <h2 class="mt-4 break-words text-2xl font-semibold text-ink dark:text-gray-100">{{ $member->name }}</h2>
                <p class="mt-1 text-xs text-gray-400">Member since {{ $member->created_at->format('M Y') }}</p>
                @if ($member->profile?->bio)
                    <p class="mt-5 whitespace-pre-wrap break-words text-sm leading-7 text-gray-600 dark:text-gray-300">{{ $member->profile->bio }}</p>
                @else
                    <p class="mt-5 text-sm text-gray-400">Still writing their climbing story.</p>
                @endif
                <dl class="mt-6 grid grid-cols-2 gap-4 border-y border-gray-100 py-5 dark:border-gray-700">
                    <div><dt class="text-xs text-gray-400">Posts</dt><dd class="mt-1 text-xl font-semibold">{{ $member->posts_count }}</dd></div>
                    <div><dt class="text-xs text-gray-400">Climbs logged</dt><dd class="mt-1 text-xl font-semibold">{{ $member->ascents_count }}</dd></div>
                    <div><dt class="text-xs text-gray-400">Followers</dt><dd class="mt-1 text-xl font-semibold">{{ $member->followers_count }}</dd></div>
                    <div><dt class="text-xs text-gray-400">Following</dt><dd class="mt-1 text-xl font-semibold">{{ $member->following_count }}</dd></div>
                </dl>
                <dl class="mt-5 space-y-4 text-sm">
                    <div class="flex items-center justify-between gap-3"><dt class="text-gray-400">Climbing grade</dt><dd class="font-semibold">{{ $member->profile?->climbing_grade ?: 'Not added yet' }}</dd></div>
                    @if ($member->profile?->climbing_since)
                        <div class="flex items-center justify-between gap-3"><dt class="text-gray-400">Climbing since</dt><dd class="font-semibold">{{ $member->profile->climbing_since->format('M Y') }}</dd></div>
                    @endif
                </dl>
                @if (auth()->id() === $member->id)
                    <a href="{{ route('profile.edit') }}#climbing-profile" class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 hover:bg-emerald-100 dark:bg-emerald-950 dark:text-emerald-300"><x-app-icon name="settings" class="size-4" />Edit climbing profile</a>
                @endif
            </div>
        </aside>
        <section class="min-w-0 space-y-5" aria-label="Member posts">
            <div class="flex items-center justify-between"><h2 class="text-lg font-semibold">From the wall</h2><span class="text-xs text-gray-400">Newest first</span></div>
            @forelse ($posts as $post)
                <x-post-card :post="$post" />
            @empty
                <div class="rounded-2xl border border-dashed border-gray-300 bg-white/70 p-10 text-center dark:border-gray-700 dark:bg-gray-800/60">
                    <x-app-icon name="mountain" class="mx-auto size-10 text-emerald-600" />
                    <h3 class="mt-4 font-semibold">No posts just yet.</h3>
                    <p class="mt-2 text-sm text-gray-400">Every climbing story starts somewhere.</p>
                    @if (auth()->id() === $member->id)
                        <a href="{{ route('dashboard') }}#new-post" class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-400">Share your first post<x-app-icon name="arrow" class="size-4" /></a>
                    @endif
                </div>
            @endforelse
            {{ $posts->links() }}
        </section>
    </div>
</x-app-layout>
