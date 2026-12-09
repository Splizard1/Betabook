<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import PostLocationPicker from "./PostLocationPicker.vue";
const props = defineProps({
    bio: { type: String, default: null },
    climbingGrade: { type: String, default: null },
    climbingSince: { type: String, default: null },
    mainGym: { type: Object, default: null },
});
const emit = defineEmits(["cancel", "saved"]);
const initialBio = props.bio?.trim() || null;
const initialGrade = props.climbingGrade?.trim() || null;
const initialMonth = props.climbingSince?.slice(5, 7) ?? "";
const initialYear = props.climbingSince?.slice(0, 4) ?? "";
const initialMainGym = props.mainGym?.id ?? null;
const months = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December",
];
const form = useHttp({
    bio: props.bio ?? "",
    climbing_grade: props.climbingGrade ?? "",
    climbing_month: initialMonth,
    climbing_year: initialYear,
    main_gym_id: initialMainGym,
});
const bioInput = ref(null);
const monthInput = ref(null);
const error = ref("");
// Send only the fields that changed, since each profile section saves independently.
const changes = computed(() => {
    const bio = form.bio.trim() || null;
    const grade = form.climbing_grade.trim() || null;
    const { climbing_month: month, climbing_year: year } = form;

    return {
        ...(bio !== initialBio && { bio }),
        ...(grade !== initialGrade && { climbing_grade: grade }),
        // Preserve the original day unless the member changes the month or year.
        ...((month !== initialMonth || year !== initialYear) && {
            climbing_since: month && year ? `${year}-${month}-01` : null,
        }),
        ...(form.main_gym_id !== initialMainGym && {
            main_gym_id: form.main_gym_id,
        }),
    };
});
const canSave = computed(
    () => Object.keys(changes.value).length > 0 && !form.processing,
);

function clearClimbingSince() {
    form.climbing_month = "";
    form.climbing_year = "";
    form.clearErrors("climbing_since");
    monthInput.value?.focus();
}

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
        <div class="profile-field grid gap-1.5 text-[14px]">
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
                class="text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.bio }}
            </p>
        </div>

        <div class="profile-field profile-short-field grid gap-1.5 text-[14px]">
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
                class="text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.climbing_grade }}
            </p>
        </div>

        <fieldset class="profile-field profile-month-field grid gap-1.5 text-[14px]">
            <legend>Climbing since</legend>
            <div class="profile-month-controls">
                <div class="profile-field grid gap-1.5 text-[14px]">
                    <label for="edit-profile-month">Month</label>
                    <select
                        id="edit-profile-month"
                        ref="monthInput"
                        v-model="form.climbing_month"
                        :required="Boolean(form.climbing_year)"
                        :disabled="form.processing"
                        :aria-invalid="Boolean(form.errors.climbing_since)"
                        :aria-describedby="form.errors.climbing_since ? 'profile-since-error' : undefined"
                        @change="form.clearErrors('climbing_since')"
                    >
                        <option value="">Choose month</option>
                        <option
                            v-for="(month, index) in months"
                            :key="month"
                            :value="String(index + 1).padStart(2, '0')"
                        >{{ month }}</option>
                    </select>
                </div>
                <div class="profile-field grid gap-1.5 text-[14px]">
                    <label for="edit-profile-year">Year</label>
                    <input
                        id="edit-profile-year"
                        v-model="form.climbing_year"
                        type="text"
                        inputmode="numeric"
                        pattern="[1-9][0-9]{3}"
                        maxlength="4"
                        placeholder="YYYY"
                        :required="Boolean(form.climbing_month)"
                        :readonly="form.processing"
                        :aria-invalid="Boolean(form.errors.climbing_since)"
                        :aria-describedby="form.errors.climbing_since ? 'profile-since-error' : undefined"
                        @input="form.clearErrors('climbing_since')"
                    />
                </div>
            </div>
            <p
                v-if="form.errors.climbing_since"
                id="profile-since-error"
                class="text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.climbing_since }}
            </p>
            <button
                v-if="form.climbing_month || form.climbing_year"
                type="button"
                class="clear-profile-date"
                :disabled="form.processing"
                @click="clearClimbingSince"
            >Clear date</button>
        </fieldset>

        <fieldset class="profile-field profile-gym-field grid gap-1.5 text-[14px]">
            <legend>Climbs at</legend>
            <PostLocationPicker
                v-model:gym-id="form.main_gym_id"
                :initial-gym="mainGym"
                :disabled="form.processing"
                gym-only
                postcode-search
                @update:gym-id="form.clearErrors('main_gym_id')"
            />
            <p v-if="form.errors.main_gym_id" class="text-error-ink text-[14px]" role="alert">
                {{ form.errors.main_gym_id }}
            </p>
        </fieldset>

        <p v-if="error" class="text-error-ink text-[14px]" role="alert">{{ error }}</p>
        <div class="profile-form-actions flex flex-wrap [justify-content:end] gap-2">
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
@reference "../../css/app.css";

.profile-details-editor {
    @apply grid gap-3 p-4 border border-rule;
    @apply rounded-lg bg-chalk;
}

.profile-field :is(label, legend) {
    font-weight: 600;
}

.profile-short-field {
    width: min(100%, 240px);
}

.profile-month-field,
.profile-gym-field {
    width: min(100%, 320px);
    min-width: 0;
}

.profile-month-controls {
    display: grid;
    grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
    gap: 8px;
}

.profile-month-controls label {
    @apply text-pencil font-normal;
}

.profile-field :is(textarea, input, select) {
    @apply w-full min-h-11 py-2 px-3 form-control;
}

.profile-field textarea {
    resize: vertical;
}

.profile-field [aria-invalid="true"] {
    border-color: var(--error-ink);
}

.clear-profile-date {
    @apply justify-self-start min-h-11 rounded-sm text-route-ink font-semibold cursor-pointer;
}

.clear-profile-date:enabled:hover {
    color: var(--graphite);
}

.clear-profile-date:disabled {
    @apply opacity-65 cursor-default;
}

.profile-form-actions button {
    @apply min-h-11 px-3 rounded-md text-route-ink text-[14px] font-semibold;
}

.profile-form-actions button:enabled {
    cursor: pointer;
}

.profile-form-actions button:disabled {
    opacity: 0.65;
}

.profile-form-actions .save-profile {
    @apply bg-route-tape text-route-tape-ink;
}

.profile-form-actions .save-profile:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}
</style>
