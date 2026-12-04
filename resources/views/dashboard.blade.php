<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700 dark:text-emerald-400">A little beta goes a long way</p>
                <h1 class="text-3xl font-semibold tracking-tight text-ink dark:text-gray-100">Your climbing community.</h1>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">The sends, the projects, and the people figuring it out together.</p>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300">
                <span class="size-1.5 rounded-full bg-emerald-600"></span>Verified community
            </span>
        </div>
    </x-slot>

    <div class="mx-auto grid max-w-7xl items-start gap-6 px-4 py-7 sm:px-6 lg:grid-cols-[220px_minmax(0,1fr)] lg:px-8 xl:grid-cols-[220px_minmax(0,1fr)_230px]">
        <aside class="hidden space-y-5 lg:block">
            <section class="overflow-hidden rounded-2xl border border-gray-200/80 bg-white dark:border-gray-700 dark:bg-gray-800">
                <div class="h-16 bg-emerald-800"></div>
                <div class="-mt-8 px-5 pb-5">
                    <x-member-avatar :user="$viewer" size="lg" />
                    <h2 class="mt-3 font-semibold text-ink dark:text-gray-100">{{ $viewer->name }}</h2>
                    <p class="mt-1 text-xs text-gray-400">Part of the beta.</p>
                    @if ($viewer->profile?->bio)
                        <p class="mt-3 break-words text-sm leading-6 text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::limit($viewer->profile->bio, 130) }}</p>
                    @endif
                    <div class="mt-4 grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 dark:border-gray-700">
                        <div><p class="text-xl font-semibold text-ink dark:text-gray-100">{{ $viewer->posts_count }}</p><p class="text-xs text-gray-400">Posts shared</p></div>
                        <div><p class="text-xl font-semibold text-ink dark:text-gray-100">{{ $viewer->ascents_count }}</p><p class="text-xs text-gray-400">Climbs logged</p></div>
                    </div>
                    <a href="{{ route('members.show', $viewer) }}" class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-emerald-700 hover:text-emerald-900 dark:text-emerald-400">View your profile<x-app-icon name="arrow" class="size-4" /></a>
                </div>
            </section>
            <p class="px-2 text-xs leading-6 text-gray-400">A shared sequence. A different perspective. A little encouragement. That’s Betabook.</p>
        </aside>

        <div class="min-w-0 space-y-6">
            <x-post-composer />
            <section aria-label="Community posts" class="space-y-5">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 dark:border-gray-700">
                    <nav aria-label="Feed filters" class="flex gap-5">
                        @foreach (['community' => 'Community', 'beta' => 'Beta clips', 'mine' => 'My posts'] as $value => $label)
                            <a href="{{ route('dashboard', ['feed' => $value]) }}" @if ($feed === $value) aria-current="page" @endif
                                @class(['border-b-2 px-1 pb-3 text-sm font-semibold transition', 'border-emerald-700 text-emerald-800 dark:border-emerald-400 dark:text-emerald-300' => $feed === $value, 'border-transparent text-gray-400 hover:text-gray-700 dark:hover:text-gray-200' => $feed !== $value])>{{ $label }}</a>
                        @endforeach
                    </nav>
                    <span class="hidden text-xs text-gray-400 sm:inline">Newest first</span>
                </div>
                @forelse ($posts as $post)
                    <x-post-card :post="$post" />
                @empty
                    <div class="rounded-2xl border border-dashed border-gray-300 bg-white/70 px-6 py-14 text-center dark:border-gray-700 dark:bg-gray-800/60">
                        <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-400"><x-app-icon name="mountain" class="size-8" /></span>
                        <h2 class="mt-5 text-lg font-semibold text-ink dark:text-gray-100">{{ $feed === 'beta' ? 'Every sequence starts somewhere.' : ($feed === 'mine' ? 'Your first post is a move away.' : 'Your community starts here.') }}</h2>
                        <p class="mx-auto mt-2 max-w-sm text-sm leading-6 text-gray-500 dark:text-gray-400">{{ $feed === 'beta' ? 'Share an MP4 or WebM clip to help someone find their next move.' : 'Share a recent climb, ask a question, or introduce yourself to the wall.' }}</p>
                        <a href="#new-post" class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-400">Share the first post<x-app-icon name="arrow" class="size-4" /></a>
                    </div>
                @endforelse
                {{ $posts->links() }}
            </section>
        </div>

        <aside class="hidden space-y-5 xl:block">
            <section class="rounded-2xl border border-gray-200/80 bg-white p-5 dark:border-gray-700 dark:bg-gray-800">
                <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700 dark:text-emerald-400">Your space on the wall</p>
                <h2 class="mt-3 text-sm font-semibold text-ink dark:text-gray-100">{{ __('Welcome to Betabook, :name.', ['name' => $viewer->name]) }}</h2>
                <p class="mt-2 text-xs leading-6 text-gray-400">Your email is verified and your account is ready.</p>
                <div class="mt-4 border-t border-gray-100 pt-4 dark:border-gray-700">
                    <p class="text-xs text-gray-400">Current climbing grade</p>
                    <p class="mt-1 text-2xl font-semibold text-ink dark:text-gray-100">{{ $viewer->profile?->climbing_grade ?: 'Not set yet' }}</p>
                    <a href="{{ route('profile.edit') }}#climbing-profile" class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">Complete your climbing profile<x-app-icon name="arrow" class="size-3.5" /></a>
                </div>
            </section>
            <section class="rounded-2xl bg-emerald-900 p-5 text-emerald-50">
                <x-app-icon name="mountain" class="size-8 text-emerald-300" />
                <h2 class="mt-4 text-lg font-semibold">Good beta. Better together.</h2>
                <p class="mt-2 text-sm leading-6 text-emerald-200">Share what worked, ask what didn’t, and celebrate each other’s progress.</p>
            </section>
        </aside>
    </div>
</x-app-layout>
