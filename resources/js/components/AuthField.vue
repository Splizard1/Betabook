<script setup>
import { computed } from 'vue';

defineOptions({ inheritAttrs: false });

const value = defineModel({ type: [String, Number], required: true });
const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
    required: { type: Boolean, default: true },
});
const description = computed(() => [
    props.hint && `${props.name}-hint`,
    props.error && `${props.name}-error`,
].filter(Boolean).join(' ') || undefined);
</script>

<template>
    <div class="field">
        <label :for="name">{{ label }}</label>
        <input
            :id="name"
            v-model="value"
            :name="name"
            v-bind="$attrs"
            :aria-invalid="Boolean(error)"
            :aria-describedby="description"
            :required="required"
        />
        <p v-if="hint" :id="`${name}-hint`" class="field-hint">{{ hint }}</p>
        <p v-if="error" :id="`${name}-error`" class="field-error" role="alert">{{ error }}</p>
    </div>
</template>

<style scoped>
.field {
    display: grid;
    gap: 8px;
}

.field label {
    font-size: 14px;
    font-weight: 600;
}

.field input {
    min-width: 0;
    min-height: 44px;
    padding: 8px 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.field input[aria-invalid='true'] {
    border-color: var(--error-ink);
}

.field-hint,
.field-error {
    font-size: 14px;
    text-wrap: pretty;
}

.field-hint {
    color: var(--weathered-ink);
}

.field-error {
    color: var(--error-ink);
}
</style>
