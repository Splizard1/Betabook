<nav x-data="{ open: false }" class="sticky top-0 z-30 border-b border-gray-200/80 bg-white/95 backdrop-blur dark:border-gray-800 dark:bg-gray-900/95" aria-label="Main navigation">
    <div class="mx-auto flex h-18 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        <a href="{{ route('dashboard') }}" class="flex shrink-0 items-center gap-2.5 rounded-lg focus-visible:outline-2 focus-visible:outline-emerald-600">
            <span class="flex size-9 items-center justify-center rounded-xl bg-emerald-800 text-white"><x-app-icon name="mountain" class="size-6" /></span>
            <span class="text-xl font-bold tracking-tight text-ink dark:text-gray-100">betabook<span class="text-emerald-600">.</span></span>
        </a>
        <div class="hidden items-center gap-1 sm:flex">
            <a href="{{ route('dashboard') }}" @class(['inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-medium', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' => request()->routeIs('dashboard', 'posts.show'), 'text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800' => ! request()->routeIs('dashboard', 'posts.show')])><x-app-icon name="home" class="size-4" />Community</a>
            <a href="{{ route('members.show', $navigationUser) }}" @class(['inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-medium', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' => request()->routeIs('members.show'), 'text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800' => ! request()->routeIs('members.show')])><x-app-icon name="user" class="size-4" />My profile</a>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('profile.edit') }}" class="hidden rounded-xl p-2.5 text-gray-400 hover:bg-gray-100 hover:text-emerald-700 sm:inline-flex dark:hover:bg-gray-800" aria-label="Account settings"><x-app-icon name="settings" /></a>
            <div class="hidden sm:block">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button type="button" class="flex items-center gap-2 rounded-full p-1 focus-visible:outline-2 focus-visible:outline-emerald-600" aria-label="Open account menu">
                            <x-member-avatar :user="$navigationUser" size="sm" />
                            <span class="max-w-28 truncate text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $navigationUser->name }}</span>
                        </button>
                    </x-slot>
                    <x-slot name="content">
                        <x-dropdown-link :href="route('members.show', $navigationUser)">My climbing profile</x-dropdown-link>
                        <x-dropdown-link :href="route('profile.edit')">Account settings</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-start text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">Log Out</button>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>
            <button type="button" @click="open = !open" x-bind:aria-expanded="open" aria-controls="mobile-navigation" class="rounded-xl p-2 text-gray-500 hover:bg-gray-100 sm:hidden dark:text-gray-300 dark:hover:bg-gray-800" aria-label="Toggle navigation">
                <x-app-icon name="menu" />
            </button>
        </div>
    </div>
    <div id="mobile-navigation" x-cloak x-show="open" class="space-y-1 border-t border-gray-100 px-4 py-3 sm:hidden dark:border-gray-800">
        <a href="{{ route('dashboard') }}" class="block rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-emerald-50 dark:hover:bg-emerald-950">Community</a>
        <a href="{{ route('members.show', $navigationUser) }}" class="block rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-emerald-50 dark:hover:bg-emerald-950">My climbing profile</a>
        <a href="{{ route('profile.edit') }}" class="block rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-emerald-50 dark:hover:bg-emerald-950">Account settings</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="block w-full rounded-xl px-3 py-2.5 text-start text-sm font-medium text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800">Log Out</button>
        </form>
    </div>
</nav>
