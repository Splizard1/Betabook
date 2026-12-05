<script setup>
import { useHttp } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, required: true },
});
const emit = defineEmits(['cancel', 'published']);
const form = useHttp({ body: '' });
const field = ref(null);
const submitError = ref('');

watch(() => props.open, async (open) => {
    if (!open) return;

    // The textarea needs to be visible before it can receive focus.
    await nextTick();
    field.value?.focus();
});

async function publish() {
    if (!form.body.trim() || form.processing) return;

    submitError.value = '';
    form.clearErrors();

    try {
        const post = await form.transform((data) => ({ body: data.body.trim() })).post('/api/posts');
        form.reset();
        emit('published', post);
    } catch (error) {
        if (form.errors.body) return;

        const messages = {
            401: 'Your session has expired. Sign in again to publish your post.',
            409: 'Verify your email to publish a post.',
            419: 'Your session has expired. Refresh the page and try again.',
        };
        submitError.value = messages[error.response?.status] ?? 'Could not publish your post. Please try again.';
    }
}
</script>

<template>
    <form v-show="open" id="new-post-composer" class="composer" @submit.prevent="publish">
        <label for="post-draft">Write a post</label>
        <textarea
            id="post-draft"
            ref="field"
            v-model="form.body"
            rows="4"
            maxlength="5000"
            :readonly="form.processing"
            :aria-invalid="Boolean(form.errors.body)"
            :aria-describedby="form.errors.body || submitError ? 'post-submit-error' : undefined"
            required
        ></textarea>
        <p v-if="form.errors.body || submitError" id="post-submit-error" class="composer-error" role="alert">
            {{ form.errors.body || submitError }}
        </p>

        <div class="composer-actions">
            <button type="button" class="composer-cancel" :disabled="form.processing" @click="emit('cancel')">Cancel</button>
            <button type="submit" class="composer-publish" :disabled="form.processing || !form.body.trim()" :aria-busy="form.processing">
                {{ form.processing ? 'Publishing…' : 'Publish post' }}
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

.composer label {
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

.composer textarea[aria-invalid='true'] {
    border-color: var(--error-ink);
}

.composer-error {
    color: var(--error-ink);
    font-size: 14px;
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
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

@media (max-width: 639px) {
    .composer {
        padding: 16px;
    }
}
</style>
