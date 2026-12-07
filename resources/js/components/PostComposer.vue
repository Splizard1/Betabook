<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import AuthField from "./AuthField.vue";
import PostLocationPicker from "./PostLocationPicker.vue";

const props = defineProps({
    open: { type: Boolean, required: true },
    post: { type: Object, default: null },
    fixedClimb: { type: Object, default: null },
    today: { type: String, default: "" },
});
const emit = defineEmits(["cancel", "saved", "processing"]);
const originalPost = props.post;
const editing = originalPost !== null;
const formId = editing ? "edit-post-composer" : "new-post-composer";
const fixedClimb = editing ? null : props.fixedClimb;
const initialClimb = originalPost?.climb ?? fixedClimb;
const initialGym = originalPost?.gym ?? initialClimb?.gym ?? null;
const form = useHttp({ body: originalPost?.body ?? "" });
const field = ref(null);
const submitError = ref("");
const mediaError = ref("");
const photos = ref([]);
const video = ref(null);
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
        (!editing ||
            bodyChanged.value ||
            locationChanged.value ||
            hasUploads.value ||
            removedMedia.value.size > 0),
);
const errorMessage = computed(() => {
    const errors = { ...form.errors };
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
    if (!form.processing) return editing ? "Save changes" : "Publish post";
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
        <label :for="`${formId}-body`" class="composer-label">{{
            editing ? "Post text" : "Write a post"
        }}</label>
        <textarea
            :id="`${formId}-body`"
            ref="field"
            v-model="form.body"
            rows="4"
            maxlength="5000"
            :readonly="form.processing"
            :aria-invalid="Boolean(form.errors.body)"
            :aria-describedby="form.errors.body ? `${formId}-error` : undefined"
            required
        ></textarea>

        <div class="media-options">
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
        </div>
        <p :id="`${formId}-media-help`" class="media-hint">
            Up to 5 photos (5 MB each) and 1 MP4 or WebM video (50 MB, 60
            seconds).
        </p>

        <ul
            v-if="photoPreviews.length"
            class="photo-previews"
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

        <div v-if="!editing && climbId" class="climb-log-option">
            <label class="climb-log-check">
                <input
                    v-model="logClimb"
                    type="checkbox"
                    :disabled="form.processing"
                    @change="clearLogErrors"
                />
                Log this climb
            </label>

            <template v-if="logClimb">
                <div class="climb-log-fields">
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
                    <div class="climb-log-attempts">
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
                <p class="climb-log-hint">Saved to your private climb log.</p>
            </template>
        </div>

        <p
            v-if="errorMessage"
            :id="`${formId}-error`"
            class="composer-error"
            role="alert"
        >
            {{ errorMessage }}
        </p>

        <div class="composer-actions">
            <button
                type="button"
                class="composer-cancel"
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

.composer textarea[aria-invalid="true"] {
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

.climb-log-option {
    display: grid;
    gap: 8px;
    border-top: 1px solid var(--rule);
}

.climb-log-check {
    display: inline-flex;
    width: fit-content;
    min-height: 44px;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 600;
}

.climb-log-check input {
    width: 18px;
    height: 18px;
    accent-color: var(--route-ink);
}

.climb-log-fields {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 8px 16px;
}

.climb-log-attempts {
    width: 128px;
    max-width: 100%;
}

.climb-log-hint {
    color: var(--pencil);
    font-size: 14px;
    text-wrap: pretty;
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
