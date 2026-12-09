<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    videoId: { type: String, required: true },
    author: { type: String, required: true },
    inactive: Boolean,
});

const videoId = computed(() => encodeURIComponent(props.videoId));
const visible = ref(false);
const container = ref(null);
let observer;

onMounted(() => {
    if (!('IntersectionObserver' in window)) {
        visible.value = true;
        return;
    }

    // Removing the iframe stops playback when the viewer scrolls past the card.
    observer = new IntersectionObserver(([entry]) => {
        visible.value = entry.isIntersecting;
    });
    observer.observe(container.value);
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <div class="grid w-full max-w-[640px] gap-1">
        <div ref="container" class="relative aspect-video min-h-[200px] w-full overflow-hidden rounded-lg bg-black">
            <iframe
                v-if="visible && !inactive"
                :src="`https://www.youtube-nocookie.com/embed/${videoId}?playsinline=1`"
                :title="`YouTube video from ${author}'s post`"
                class="absolute inset-0 size-full"
                allow="encrypted-media; picture-in-picture"
                allowfullscreen
                referrerpolicy="strict-origin-when-cross-origin"
            ></iframe>
        </div>
        <a
            :href="`https://www.youtube.com/watch?v=${videoId}`"
            class="inline-flex min-h-11 items-center justify-self-start px-2 text-[14px] font-semibold text-route-ink hover:underline"
            target="_blank"
            rel="noopener noreferrer"
        >
            Watch on YouTube
        </a>
    </div>
</template>
