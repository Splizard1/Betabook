<script setup>
import { useHttp } from "@inertiajs/vue3";
import { computed, onBeforeUnmount, ref, useId } from "vue";

const props = defineProps({ gym: { type: Object, default: null } });
const emit = defineEmits(["saved", "cancel"]);
const id = useId();
const fields = [
    { key: "name", label: "Gym name", wide: true },
    { key: "address", label: "Street address", wide: true },
    { key: "city", label: "Town or city" },
    {
        key: "postcode",
        label: "UK postcode",
        maxLength: 20,
        placeholder: "e.g. SA1 2AL",
    },
    {
        key: "website",
        label: "Website",
        type: "url",
        placeholder: "https://",
        wide: true,
    },
];
const initial = Object.fromEntries(
    fields.map(({ key }) => [key, props.gym?.[key]?.trim() || null]),
);
const form = useHttp({
    ...Object.fromEntries(fields.map(({ key }) => [key, initial[key] ?? ""])),
    reason: "",
});
const error = ref("");
const details = computed(() =>
    Object.fromEntries(
        fields.map(({ key }) => [key, form[key].trim() || null]),
    ),
);
// Send only changed fields when editing so unrelated saves reuse stored values.
const changes = computed(() =>
    Object.fromEntries(
        Object.entries(details.value).filter(
            ([key, value]) => value !== initial[key],
        ),
    ),
);

// Save the gym details to the server.
async function save() {
    if (form.processing) return;

    form.clearErrors();
    error.value = "";
    try {
        const result = props.gym
            ? await form
                  .transform(() => changes.value)
                  .patch(`/api/gyms/${props.gym.id}`)
            : await form
                  .transform(() => ({
                      ...details.value,
                      reason: form.reason.trim() || null,
                  }))
                  .post("/api/gyms");

        if (result) emit("saved", result);
    } catch (exception) {
        const messages = {
            401: "Sign in again to continue.",
            403: "You do not have permission to do this.",
            409: "Verify your email before continuing.",
            419: "Your session expired. Refresh this page and try again.",
            503: "Postcode lookup is temporarily unavailable. Try again shortly.",
        };
        error.value =
            messages[exception.response?.status] ??
            "Could not save the gym details. Try again.";
    }
}

onBeforeUnmount(() => form.cancel());
</script>

<template>
    <form class="gym-details-form" @submit.prevent="save">
        <div
            v-for="field in fields"
            :key="field.key"
            class="gym-field grid gap-1"
            :class="{ 'gym-field-wide': field.wide }"
        >
            <label :for="`${id}-${field.key}`">{{ field.label }}</label>
            <input
                :id="`${id}-${field.key}`"
                v-model="form[field.key]"
                :type="field.type ?? 'text'"
                :placeholder="field.placeholder"
                :maxlength="field.maxLength ?? 255"
                :required="!gym || field.key === 'name' || field.key === 'city'"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors[field.key])"
                :aria-describedby="
                    form.errors[field.key]
                        ? `${id}-${field.key}-error`
                        : undefined
                "
                @input="form.clearErrors(field.key)"
            />
            <p
                v-if="form.errors[field.key]"
                :id="`${id}-${field.key}-error`"
                class="text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors[field.key] }}
            </p>
        </div>

        <div v-if="!gym" class="gym-field gym-field-wide grid gap-1">
            <label :for="`${id}-reason`"
                >Note for the reviewer <span>(optional)</span></label
            >
            <textarea
                :id="`${id}-reason`"
                v-model="form.reason"
                rows="3"
                maxlength="2000"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors.reason)"
                :aria-describedby="
                    form.errors.reason ? `${id}-reason-error` : undefined
                "
                @input="form.clearErrors('reason')"
            ></textarea>
            <p
                v-if="form.errors.reason"
                :id="`${id}-reason-error`"
                class="text-error-ink text-[14px]"
                role="alert"
            >
                {{ form.errors.reason }}
            </p>
        </div>

        <p v-if="error" class="gym-field-wide text-error-ink text-[14px]" role="alert">
            {{ error }}
        </p>
        <div class="gym-form-actions gym-field-wide flex flex-wrap gap-2">
            <button
                v-if="gym"
                type="button"
                :disabled="form.processing"
                @click="emit('cancel')"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="gym-save"
                :disabled="
                    form.processing ||
                    Boolean(gym && !Object.keys(changes).length)
                "
            >
                {{
                    form.processing
                        ? "Saving…"
                        : gym
                          ? "Save changes"
                          : "Submit request"
                }}
            </button>
        </div>
    </form>
</template>

<style scoped>
@reference "../../css/app.css";

.gym-details-form {
    @apply grid grid-cols-2 gap-4;
}

.gym-field-wide {
    grid-column: 1 / -1;
}

.gym-field label {
    @apply text-[14px] font-semibold;
}

.gym-field label span {
    @apply text-pencil font-normal;
}

.gym-field :is(input, textarea) {
    @apply min-h-11 w-full py-2 px-3 form-control;
}

.gym-field textarea {
    resize: vertical;
}

.gym-form-actions button {
    @apply min-h-11 px-4 rounded-md text-route-ink text-[14px] font-semibold;
}

.gym-form-actions button:hover:enabled {
    @apply bg-plywood cursor-pointer;
}

.gym-form-actions .gym-save {
    @apply bg-route-tape text-route-tape-ink;
}

.gym-form-actions .gym-save:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.gym-form-actions button:disabled {
    opacity: 0.65;
}

@media (max-width: 420px) {
    .gym-details-form {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
