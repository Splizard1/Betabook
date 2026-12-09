<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import AuthField from "./AuthField.vue";
import PostLocationPicker from "./PostLocationPicker.vue";

const props = defineProps({
    open: { type: Boolean, required: true },
    post: { type: Object, default: null },
    fixedClimb: { type: Object, default: null },
    betaRequest: { type: Boolean, default: false },
    today: { type: String, default: "" },
});
const emit = defineEmits(["cancel", "saved", "processing"]);
const originalPost = props.post;
const editing = originalPost !== null;
const formId = editing ? "edit-post-composer" : "new-post-composer";
const fixedClimb = editing ? null : props.fixedClimb;
const askingForBeta = fixedClimb !== null && props.betaRequest;
const initialClimb = originalPost?.climb ?? fixedClimb;
const initialGym = originalPost?.gym ?? initialClimb?.gym ?? null;
const form = useHttp({ body: originalPost?.body ?? "" });
const field = ref(null);
const submitError = ref("");
const mediaError = ref("");
const photos = ref([]);
const video = ref(null);
const initialYoutubeUrl = originalPost?.youtube_video_id
    ? `https://www.youtube.com/watch?v=${originalPost.youtube_video_id}`
    : "";
const youtubeUrl = ref(initialYoutubeUrl);
const showYoutube = ref(Boolean(initialYoutubeUrl));
const youtubeButton = ref(null);
const gymId = ref(initialGym?.id ?? null);
const climbId = ref(initialClimb?.id ?? null);
const logClimb = ref(false);
const logDate = ref(props.today);
const sent = ref(false);
const attempts = ref("");
const pickerVersion = ref(0);
const removedMedia = ref(new Set());
const keptMedia = computed(() =>
    (originalPost?.media ?? []).filter(
        (media) => !removedMedia.value.has(media.id),
    ),
);
const photoPreviews = computed(() => [
    ...keptMedia.value.filter((media) => media.type === "image"),
    ...photos.value,
]);
const savedVideo = computed(() =>
    keptMedia.value.find((media) => media.type === "video"),
);
const videoPreview = computed(() => video.value ?? savedVideo.value);
const youtubeChanged = computed(() => youtubeUrl.value.trim() !== initialYoutubeUrl);
const bodyChanged = computed(
    () => form.body.trim() !== (originalPost?.body ?? "").trim(),
);
const locationChanged = computed(
    () =>
        gymId.value !== (initialGym?.id ?? null) ||
        climbId.value !== (initialClimb?.id ?? null),
);
const hasUploads = computed(
    () => photos.value.length > 0 || Boolean(video.value),
);
const canSave = computed(
    () =>
        form.body.trim() &&
        (!showYoutube.value || youtubeUrl.value.trim()) &&
        (!editing ||
            bodyChanged.value ||
            locationChanged.value ||
            youtubeChanged.value ||
            hasUploads.value ||
            removedMedia.value.size > 0),
);
const errorMessage = computed(() => {
    const errors = { ...form.errors };
    if (showYoutube.value) delete errors.youtube_url;
    if (logClimb.value) {
        delete errors["climb_log.completed_on"];
        delete errors["climb_log.attempts"];
    }

    return (
        Object.values(errors)[0] ||
        (form.hasErrors ? "" : submitError.value) ||
        mediaError.value
    );
});
const saveLabel = computed(() => {
    if (!form.processing) {
        if (editing) return "Save changes";
        return askingForBeta ? "Post request" : "Publish post";
    }
    if (form.progress && form.progress.percentage < 100 && hasUploads.value) {
        return `Uploading ${form.progress.percentage}%…`;
    }
    return editing ? "Saving…" : "Publishing…";
});
const megabyte = 1024 * 1024;
const maxPhotos = 5;

watch(
    () => props.open,
    async (open) => {
        if (!open) return;

        // The textarea needs to be visible before it can receive focus.
        await nextTick();
        field.value?.focus();
    },
    { immediate: true },
);

watch(
    () => form.processing,
    (processing) => emit("processing", processing),
    { flush: "sync" },
);

// Logging requires a fresh choice when the tagged climb changes.
watch(climbId, resetClimbLog);

function clearLogErrors() {
    form.clearErrors(
        "climb_log",
        "climb_log.completed_on",
        "climb_log.sent",
        "climb_log.attempts",
    );
}

function resetClimbLog() {
    logClimb.value = false;
    logDate.value = props.today;
    sent.value = false;
    attempts.value = "";
    clearLogErrors();
}

function addPhotos(event) {
    const files = Array.from(event.target.files);
    event.target.value = "";
    clearPhotoErrors();

    if (photoPreviews.value.length + files.length > maxPhotos) {
        mediaError.value = "You can attach up to 5 photos per post.";
        return;
    }

    if (files.some((file) => file.size > 5 * megabyte)) {
        mediaError.value = "Each photo must be 5 MB or smaller.";
        return;
    }

    photos.value.push(
        ...files.map((file) => ({ file, url: URL.createObjectURL(file) })),
    );
}

function removePhoto(photo) {
    if (photo.file) {
        photos.value = photos.value.filter((draft) => draft.url !== photo.url);
        URL.revokeObjectURL(photo.url);
    } else {
        removedMedia.value.add(photo.id);
    }
    clearPhotoErrors();
}

function clearPhotoErrors() {
    mediaError.value = "";
    form.clearErrors(
        "photos",
        "remove_media_ids",
        ...Object.keys(form.errors).filter(
            (field) =>
                field.startsWith("photos.") ||
                field.startsWith("remove_media_ids."),
        ),
    );
}

function addVideo(event) {
    const [file] = event.target.files;
    event.target.value = "";
    if (!file) return;

    mediaError.value = "";
    form.clearErrors("video");
    if (file.size > 50 * megabyte) {
        mediaError.value = "Your video must be 50 MB or smaller.";
        return;
    }

    clearDraftVideo();
    video.value = { file, url: URL.createObjectURL(file) };
}

function removeVideo() {
    if (video.value) {
        clearDraftVideo();
    } else {
        removedMedia.value.add(savedVideo.value.id);
    }
    mediaError.value = "";
    form.clearErrors("video", "remove_media_ids");
}

async function addYoutube(event) {
    const composer = event.currentTarget.form;
    showYoutube.value = true;
    await nextTick();
    composer.elements.namedItem(`${formId}-youtube-url`)?.focus();
}

async function removeYoutube() {
    showYoutube.value = false;
    youtubeUrl.value = "";
    form.clearErrors("youtube_url");
    await nextTick();
    youtubeButton.value?.focus();
}

function clearDraftVideo() {
    if (video.value) URL.revokeObjectURL(video.value.url);
    video.value = null;
}

function clearMedia() {
    // Preview URLs are temporary and only needed while a file is attached.
    photos.value.forEach((photo) => URL.revokeObjectURL(photo.url));
    photos.value = [];
    clearDraftVideo();
}

onBeforeUnmount(clearMedia);

async function save() {
    if (!canSave.value || form.processing) return;

    submitError.value = "";
    mediaError.value = "";
    form.clearErrors();
    const shouldLog = !editing && climbId.value !== null && logClimb.value;

    try {
        form.transform(({ body }) => {
            const payload = {};
            if (!editing || bodyChanged.value) payload.body = body.trim();
            if (askingForBeta) payload.is_beta_request = true;
            if (fixedClimb || locationChanged.value) {
                // Explicit nulls clear tags. Omitted tags retain their saved values.
                payload.gym_id = gymId.value;
                payload.climb_id = climbId.value;
            }
            if (shouldLog) {
                payload.climb_log = {
                    completed_on: logDate.value,
                    sent: sent.value,
                    attempts: attempts.value === "" ? null : attempts.value,
                };
            }
            if (photos.value.length)
                payload.photos = photos.value.map((photo) => photo.file);
            if (video.value) payload.video = video.value.file;
            if (youtubeChanged.value) payload.youtube_url = youtubeUrl.value.trim() || null;
            if (removedMedia.value.size)
                payload.remove_media_ids = [...removedMedia.value];
            return payload;
        });
        const post = editing
            ? await form.patch(`/api/posts/${originalPost.id}`)
            : await form.post("/api/posts");
        if (!post) return;

        if (!editing) {
            form.body = "";
            form.defaults();
            clearMedia();
            showYoutube.value = false;
            youtubeUrl.value = "";
            resetClimbLog();
            gymId.value = initialGym?.id ?? null;
            climbId.value = initialClimb?.id ?? null;
            pickerVersion.value++;
        }
        emit("saved", post, shouldLog);
    } catch (error) {
        const messages = {
            401: "Your session has expired. Sign in again to save your post.",
            403: "You don’t have permission to edit this post.",
            404: "This post is no longer available.",
            409: "Verify your email to save your post.",
            413: "These attachments are too large to upload together. Try removing a file.",
            419: "Your session has expired. Refresh the page and try again.",
        };
        const fallback = editing
            ? "Could not save your changes."
            : "Could not publish your post.";
        submitError.value =
            messages[error.response?.status] ?? `${fallback} Please try again.`;
    }
}
</script>

<template>
    <form v-show="open" :id="formId" class="composer" @submit.prevent="save">
        <label :for="`${formId}-body`" class="text-[16px] font-semibold">{{
            askingForBeta ? "What would you like help with?" : editing ? "Post text" : "Write a post"
        }}</label>
        <textarea
            :id="`${formId}-body`"
            ref="field"
            v-model="form.body"
            rows="4"
            maxlength="5000"
            :placeholder="askingForBeta ? 'Which move are you stuck on?' : undefined"
            :readonly="form.processing"
            :aria-invalid="Boolean(form.errors.body)"
            :aria-describedby="form.errors.body ? `${formId}-error` : undefined"
            required
        ></textarea>

        <div class="media-options flex flex-wrap gap-2">
            <input
                :id="`${formId}-photos`"
                class="sr-only"
                type="file"
                accept=".jpg,.jpeg,.png,.webp"
                multiple
                :disabled="form.processing || photoPreviews.length >= maxPhotos"
                :aria-describedby="`${formId}-media-help`"
                @change="addPhotos"
            />
            <label :for="`${formId}-photos`" class="media-control"
                >Add photos{{
                    photoPreviews.length
                        ? ` (${photoPreviews.length}/${maxPhotos})`
                        : ""
                }}</label
            >
            <template v-if="!showYoutube">
                <input
                    :id="`${formId}-video`"
                    class="sr-only"
                    type="file"
                    accept=".mp4,.webm"
                    :disabled="form.processing"
                    :aria-describedby="`${formId}-media-help`"
                    @change="addVideo"
                />
                <label :for="`${formId}-video`" class="media-control">{{
                    videoPreview ? "Replace video" : "Add video"
                }}</label>
                <button
                    v-if="!videoPreview"
                    ref="youtubeButton"
                    type="button"
                    class="media-control hover:bg-plywood disabled:opacity-65"
                    :disabled="form.processing"
                    @click="addYoutube"
                >
                    Add YouTube link
                </button>
            </template>
        </div>
        <p :id="`${formId}-media-help`" class="text-pencil text-[13px]">
            Upload up to 5 photos (5 MB each) and one MP4 or WebM video (50 MB, 60 seconds).
        </p>

        <div v-if="showYoutube" class="grid gap-2">
            <AuthField
                v-model="youtubeUrl"
                :name="`${formId}-youtube-url`"
                label="YouTube video link"
                type="url"
                maxlength="2048"
                placeholder="https://youtu.be/…"
                :readonly="form.processing"
                :error="form.errors.youtube_url"
                @input="form.clearErrors('youtube_url')"
            />
            <button
                type="button"
                class="media-control justify-self-start hover:bg-plywood disabled:opacity-65"
                :disabled="form.processing"
                @click="removeYoutube"
            >
                Remove YouTube link
            </button>
        </div>

        <ul
            v-if="photoPreviews.length"
            class="flex flex-wrap gap-2"
            aria-label="Attached photos"
        >
            <li
                v-for="(photo, index) in photoPreviews"
                :key="photo.id ?? photo.url"
                class="photo-preview"
            >
                <img
                    :src="photo.url"
                    :alt="photo.file?.name ?? `Attached photo ${index + 1}`"
                />
                <button
                    type="button"
                    class="remove-photo"
                    :aria-label="`Remove photo ${index + 1}`"
                    :disabled="form.processing"
                    @click="removePhoto(photo)"
                >
                    ×
                </button>
            </li>
        </ul>
        <div v-if="videoPreview" class="video-preview">
            <video
                :src="videoPreview.playback_url ?? videoPreview.url"
                :aria-label="videoPreview.file?.name ?? 'Attached video'"
                controls
                playsinline
                preload="metadata"
            ></video>
            <button
                type="button"
                :disabled="form.processing"
                @click="removeVideo"
            >
                {{
                    video && savedVideo ? "Remove replacement" : "Remove video"
                }}
            </button>
        </div>

        <PostLocationPicker
            v-if="!fixedClimb"
            :key="pickerVersion"
            v-model="climbId"
            v-model:gym-id="gymId"
            :initial-gym="initialGym"
            :initial-climb="initialClimb"
            :disabled="form.processing"
            @update:model-value="form.clearErrors('climb_id')"
            @update:gym-id="form.clearErrors('gym_id')"
        />

        <div v-if="!editing && climbId" class="grid gap-2 border-t border-t-rule">
            <label class="climb-log-check">
                <input
                    v-model="logClimb"
                    type="checkbox"
                    :disabled="form.processing"
                    @change="clearLogErrors"
                />
                {{ askingForBeta ? "Also log my attempt privately" : "Log this climb" }}
            </label>

            <template v-if="logClimb">
                <div class="flex flex-wrap [align-items:end] gap-y-2 gap-x-4">
                    <AuthField
                        v-model="logDate"
                        :name="`${formId}-log-date`"
                        :label="sent ? 'Date sent' : 'Date attempted'"
                        type="date"
                        :max="today"
                        :readonly="form.processing"
                        :error="form.errors['climb_log.completed_on']"
                        @input="form.clearErrors('climb_log.completed_on')"
                    />
                    <div class="w-32 max-w-full">
                        <AuthField
                            v-model="attempts"
                            :name="`${formId}-log-attempts`"
                            label="Attempts (optional)"
                            type="number"
                            min="1"
                            max="999"
                            step="1"
                            :required="false"
                            :readonly="form.processing"
                            :error="form.errors['climb_log.attempts']"
                            @input="form.clearErrors('climb_log.attempts')"
                        />
                    </div>
                    <label class="climb-log-check">
                        <input
                            v-model="sent"
                            type="checkbox"
                            :disabled="form.processing"
                        />
                        Sent
                    </label>
                </div>
                <p class="text-pencil text-[14px] text-pretty">Saved to your private climb log.</p>
            </template>
        </div>

        <p
            v-if="errorMessage"
            :id="`${formId}-error`"
            class="text-error-ink text-[14px]"
            role="alert"
        >
            {{ errorMessage }}
        </p>

        <div class="composer-actions flex [justify-content:end] gap-2">
            <button
                type="button"
                class="composer-cancel text-route-ink"
                :disabled="form.processing"
                @click="emit('cancel')"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="composer-publish"
                :disabled="form.processing || !canSave"
                :aria-busy="form.processing"
            >
                {{ saveLabel }}
            </button>
        </div>
    </form>
</template>

<style scoped>
@reference "../../css/app.css";

.composer {
    @apply grid gap-3 mb-3 p-5 border border-rule;
    @apply rounded-xl bg-paper;
}

.composer textarea {
    @apply w-full min-h-26 py-2 px-3 resize-y form-control;
}

.composer textarea[aria-invalid="true"] {
    border-color: var(--error-ink);
}

.media-control {
    @apply inline-flex items-center min-h-11 px-3 border border-rule;
    @apply rounded-md text-route-ink text-[14px] font-semibold cursor-pointer;
}

.media-options input:enabled + label:hover {
    background: var(--plywood);
}

.media-options input:focus-visible + label {
    outline: 2px solid var(--route-ink);
    outline-offset: 2px;
}

.media-options input:disabled + label {
    @apply opacity-65 cursor-default;
}

.photo-preview {
    @apply relative w-24 h-20;
}

.photo-preview img,
.video-preview video {
    @apply block w-full rounded-md bg-plywood;
}

.photo-preview img {
    @apply h-full object-cover;
}

.remove-photo {
    @apply absolute top-1 right-1 size-11 border border-rule;
    @apply rounded-md bg-paper text-[22px] leading-none;
}

.video-preview video {
    @apply max-w-[320px] max-h-[200px];
}

.video-preview button {
    @apply min-h-11 px-2 rounded-md text-route-ink text-[14px] font-semibold;
}

:is(.remove-photo, .video-preview button):hover:enabled {
    @apply bg-plywood cursor-pointer;
}

.climb-log-check {
    @apply inline-flex w-fit min-h-11 items-center gap-2 text-[14px] font-semibold;
}

.climb-log-check input {
    @apply size-4.5;
    accent-color: var(--route-ink);
}

.composer-actions button {
    @apply min-h-11 px-3 rounded-md text-[14px] font-semibold;
}

.composer-actions button:enabled {
    cursor: pointer;
}

.composer-actions button:disabled {
    opacity: 0.65;
}

.composer-cancel:hover:enabled {
    background: var(--plywood);
}

.composer-publish {
    @apply bg-route-tape text-route-tape-ink;
}

.composer-publish:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

@media (max-width: 639px) {
    .composer {
        padding: 16px;
    }
}
</style>
