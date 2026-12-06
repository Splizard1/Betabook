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
            class="gym-field"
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
                class="gym-form-error"
                role="alert"
            >
                {{ form.errors[field.key] }}
            </p>
        </div>

        <div v-if="!gym" class="gym-field gym-field-wide">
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
                class="gym-form-error"
                role="alert"
            >
                {{ form.errors.reason }}
            </p>
        </div>

        <p v-if="error" class="gym-form-error gym-field-wide" role="alert">
            {{ error }}
        </p>
        <div class="gym-form-actions gym-field-wide">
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
.gym-details-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.gym-field {
    display: grid;
    gap: 4px;
}

.gym-field-wide {
    grid-column: 1 / -1;
}

.gym-field label {
    font-size: 14px;
    font-weight: 600;
}

.gym-field label span {
    color: var(--pencil);
    font-weight: 400;
}

.gym-field :is(input, textarea) {
    min-height: 44px;
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.gym-field textarea {
    resize: vertical;
}

.gym-form-error {
    color: var(--error-ink);
    font-size: 14px;
}

.gym-form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.gym-form-actions button {
    min-height: 44px;
    padding-inline: 16px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.gym-form-actions button:hover:enabled {
    background: var(--plywood);
    cursor: pointer;
}

.gym-form-actions .gym-save {
    background: var(--route-tape);
    color: var(--route-tape-ink);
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
