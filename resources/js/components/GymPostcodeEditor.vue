<script setup>
import { useHttp } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    gymId: { type: Number, required: true },
    postcode: { type: String, default: null },
});
const emit = defineEmits(['saved']);
const form = useHttp({ postcode: props.postcode ?? '' });
const editor = ref(null);
const summary = ref(null);
const error = ref('');
const status = ref('');

async function savePostcode() {
    if (form.processing) return;

    error.value = '';
    status.value = '';
    form.clearErrors();

    try {
        const gym = await form.transform(({ postcode }) => ({ postcode: postcode.trim() || null }))
            .patch(`/api/gyms/${props.gymId}`);
        if (!gym) return;

        form.postcode = gym.postcode ?? '';
        emit('saved', gym.postcode);
        status.value = gym.postcode ? 'Postcode saved.' : 'Postcode removed.';
        editor.value.open = false;
        summary.value.focus({ preventScroll: true });
    } catch (exception) {
        const messages = {
            401: 'Sign in again to edit this gym.',
            403: 'You need verified gym owner or admin access to edit this gym.',
            419: 'Your session has expired. Refresh the page and try again.',
            503: 'Postcode lookup is temporarily unavailable. Try again shortly.',
        };
        error.value = messages[exception.response?.status] ?? 'Could not save the gym postcode. Try again.';
    }
}

onBeforeUnmount(() => form.cancel());
</script>

<template>
    <details ref="editor" class="postcode-editor">
        <summary ref="summary">{{ postcode ? 'Edit gym postcode' : 'Set gym postcode' }}</summary>
        <form @submit.prevent="savePostcode">
            <label for="edit-gym-postcode">UK postcode</label>
            <div class="postcode-fields">
                <input
                    id="edit-gym-postcode"
                    v-model="form.postcode"
                    maxlength="20"
                    :readonly="form.processing"
                    :aria-invalid="Boolean(form.errors.postcode)"
                    aria-describedby="gym-postcode-help"
                    @input="form.clearErrors('postcode')"
                />
                <button type="submit" :disabled="form.processing || form.postcode.trim() === (postcode ?? '')">Save postcode</button>
            </div>
            <p id="gym-postcode-help">{{ postcode ? 'Leave blank to remove this gym from nearby searches.' : 'Adding a postcode makes this gym appear in nearby searches.' }}</p>
            <p v-if="form.errors.postcode || error" class="postcode-error" role="alert">{{ form.errors.postcode || error }}</p>
        </form>
    </details>
    <p v-if="status" class="postcode-status" role="status">{{ status }}</p>
</template>

<style scoped>
.postcode-editor {
    margin-top: 4px;
    font-size: 14px;
}

.postcode-editor summary {
    width: fit-content;
    padding-block: 12px;
    color: var(--route-ink);
    font-weight: 600;
    cursor: pointer;
}

.postcode-editor summary:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 4px;
}

.postcode-editor label {
    font-weight: 600;
}

.postcode-fields {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-block: 4px 8px;
}

.postcode-fields input {
    width: 128px;
    min-height: 44px;
    padding-inline: 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
    font-size: 16px;
}

.postcode-fields button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-weight: 600;
}

.postcode-fields button:enabled {
    cursor: pointer;
}

.postcode-fields button:hover:enabled {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.postcode-fields button:disabled {
    opacity: 0.65;
}

.postcode-editor p,
.postcode-status {
    color: var(--pencil);
    font-size: 14px;
}

.postcode-editor .postcode-error {
    margin-top: 4px;
    color: var(--error-ink);
}
</style>
