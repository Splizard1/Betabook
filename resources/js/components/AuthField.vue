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
    <div class="grid gap-2">
        <label :for="name" class="text-[14px] font-semibold">{{ label }}</label>
        <input
            :id="name"
            v-model="value"
            :name="name"
            class="form-control min-h-11 min-w-0 px-3 py-2 aria-invalid:border-error-ink"
            v-bind="$attrs"
            :aria-invalid="Boolean(error)"
            :aria-describedby="description"
            :required="required"
        />
        <p v-if="hint" :id="`${name}-hint`" class="text-[14px] text-pretty text-weathered-ink">{{ hint }}</p>
        <p v-if="error" :id="`${name}-error`" class="text-[14px] text-pretty text-error-ink" role="alert">{{ error }}</p>
    </div>
</template>
