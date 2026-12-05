<script setup>
import { useHttp } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import PostLocationPicker from './PostLocationPicker.vue';

const props = defineProps({
    open: { type: Boolean, required: true },
});
const emit = defineEmits(['cancel', 'published']);
const form = useHttp({ body: '' });
const field = ref(null);
const submitError = ref('');
const mediaError = ref('');
const photos = ref([]);
const video = ref(null);
const gymId = ref(null);
const climbId = ref(null);
const pickerVersion = ref(0);
const errorMessage = computed(() => Object.values(form.errors)[0] || submitError.value || mediaError.value);
const publishLabel = computed(() => {
    if (!form.processing) return 'Publish post';
    if (form.progress && form.progress.percentage < 100 && (photos.value.length || video.value)) {
        return `Uploading ${form.progress.percentage}%…`;
    }
    return 'Publishing…';
});
const megabyte = 1024 * 1024;
const maxPhotos = 5;

watch(() => props.open, async (open) => {
    if (!open) return;

    // The textarea needs to be visible before it can receive focus.
    await nextTick();
    field.value?.focus();
});

function addPhotos(event) {
    const files = Array.from(event.target.files);
    event.target.value = '';
    clearPhotoErrors();

    if (photos.value.length + files.length > maxPhotos) {
        mediaError.value = 'You can attach up to 5 photos per post.';
        return;
    }

    if (files.some((file) => file.size > 5 * megabyte)) {
        mediaError.value = 'Each photo must be 5 MB or smaller.';
        return;
    }

    photos.value.push(...files.map((file) => ({ file, url: URL.createObjectURL(file) })));
}

function removePhoto(index) {
    const [photo] = photos.value.splice(index, 1);
    URL.revokeObjectURL(photo.url);
    clearPhotoErrors();
}

function clearPhotoErrors() {
    mediaError.value = '';
    form.clearErrors('photos', ...Object.keys(form.errors).filter((field) => field.startsWith('photos.')));
}

function addVideo(event) {
    const [file] = event.target.files;
    event.target.value = '';
    if (!file) return;

    mediaError.value = '';
    form.clearErrors('video');
    if (file.size > 50 * megabyte) {
        mediaError.value = 'Your video must be 50 MB or smaller.';
        return;
    }

    removeVideo();
    video.value = { file, url: URL.createObjectURL(file) };
}

function removeVideo() {
    if (video.value) URL.revokeObjectURL(video.value.url);
    video.value = null;
    mediaError.value = '';
    form.clearErrors('video');
}

function clearMedia() {
    // Preview URLs are temporary and only needed while a file is attached.
    photos.value.forEach((photo) => URL.revokeObjectURL(photo.url));
    photos.value = [];
    removeVideo();
}

onBeforeUnmount(clearMedia);

async function publish() {
    if (!form.body.trim() || form.processing) return;

    submitError.value = '';
    mediaError.value = '';
    form.clearErrors();

    try {
        const post = await form.transform(({ body }) => ({
            body: body.trim(),
            ...(gymId.value && { gym_id: gymId.value }),
            ...(climbId.value && { climb_id: climbId.value }),
            ...(photos.value.length && { photos: photos.value.map((photo) => photo.file) }),
            ...(video.value && { video: video.value.file }),
        })).post('/api/posts');
        if (!post) return;

        form.body = '';
        form.defaults();
        clearMedia();
        gymId.value = null;
        climbId.value = null;
        pickerVersion.value++;
        emit('published', post);
    } catch (error) {
        const messages = {
            401: 'Your session has expired. Sign in again to publish your post.',
            409: 'Verify your email to publish a post.',
            413: 'These attachments are too large to upload together. Try removing a file.',
            419: 'Your session has expired. Refresh the page and try again.',
        };
        submitError.value = messages[error.response?.status] ?? 'Could not publish your post. Please try again.';
    }
}
</script>

<template>
    <form v-show="open" id="new-post-composer" class="composer" @submit.prevent="publish">
        <label for="post-draft" class="composer-label">Write a post</label>
        <textarea
            id="post-draft"
            ref="field"
            v-model="form.body"
            rows="4"
            maxlength="5000"
            :readonly="form.processing"
            :aria-invalid="Boolean(form.errors.body)"
            :aria-describedby="form.errors.body ? 'post-submit-error' : undefined"
            required
        ></textarea>

        <div class="media-options">
            <input
                id="post-photos"
                class="sr-only"
                type="file"
                accept=".jpg,.jpeg,.png,.webp"
                multiple
                :disabled="form.processing || photos.length >= maxPhotos"
                aria-describedby="post-media-help"
                @change="addPhotos"
            />
            <label for="post-photos" class="media-control">Add photos{{ photos.length ? ` (${photos.length}/5)` : '' }}</label>
            <input
                id="post-video"
                class="sr-only"
                type="file"
                accept=".mp4,.webm"
                :disabled="form.processing"
                aria-describedby="post-media-help"
                @change="addVideo"
            />
            <label for="post-video" class="media-control">{{ video ? 'Replace video' : 'Add video' }}</label>
        </div>
        <p id="post-media-help" class="media-hint">
            Up to 5 photos (5 MB each) and 1 MP4 or WebM video (50 MB, 60 seconds).
        </p>

        <ul v-if="photos.length" class="photo-previews" aria-label="Attached photos">
            <li v-for="(photo, index) in photos" :key="photo.url" class="photo-preview">
                <img :src="photo.url" :alt="photo.file.name" />
                <button
                    type="button"
                    class="remove-photo"
                    :aria-label="`Remove photo ${index + 1}: ${photo.file.name}`"
                    :disabled="form.processing"
                    @click="removePhoto(index)"
                >×</button>
            </li>
        </ul>
        <div v-if="video" class="video-preview">
            <video :src="video.url" :aria-label="video.file.name" controls playsinline preload="metadata"></video>
            <button type="button" :disabled="form.processing" @click="removeVideo">Remove video</button>
        </div>

        <PostLocationPicker
            :key="pickerVersion"
            v-model="climbId"
            v-model:gym-id="gymId"
            :disabled="form.processing"
            @update:model-value="form.clearErrors('climb_id')"
            @update:gym-id="form.clearErrors('gym_id')"
        />

        <p v-if="errorMessage" id="post-submit-error" class="composer-error" role="alert">
            {{ errorMessage }}
        </p>

        <div class="composer-actions">
            <button type="button" class="composer-cancel" :disabled="form.processing" @click="emit('cancel')">Cancel</button>
            <button type="submit" class="composer-publish" :disabled="form.processing || !form.body.trim()" :aria-busy="form.processing">
                {{ publishLabel }}
            </button>
        </div>
    </form>
</template>

<style scoped>
.composer {
    display: grid;
    gap: 12px;
    margin-bottom: 12px;
    padding: 20px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.composer-label {
    font-size: 16px;
    font-weight: 600;
}

.composer textarea {
    width: 100%;
    min-height: 104px;
    padding: 8px 12px;
    resize: vertical;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.composer textarea[aria-invalid='true'] {
    border-color: var(--error-ink);
}

.media-options {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.media-control {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    padding-inline: 12px;
    border: 1px solid var(--rule);
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.media-options input:enabled + label:hover {
    background: var(--plywood);
}

.media-options input:focus-visible + label {
    outline: 2px solid var(--route-ink);
    outline-offset: 2px;
}

.media-options input:disabled + label {
    opacity: 0.65;
    cursor: default;
}

.media-hint {
    color: var(--pencil);
    font-size: 13px;
}

.photo-previews {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.photo-preview {
    position: relative;
    width: 96px;
    height: 80px;
}

.photo-preview img,
.video-preview video {
    display: block;
    width: 100%;
    border-radius: 6px;
    background: var(--plywood);
}

.photo-preview img {
    height: 100%;
    object-fit: cover;
}

.remove-photo {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 44px;
    height: 44px;
    border: 1px solid var(--rule);
    border-radius: 6px;
    background: var(--paper);
    font-size: 22px;
    line-height: 1;
}

.video-preview video {
    max-width: 320px;
    max-height: 200px;
}

.video-preview button {
    min-height: 44px;
    padding-inline: 8px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

:is(.remove-photo, .video-preview button):hover:enabled {
    background: var(--plywood);
    cursor: pointer;
}

.composer-error {
    color: var(--error-ink);
    font-size: 14px;
}

.composer-actions {
    display: flex;
    justify-content: end;
    gap: 8px;
}

.composer-actions button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 600;
}

.composer-actions button:enabled {
    cursor: pointer;
}

.composer-actions button:disabled {
    opacity: 0.65;
}

.composer-cancel {
    color: var(--route-ink);
}

.composer-cancel:hover:enabled {
    background: var(--plywood);
}

.composer-publish {
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.composer-publish:hover:enabled {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

@media (max-width: 639px) {
    .composer {
        padding: 16px;
    }
}
</style>
