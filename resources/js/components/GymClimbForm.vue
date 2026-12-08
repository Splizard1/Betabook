<script setup>
import { useHttp } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, useId } from 'vue';

const props = defineProps({
    gymId: { type: Number, required: true },
    climb: { type: Object, default: null },
});
const emit = defineEmits(['saved', 'cancel']);
const id = useId();
const fields = [
    { key: 'grade', label: 'Grade', maxLength: 20, placeholder: 'e.g. V5', required: true },
    { key: 'grade_system', label: 'Grade system', maxLength: 30, placeholder: 'e.g. V-scale', required: true },
    { key: 'colour', label: 'Hold colour', maxLength: 50, placeholder: 'e.g. Red' },
];
const initial = Object.fromEntries(fields.map(({ key }) => [key, props.climb?.[key]?.trim() ?? '']));
const form = useHttp(initial);
const error = ref('');
const changes = computed(() => Object.fromEntries(fields
    .map(({ key }) => [key, form[key].trim()])
    .filter(([key, value]) => !props.climb || value !== initial[key])
    .map(([key, value]) => [key, key === 'colour' && value === '' ? null : value])));

async function saveClimb(event) {
    if (form.processing) return;

    const place = !props.climb && event.submitter?.value === 'place';
    error.value = '';
    form.clearErrors();

    try {
        // Keep existing values, when a field was left alone.
        const request = form.transform(() => changes.value);
        const saved = props.climb
            ? await request.patch(`/api/climbs/${props.climb.id}`)
            : await request.post(`/api/gyms/${props.gymId}/climbs`);

        if (saved) emit('saved', saved, place);
    } catch (exception) {
        const messages = {
            401: 'Sign in again to manage climbs.',
            403: 'You do not have permission to manage climbs at this gym.',
            404: 'This gym or climb is no longer available.',
            409: 'Verify your email before managing climbs.',
            419: 'Your session expired. Refresh the page and try again.',
        };
        error.value = messages[exception.response?.status] ?? 'Could not save the climb. Try again.';
    }
}

onBeforeUnmount(() => form.cancel());
</script>

<template>
    <form class="gym-climb-form" @submit.prevent="saveClimb">
        <div v-for="field in fields" :key="field.key" class="climb-field">
            <label :for="`${id}-${field.key}`">{{ field.label }} <span v-if="!field.required">(optional)</span></label>
            <input
                :id="`${id}-${field.key}`"
                v-model="form[field.key]"
                :maxlength="field.maxLength"
                :placeholder="field.placeholder"
                :required="field.required"
                :readonly="form.processing"
                :aria-invalid="Boolean(form.errors[field.key])"
                :aria-describedby="form.errors[field.key] ? `${id}-${field.key}-error` : undefined"
                @input="form.clearErrors(field.key)"
            />
            <p v-if="form.errors[field.key]" :id="`${id}-${field.key}-error`" class="form-error" role="alert">{{ form.errors[field.key] }}</p>
        </div>

        <p v-if="error" class="form-error form-wide" role="alert">{{ error }}</p>
        <div class="climb-form-actions form-wide">
            <button
                type="submit"
                class="climb-save"
                :disabled="form.processing || Boolean(climb && !Object.keys(changes).length)"
            >{{ form.processing ? 'Saving…' : climb ? 'Save changes' : 'Add climb' }}</button>
            <button v-if="!climb" type="submit" value="place" :disabled="form.processing">Add and place</button>
            <button type="button" :disabled="form.processing" @click="emit('cancel')">Cancel</button>
        </div>
    </form>
</template>

<style scoped>
.gym-climb-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(160px, 100%), 1fr));
    gap: 12px;
}

.climb-field {
    display: grid;
    align-content: start;
    gap: 4px;
}

.climb-field label,
.climb-form-actions button {
    font-size: 14px;
    font-weight: 600;
}

.climb-field label span {
    color: var(--pencil);
    font-weight: 400;
}

.climb-field input {
    min-width: 0;
    min-height: 44px;
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.form-wide {
    grid-column: 1 / -1;
}

.form-error {
    color: var(--error-ink);
    font-size: 14px;
}

.climb-form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 4px;
}

.climb-form-actions button {
    min-height: 44px;
    padding-inline: 16px;
    border-radius: 6px;
    color: var(--route-ink);
}

.climb-form-actions button:hover:enabled {
    background: var(--plywood);
    cursor: pointer;
}

.climb-form-actions .climb-save {
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.climb-form-actions .climb-save:hover:enabled {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.climb-form-actions button:disabled {
    opacity: 0.65;
}
</style>
