<section id="new-post" class="rounded-2xl border border-gray-200/80 bg-white shadow-xs dark:border-gray-700 dark:bg-gray-800"
    x-data="{
        filename: '', previewUrl: '', mediaType: '', fileError: '',
        chooseMedia(event) {
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.filename = ''; this.previewUrl = ''; this.mediaType = ''; this.fileError = '';
            const file = event.target.files[0];
            if (!file) return;
            if (file.size > 50 * 1024 * 1024) {
                this.fileError = 'Choose a photo or video no larger than 50 MB.';
                event.target.value = '';
                return;
            }
            this.filename = file.name;
            this.mediaType = file.type.startsWith('video/') ? 'video' : 'image';
            this.previewUrl = URL.createObjectURL(file);
        },
        clearMedia() {
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.filename = ''; this.previewUrl = ''; this.fileError = ''; this.$refs.media.value = '';
        }
    }">
    <form method="POST" action="{{ route('posts.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="flex gap-3 p-5">
            <x-member-avatar :user="auth()->user()" />
            <div class="min-w-0 flex-1">
                <label for="post-body" class="block font-semibold text-ink dark:text-gray-100">What’s your next move?</label>
                <textarea id="post-body" name="body" rows="3" maxlength="5000" required
                    placeholder="Share a send, ask for beta, or bring someone along for the climb."
                    class="mt-2 block w-full resize-y rounded-xl border-gray-200 bg-gray-50 text-sm leading-6 placeholder:text-gray-400 focus:border-emerald-600 focus:ring-emerald-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">{{ old('body') }}</textarea>
                <x-input-error class="mt-2" :messages="$errors->post->get('body')" />
                <x-input-error class="mt-2" :messages="$errors->post->get('media')" />
                <p x-cloak x-show="fileError" x-text="fileError" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
            </div>
        </div>
        <template x-if="previewUrl">
            <div class="relative mx-5 mb-4 overflow-hidden rounded-xl bg-gray-100 dark:bg-gray-900">
                <template x-if="mediaType === 'image'">
                    <img :src="previewUrl" alt="Your photo attachment preview" class="max-h-80 w-full object-contain">
                </template>
                <template x-if="mediaType === 'video'">
                    <video :src="previewUrl" controls preload="metadata" class="max-h-80 w-full"></video>
                </template>
                <button type="button" @click="clearMedia()" class="absolute right-3 top-3 rounded-full bg-gray-950/70 p-2 text-white hover:bg-gray-950" aria-label="Remove attachment">
                    <x-app-icon name="close" class="size-4" />
                </button>
            </div>
        </template>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-3 dark:border-gray-700">
            <div class="min-w-0">
                <label for="post-media" class="inline-flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100 focus-within:ring-2 focus-within:ring-emerald-600 dark:text-gray-300 dark:hover:bg-gray-700">
                    <x-app-icon name="camera" class="size-4" />
                    <x-app-icon name="video" class="size-4" />
                    <span>Photo / beta video</span>
                    <input id="post-media" x-ref="media" type="file" name="media" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" @change="chooseMedia($event)" class="sr-only">
                </label>
                <p class="mt-1 text-xs text-gray-400" x-show="!filename">JPG, PNG, WebP, MP4 or WebM · up to 50 MB</p>
                <p x-cloak x-show="filename" x-text="filename" class="mt-1 max-w-60 truncate text-xs text-emerald-700 dark:text-emerald-300"></p>
            </div>
            <x-primary-button x-bind:disabled="!!fileError">Share post <x-app-icon name="arrow" class="size-4" /></x-primary-button>
        </div>
    </form>
</section>
