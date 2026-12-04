<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 text-sm font-medium text-emerald-700 dark:text-emerald-400"><x-app-icon name="home" class="size-4" />Back to the community</a>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-ink dark:text-gray-100">A little more beta.</h1>
    </x-slot>
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-7 sm:px-6">
        <x-post-card :post="$post" />
        <section id="comments" class="scroll-mt-24 rounded-2xl border border-gray-200/80 bg-white p-5 sm:p-6 dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="text-lg font-semibold text-ink dark:text-gray-100">The conversation <span class="ms-1 text-sm font-normal text-gray-400">({{ $post->comments_count }})</span></h2>
                <p class="text-xs text-gray-400">Newest first</p>
            </div>
            <form method="POST" action="{{ route('posts.comments.store', $post) }}" class="mt-5">
                @csrf
                <label for="comment-body" class="sr-only">Write a comment</label>
                <textarea id="comment-body" name="body" required maxlength="2000" rows="3" placeholder="A tip, a question, or a little encouragement…"
                    class="block w-full rounded-xl border-gray-200 bg-gray-50 text-sm leading-6 focus:border-emerald-600 focus:ring-emerald-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">{{ $errors->comment->has('body') ? old('body') : '' }}</textarea>
                <x-input-error class="mt-2" :messages="$errors->comment->get('body')" />
                <div class="mt-3 flex justify-end"><x-primary-button>Add comment<x-app-icon name="comment" class="size-4" /></x-primary-button></div>
            </form>
            <div class="mt-6 divide-y divide-gray-100 dark:divide-gray-700">
                @forelse ($comments as $comment)
                    <article class="flex gap-3 py-5">
                        <a href="{{ route('members.show', $comment->user) }}" class="shrink-0"><x-member-avatar :user="$comment->user" size="sm" /></a>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <a href="{{ route('members.show', $comment->user) }}" class="text-sm font-semibold text-ink hover:text-emerald-700 dark:text-gray-100">{{ $comment->user->name }}</a>
                                <time datetime="{{ $comment->created_at->toIso8601String() }}" class="text-xs text-gray-400">{{ $comment->created_at->diffForHumans() }}</time>
                            </div>
                            <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $comment->body }}</p>
                        </div>
                        @can('delete', $comment)
                            <form method="POST" action="{{ route('posts.comments.destroy', [$post, $comment]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg p-2 text-gray-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950" aria-label="Delete your comment"><x-app-icon name="trash" class="size-4" /></button>
                            </form>
                        @endcan
                    </article>
                @empty
                    <p class="py-7 text-center text-sm text-gray-400">No comments yet. Be the first to add some beta.</p>
                @endforelse
            </div>
            {{ $comments->links() }}
        </section>
    </div>
</x-app-layout>
