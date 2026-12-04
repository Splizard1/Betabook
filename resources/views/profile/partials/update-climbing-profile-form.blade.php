<section id="climbing-profile" class="scroll-mt-24">
    <header>
        <p class="text-xs font-semibold uppercase tracking-widest text-emerald-700 dark:text-emerald-400">Your climbing identity</p>
        <h2 class="mt-2 text-lg font-semibold text-gray-900 dark:text-gray-100">A face behind the beta.</h2>
        <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">Introduce yourself to the community. These details appear on your member profile.</p>
    </header>
    <form method="POST" action="{{ route('profile.climbing.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf
        @method('PATCH')
        <div class="flex flex-wrap items-center gap-4">
            <x-member-avatar :user="$user" size="lg" />
            <div class="min-w-0 flex-1">
                <x-input-label for="avatar" value="Profile photo" />
                <input id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="mt-2 block w-full text-sm text-gray-500 file:me-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-emerald-800 dark:file:bg-emerald-950 dark:file:text-emerald-300">
                <p class="mt-2 text-xs text-gray-400">JPG, PNG or WebP · up to 2 MB</p>
                <x-input-error class="mt-2" :messages="$errors->climbingProfile->get('avatar')" />
            </div>
        </div>
        @if ($user->profile?->profile_picture_path)
            <label class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400"><input type="checkbox" name="remove_avatar" value="1" class="rounded border-gray-300 text-emerald-700 focus:ring-emerald-600">Remove my current photo</label>
        @endif
        <div>
            <x-input-label for="bio" value="About you" />
            <textarea id="bio" name="bio" rows="4" maxlength="1000" placeholder="Your favourite wall, your current project, or what brings you back to climbing."
                class="mt-2 block w-full rounded-xl border-gray-300 text-sm leading-6 focus:border-emerald-600 focus:ring-emerald-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">{{ old('bio', $user->profile?->bio) }}</textarea>
            <x-input-error class="mt-2" :messages="$errors->climbingProfile->get('bio')" />
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="climbing_grade" value="Climbing grade" />
                <x-text-input id="climbing_grade" name="climbing_grade" class="mt-2 block w-full" :value="old('climbing_grade', $user->profile?->climbing_grade)" maxlength="20" placeholder="e.g. V4 or 6b" />
                <x-input-error class="mt-2" :messages="$errors->climbingProfile->get('climbing_grade')" />
            </div>
            <div>
                <x-input-label for="climbing_since" value="Climbing since" />
                <x-text-input id="climbing_since" name="climbing_since" type="date" class="mt-2 block w-full" :value="old('climbing_since', $user->profile?->climbing_since?->format('Y-m-d'))" :max="now()->toDateString()" />
                <x-input-error class="mt-2" :messages="$errors->climbingProfile->get('climbing_since')" />
            </div>
        </div>
        <x-primary-button>Save climbing profile</x-primary-button>
    </form>
</section>
