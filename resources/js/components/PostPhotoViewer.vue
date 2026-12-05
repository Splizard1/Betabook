<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    photos: { type: Array, required: true },
    startIndex: { type: Number, required: true },
    author: { type: String, required: true },
});
const emit = defineEmits(['close']);
const dialog = ref(null);
const index = ref(props.startIndex);
const photo = computed(() => props.photos[index.value]);
const failed = ref(false);

function move(offset) {
    const next = index.value + offset;
    if (next < 0 || next >= props.photos.length) return;

    failed.value = false;
    index.value = next;
}

function close() {
    dialog.value.close();
    emit('close');
}

onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => {
    if (dialog.value.open) dialog.value.close();
});
</script>

<template>
    <dialog
        ref="dialog"
        class="photo-viewer"
        :aria-label="`Photos from ${author}'s post`"
        @cancel.stop.prevent="close"
        @click.self="close"
        @keydown.left.stop.prevent="move(-1)"
        @keydown.right.stop.prevent="move(1)"
    >
        <div>
            <header class="photo-controls">
                <p v-if="photos.length > 1" class="photo-count" role="status">{{ index + 1 }} of {{ photos.length }}</p>
                <button type="button" class="photo-close" autofocus @click="close">Close</button>
            </header>

            <div class="photo-stage">
                <p v-if="failed || !photo" role="status">Photo unavailable</p>
                <img
                    v-else
                    :key="photo.id"
                    :src="photo.url"
                    :alt="`Photo ${index + 1} from ${author}'s post`"
                    @error="failed = true"
                />
            </div>

            <footer v-if="photos.length > 1" class="photo-controls">
                <button type="button" :disabled="index === 0" @click="move(-1)">Previous</button>
                <button type="button" :disabled="index === photos.length - 1" @click="move(1)">Next</button>
            </footer>
        </div>
    </dialog>
</template>

<style scoped>
:global(html:has(.photo-viewer[open])) {
    overflow: hidden;
}

.photo-viewer {
    width: min(100% - 24px, 1100px);
    max-height: calc(100dvh - 24px);
    margin: auto;
    padding: 0;
    overflow: auto;
    overscroll-behavior: contain;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    color: var(--graphite);
}

.photo-viewer::backdrop {
    background: rgb(18 21 16 / 82%);
}

.photo-controls {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 4px 12px;
}

.photo-count {
    color: var(--pencil);
    font-size: 14px;
}

.photo-close {
    margin-left: auto;
}

.photo-controls button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.photo-controls button:enabled:hover {
    background: var(--plywood);
    cursor: pointer;
}

.photo-controls button:disabled {
    opacity: 0.55;
}

.photo-stage {
    display: grid;
    min-height: min(42dvh, 240px);
    place-items: center;
    background: #151814;
    color: #f7f5ef;
}

.photo-stage img {
    display: block;
    max-width: 100%;
    max-height: calc(100dvh - 132px);
    object-fit: contain;
}
</style>
