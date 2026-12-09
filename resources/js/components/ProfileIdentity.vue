<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import { prepareProfilePhoto } from "../prepareProfilePhoto.js";

const props = defineProps({
    name: { type: String, required: true },
    photoUrl: { type: String, default: null },
    editable: Boolean,
});
const emit = defineEmits(["photo-saved"]);
const form = useHttp({ avatar: null });
const photoInput = ref(null);
const chooseButton = ref(null);
const previewUrl = ref("");
const savedPhotoFailed = ref(false);
const error = ref("");
const status = ref("");
const preparing = ref(false);
const maxPhotoBytes = 2 * 1024 * 1024;
let active = true;

const initials = computed(() =>
    props.name
        .trim()
        .split(/\s+/u)
        .slice(0, 2)
        .map((word) => Array.from(word)[0] ?? "")
        .join("")
        .toUpperCase(),
);
const displayedPhoto = computed(
    () => previewUrl.value || (!savedPhotoFailed.value ? props.photoUrl : null),
);
const chooseLabel = computed(() =>
    previewUrl.value
        ? "Choose another photo"
        : props.photoUrl
          ? "Change photo"
          : "Add photo",
);
const busy = computed(() => form.processing || preparing.value);

watch(
    () => props.photoUrl,
    () => {
        savedPhotoFailed.value = false;
    },
);

function clearDraft() {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
    previewUrl.value = "";
    form.avatar = null;
    form.clearErrors();
    error.value = "";
    status.value = "";
}

async function selectPhoto(event) {
    const [file] = event.target.files;
    event.target.value = "";
    if (!file || busy.value) return;

    status.value = "";
    error.value = "";
    form.clearErrors();
    if (
        file.type &&
        !["image/jpeg", "image/png", "image/webp"].includes(file.type)
    ) {
        error.value = "Choose a JPEG, PNG or WebP photo.";
        return;
    }

    preparing.value = true;
    try {
        const photo = await prepareProfilePhoto(file, maxPhotoBytes);
        if (!active) return;

        clearDraft();
        form.avatar = photo;
        previewUrl.value = URL.createObjectURL(photo);
        if (photo !== file)
            status.value = "Photo resized to fit the 2 MB limit.";
    } catch {
        if (active)
            error.value =
                "Could not prepare that photo. Try a different JPEG, PNG or WebP.";
    } finally {
        preparing.value = false;
    }
}

async function cancelPreview() {
    clearDraft();
    await nextTick();
    chooseButton.value?.focus({ preventScroll: true });
}

function photoFailed() {
    if (previewUrl.value) {
        clearDraft();
        error.value = "Could not open that photo. Try a different file.";
    } else {
        savedPhotoFailed.value = true;
    }
}

async function savePhoto() {
    if (!props.editable || !form.avatar || busy.value) return;

    error.value = "";
    form.clearErrors();
    try {
        const profile = await form.patch("/api/profile");
        if (!profile) return;

        emit("photo-saved", profile.profile_picture_url);
        await cancelPreview();
        status.value = "Profile photo updated.";
        form.defaults();
    } catch (exception) {
        const messages = {
            401: "Sign in again to update your profile photo.",
            413: "The upload was rejected for its size. Try a different photo.",
            419: "Your session has expired. Refresh the page and try again.",
        };
        error.value =
            messages[exception.response?.status] ??
            "Could not save your profile photo. Please try again.";
    }
}

onBeforeUnmount(() => {
    active = false;
    form.cancel();
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
});
</script>

<template>
    <header class="profile-identity">
        <div class="avatar-slot">
            <div class="profile-avatar">
                <img
                    v-if="displayedPhoto"
                    :key="displayedPhoto"
                    :src="displayedPhoto"
                    :alt="previewUrl ? 'Profile photo preview' : ''"
                    @error="photoFailed"
                />
                <span v-else aria-hidden="true">{{ initials }}</span>
            </div>
            <button
                v-if="editable"
                ref="chooseButton"
                type="button"
                class="choose-photo"
                :aria-label="chooseLabel"
                :title="chooseLabel"
                :disabled="busy"
                aria-describedby="photo-file-help"
                @click="photoInput?.click()"
            >
                <span aria-hidden="true">+</span>
            </button>
        </div>
        <div class="profile-heading min-w-0 self-center">
            <h1 id="member-name">{{ name }}</h1>

            <form
                v-if="editable"
                class="photo-editor"
                @submit.prevent="savePhoto"
            >
                <input
                    ref="photoInput"
                    type="file"
                    accept=".jpg,.jpeg,.png,.webp"
                    aria-label="Profile photo"
                    :disabled="busy"
                    hidden
                    @change="selectPhoto"
                />
                <div v-if="previewUrl" class="photo-actions flex flex-wrap items-center gap-y-1 gap-x-3 mt-1">
                    <button
                        type="button"
                        :disabled="busy"
                        @click="cancelPreview"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="save-photo"
                        :disabled="busy"
                        :aria-busy="form.processing"
                    >
                        {{ form.processing ? "Saving…" : "Save photo" }}
                    </button>
                </div>
                <p id="photo-file-help" class="sr-only">
                    JPEG, PNG or WebP. Larger photos are resized to fit 2 MB.
                </p>
                <p
                    v-if="form.errors.avatar || error"
                    class="text-error-ink text-[14px]"
                    role="alert"
                >
                    {{ form.errors.avatar || error }}
                </p>
                <p
                    v-if="preparing || status"
                    class="text-pencil text-[13px]"
                    role="status"
                >
                    {{ preparing ? "Preparing photo…" : status }}
                </p>
            </form>
        </div>
    </header>
</template>

<style scoped>
@reference "../../css/app.css";

.profile-identity {
    display: flex;
    flex: 1 1 auto;
    @apply min-w-0 max-w-full items-start gap-4;
}

.profile-heading h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold tracking-[-0.045em] leading-[1.1] wrap-anywhere;
}

.avatar-slot {
    position: relative;
    /* Include the profile picture width when the outer header decides where to wrap. */
    flex: none;
    width: clamp(64px, 12vw, 88px);
}

.profile-avatar {
    @apply grid aspect-square place-items-center overflow-hidden rounded-xl bg-plywood text-weathered-ink text-[24px] font-semibold;
}

.profile-avatar img {
    @apply size-full object-cover;
}

.choose-photo {
    position: absolute;
    inset-inline-end: -12px;
    inset-block-end: -12px;
    @apply grid size-11 place-items-center rounded-[50%];
}

.choose-photo span {
    @apply grid size-7 place-items-center;
    border: 2px solid var(--paper);
    @apply rounded-[50%] bg-route-tape text-route-tape-ink text-[20px] font-semibold leading-none;
}

.choose-photo:enabled {
    cursor: pointer;
}

.choose-photo:hover:enabled span {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.choose-photo:disabled {
    opacity: 0.65;
}

.photo-actions button {
    @apply min-h-11 rounded-md text-route-ink text-[14px] font-semibold;
}

.photo-actions button:enabled {
    cursor: pointer;
}

.photo-actions button:enabled:hover {
    color: var(--graphite);
}

.photo-actions button:disabled {
    opacity: 0.65;
}

.photo-actions .save-photo {
    @apply px-2.5 bg-route-tape text-route-tape-ink;
}

.photo-actions .save-photo:hover:enabled {
    color: var(--route-tape-ink);
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}
</style>
