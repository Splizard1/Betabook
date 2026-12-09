<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, onBeforeUnmount, ref } from "vue";
import PostLocationPicker from "./PostLocationPicker.vue";

const props = defineProps({
    today: { type: String, required: true },
    entry: { type: Object, default: null },
    fixedClimb: { type: Object, default: null },
});
const emit = defineEmits(["saved", "cancel"]);
const initial = {
    climb_id: props.entry?.climb_id ?? props.fixedClimb?.id ?? null,
    completed_on: props.entry ? (props.entry.completed_on ?? "") : props.today,
    sent: props.entry?.sent ?? Boolean(props.entry),
    attempts: props.entry?.attempts ?? "",
    notes: props.entry?.notes ?? "",
};
const form = useHttp(initial);
const error = ref("");
const maxAttempts = 999;
// An existing count can stay as it was when editing another field.
const attemptsLimit = computed(() =>
    form.attempts === initial.attempts
        ? Math.max(maxAttempts, initial.attempts)
        : maxAttempts,
);

function payload(data) {
    // Keep existing values, when a field was left alone.
    const fields = Object.fromEntries(
        Object.entries(data).filter(
            ([key, value]) => !props.entry || value !== initial[key],
        ),
    );
    if ("attempts" in fields && fields.attempts === "") fields.attempts = null;
    if ("notes" in fields) fields.notes = fields.notes.trim() || null;
    if (!props.entry) delete fields.climb_id;

    return fields;
}

async function saveEntry() {
    if (form.processing) return;

    error.value = "";
    form.clearErrors();
    if (!form.climb_id) {
        form.setError("climb_id", "Choose a climb to log.");
        return;
    }

    try {
        const request = form.transform(payload);
        const saved = props.entry
            ? await request.patch(`/api/ascents/${props.entry.id}`)
            : await request.post(`/api/climbs/${form.climb_id}/ascents`);

        if (saved) emit("saved", saved);
    } catch (exception) {
        const messages = {
            401: "Sign in again to save this entry.",
            403: "You can only edit your own log entries.",
            404: "This climb or log entry is no longer available.",
            419: "Your session expired. Refresh the page and try again.",
        };
        error.value =
            messages[exception.response?.status] ??
            "Could not save this entry. Try again.";
    }
}

onBeforeUnmount(() => form.cancel());
</script>

<template>
    <form class="climb-log-form" @submit.prevent="saveEntry">
        <div v-if="!fixedClimb" class="climb-selection">
            <PostLocationPicker
                v-model="form.climb_id"
                :initial-gym="entry?.climb?.gym ?? null"
                :initial-climb="entry?.climb ?? null"
                :disabled="form.processing"
                climb-required
                @update:model-value="form.clearErrors('climb_id')"
            />
            <p v-if="form.errors.climb_id" class="log-error mt-1 text-error-ink text-[14px]" role="alert">
                {{ form.errors.climb_id }}
            </p>
        </div>

        <div class="form-wide">
            <label for="climb-sent" class="send-option">
                <input
                    id="climb-sent"
                    v-model="form.sent"
                    type="checkbox"
                    :disabled="form.processing"
                    :aria-invalid="Boolean(form.errors.sent)"
                    :aria-describedby="form.errors.sent ? 'climb-sent-hint climb-sent-error' : 'climb-sent-hint'"
                    @change="form.clearErrors('sent')"
                />
                Sent
            </label>
            <p id="climb-sent-hint" class="text-pencil text-[14px] text-pretty">
                Check this if you completed the climb. Only sends count toward gym leaderboards.
            </p>
            <p v-if="form.errors.sent" id="climb-sent-error" class="log-error mt-1 text-error-ink text-[14px]" role="alert">
                {{ form.errors.sent }}
            </p>
        </div>

        <div>
            <label for="climb-completed-on">{{ form.sent ? "Date sent" : "Date attempted" }}</label>
            <input
                id="climb-completed-on"
                v-model="form.completed_on"
                type="date"
                :max="today"
                :required="!entry || Boolean(entry.completed_on)"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors.completed_on)"
                :aria-describedby="
                    form.errors.completed_on ? 'completed-on-error' : undefined
                "
                @input="form.clearErrors('completed_on')"
            />
            <p
                v-if="form.errors.completed_on"
                id="completed-on-error"
                class="log-error mt-1 text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.completed_on }}
            </p>
        </div>
        <div>
            <label for="climb-attempts">Attempts <span>(optional)</span></label>
            <input
                id="climb-attempts"
                v-model.number="form.attempts"
                type="number"
                min="1"
                :max="attemptsLimit"
                step="1"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors.attempts)"
                :aria-describedby="
                    form.errors.attempts ? 'attempts-error' : undefined
                "
                @input="form.clearErrors('attempts')"
            />
            <p
                v-if="form.errors.attempts"
                id="attempts-error"
                class="log-error mt-1 text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.attempts }}
            </p>
        </div>
        <div class="climb-notes">
            <label for="climb-notes">Notes <span>(optional)</span></label>
            <textarea
                id="climb-notes"
                v-model="form.notes"
                rows="4"
                maxlength="5000"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors.notes)"
                :aria-describedby="
                    form.errors.notes ? 'notes-error' : undefined
                "
                @input="form.clearErrors('notes')"
            ></textarea>
            <p
                v-if="form.errors.notes"
                id="notes-error"
                class="log-error mt-1 text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.notes }}
            </p>
        </div>

        <p v-if="error" class="log-error form-wide mt-1 text-error-ink text-[14px]" role="alert">{{ error }}</p>
        <div class="log-form-actions form-wide flex flex-wrap gap-2">
            <button
                type="submit"
                class="save-entry"
                :disabled="form.processing || Boolean(entry && !form.isDirty)"
            >
                {{
                    form.processing
                        ? "Saving…"
                        : entry
                          ? "Save changes"
                          : "Log climb"
                }}
            </button>
            <button
                type="button"
                :disabled="form.processing"
                @click="emit('cancel')"
            >
                Cancel
            </button>
        </div>
    </form>
</template>

<style scoped>
@reference "../../css/app.css";

.climb-log-form {
    @apply grid grid-cols-2 gap-4;
}

.climb-log-form > div {
    min-width: 0;
}

.climb-selection,
.climb-notes,
.form-wide {
    grid-column: 1 / -1;
}

.climb-log-form > div > label {
    @apply block mb-1 text-[14px] font-semibold;
}

.climb-log-form label span {
    @apply text-pencil font-normal;
}

.climb-log-form .send-option {
    @apply flex items-center gap-2 min-h-11 w-fit mb-0;
}

.send-option input {
    @apply size-4.5;
    accent-color: var(--route-ink);
}

.climb-log-form > div > :is(input, textarea) {
    @apply w-full min-w-0 min-h-11 py-2 px-3 form-control;
}

.climb-log-form textarea {
    resize: vertical;
}

.log-form-actions button {
    @apply min-h-11 px-4 rounded-md text-route-ink text-[14px] font-semibold;
}

.log-form-actions button:enabled:hover {
    @apply bg-plywood cursor-pointer;
}

.log-form-actions .save-entry {
    @apply bg-route-tape text-route-tape-ink;
}

.log-form-actions .save-entry:enabled:hover {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.log-form-actions button:disabled {
    opacity: 0.65;
}

@media (max-width: 420px) {
    .climb-log-form {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
