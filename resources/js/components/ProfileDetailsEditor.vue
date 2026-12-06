<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
// A form for editing the user's profile details (bio, climbing grade and climbing since).
const props = defineProps({
    bio: { type: String, default: null },
    climbingGrade: { type: String, default: null },
});
const emit = defineEmits(["cancel", "saved"]);
const initialBio = props.bio?.trim() || null;
const initialGrade = props.climbingGrade?.trim() || null;
const form = useHttp({
    bio: props.bio ?? "",
    climbing_grade: props.climbingGrade ?? "",
});
const bioInput = ref(null);
const error = ref("");
// Send only the fields that changed, since each profile section saves independently.
const changes = computed(() => {
    const bio = form.bio.trim() || null;
    const grade = form.climbing_grade.trim() || null;

    return {
        ...(bio !== initialBio && { bio }),
        ...(grade !== initialGrade && { climbing_grade: grade }),
    };
});
const canSave = computed(
    () => Object.keys(changes.value).length > 0 && !form.processing,
);

async function save() {
    if (!canSave.value) return;
    form.clearErrors();
    error.value = "";

    try {
        const profile = await form
            .transform(() => changes.value)
            .patch("/api/profile");
        if (profile) emit("saved", profile);
    } catch (exception) {
        const messages = {
            401: "Sign in again to edit your profile.",
            419: "Your session has expired. Refresh the page and try again.",
        };
        error.value =
            messages[exception.response?.status] ??
            "Could not save your profile. Please try again.";
    }
}

onMounted(() => bioInput.value?.focus());
onBeforeUnmount(() => form.cancel());
</script>

<template>
    <form class="profile-details-editor" @submit.prevent="save">
        <div class="profile-field">
            <label for="edit-profile-bio">Bio</label>
            <textarea
                id="edit-profile-bio"
                ref="bioInput"
                v-model="form.bio"
                rows="4"
                maxlength="1000"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors.bio)"
                :aria-describedby="
                    form.errors.bio ? 'profile-bio-error' : undefined
                "
                @input="form.clearErrors('bio')"
            ></textarea>
            <p
                v-if="form.errors.bio"
                id="profile-bio-error"
                class="profile-form-error"
                role="alert"
            >
                {{ form.errors.bio }}
            </p>
        </div>

        <div class="profile-field profile-grade-field">
            <label for="edit-profile-grade">Climbing grade</label>
            <input
                id="edit-profile-grade"
                v-model="form.climbing_grade"
                type="text"
                maxlength="20"
                placeholder="e.g. V4 or 6b"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors.climbing_grade)"
                :aria-describedby="
                    form.errors.climbing_grade
                        ? 'profile-grade-error'
                        : undefined
                "
                @input="form.clearErrors('climbing_grade')"
            />
            <p
                v-if="form.errors.climbing_grade"
                id="profile-grade-error"
                class="profile-form-error"
                role="alert"
            >
                {{ form.errors.climbing_grade }}
            </p>
        </div>

        <p v-if="error" class="profile-form-error" role="alert">{{ error }}</p>
        <div class="profile-form-actions">
            <button
                type="button"
                :disabled="form.processing"
                @click="emit('cancel')"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="save-profile"
                :disabled="!canSave"
                :aria-busy="form.processing"
            >
                {{ form.processing ? "Saving…" : "Save changes" }}
            </button>
        </div>
    </form>
</template>

<style scoped>
.profile-details-editor {
    display: grid;
    gap: 12px;
    padding: 16px;
    border: 1px solid var(--rule);
    border-radius: 8px;
    background: var(--chalk);
}

.profile-field {
    display: grid;
    gap: 6px;
    font-size: 14px;
}

.profile-field label {
    font-weight: 600;
}

.profile-grade-field {
    width: min(100%, 240px);
}

.profile-field :is(textarea, input) {
    width: 100%;
    min-height: 44px;
    padding: 8px 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.profile-field textarea {
    resize: vertical;
}

.profile-field [aria-invalid="true"] {
    border-color: var(--error-ink);
}

.profile-form-error {
    color: var(--error-ink);
    font-size: 14px;
}

.profile-form-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: end;
    gap: 8px;
}

.profile-form-actions button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.profile-form-actions button:enabled {
    cursor: pointer;
}

.profile-form-actions button:disabled {
    opacity: 0.65;
}

.profile-form-actions .save-profile {
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.profile-form-actions .save-profile:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}
</style>
