<script>
let activeVideo = null;
</script>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";

const props = defineProps({
    src: { type: String, required: true },
    label: { type: String, required: true },
    durationSeconds: { type: Number, default: null },
    inactive: Boolean,
});
const emit = defineEmits(["error"]);
const video = ref(null);
const preloadMetadata = ref(false);
const aspectRatio = ref(16 / 9);
const duration = ref(0);
const position = ref(0);
const canSeek = ref(false);
const playing = ref(false);
const muted = ref(true);
const buffering = ref(false);
const playError = ref(false);
let observer;

const progress = computed(() =>
    duration.value ? Math.min(100, (position.value / duration.value) * 100) : 0,
);
const secondsLeft = computed(() =>
    Math.max(
        0,
        (duration.value || props.durationSeconds || 0) - position.value,
    ),
);

function timeLabel(seconds) {
    const whole = Math.max(0, Math.floor(seconds));
    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, "0")}`;
}

function readMetadata() {
    const clip = video.value;
    duration.value = Number.isFinite(clip.duration) ? clip.duration : 0;
    if (clip.videoWidth && clip.videoHeight)
        aspectRatio.value = clip.videoWidth / clip.videoHeight;
    readProgress();
}

function readProgress() {
    const clip = video.value;
    position.value = clip.currentTime;
    const ranges = clip.seekable;
    // dont need to send whole video to, just need to know if it can seek
    canSeek.value = ranges.length > 0 && ranges.end(ranges.length - 1) > 0;
}

async function togglePlayback() {
    const clip = video.value;
    if (props.inactive) return;
    if (!clip.paused) {
        clip.pause();
        return;
    }

    playError.value = false;
    buffering.value = clip.readyState < HTMLMediaElement.HAVE_FUTURE_DATA;
    try {
        await clip.play();
    } catch (error) {
        buffering.value = false;
        if (error.name !== "AbortError") playError.value = true;
    }
}

function onPlay() {
    // A clip can also be open in the post overlay while its feed card is mounted.
    if (activeVideo !== video.value) activeVideo?.pause();
    activeVideo = video.value;
    playing.value = true;
}

function onPause() {
    if (activeVideo === video.value) activeVideo = null;
    playing.value = false;
    buffering.value = false;
}

function toggleSound() {
    video.value.muted = !video.value.muted;
}

function seek(event) {
    video.value.currentTime = Number(event.target.value);
    position.value = video.value.currentTime;
}

watch(
    () => props.inactive,
    (inactive) => {
        if (inactive) video.value?.pause();
    },
);

onMounted(() => {
    if (!("IntersectionObserver" in window)) {
        preloadMetadata.value = true;
        return;
    }

    observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) preloadMetadata.value = true;
        if (!entry.isIntersecting) video.value?.pause();
    });
    observer.observe(video.value);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    video.value?.pause();
    onPause();
});
</script>

<template>
    <div
        class="clip"
        role="group"
        :aria-label="label"
        :style="{ '--clip-ratio': aspectRatio }"
    >
        <video
            ref="video"
            :src="src"
            :preload="preloadMetadata ? 'metadata' : 'none'"
            muted
            playsinline
            @loadedmetadata="readMetadata"
            @durationchange="readMetadata"
            @progress="readProgress"
            @timeupdate="readProgress"
            @volumechange="muted = video.muted"
            @play="onPlay"
            @playing="buffering = false"
            @waiting="buffering = playing"
            @pause="onPause"
            @ended="onPause"
            @error="emit('error')"
        ></video>

        <button
            type="button"
            class="clip-toggle"
            :class="{ 'clip-playing': playing }"
            :aria-label="playing ? 'Pause clip' : 'Play clip'"
            @click="togglePlayback"
        >
            <span class="clip-play-icon" aria-hidden="true"></span>
        </button>

        <p v-if="buffering || playError" class="clip-status" role="status">
            {{
                playError
                    ? "Could not play the clip. Tap to retry."
                    : "Loading clip…"
            }}
        </p>

        <div class="clip-controls">
            <span
                v-if="duration || durationSeconds"
                class="clip-time"
                aria-hidden="true"
                >{{ timeLabel(Math.ceil(secondsLeft)) }}</span
            >
            <button type="button" class="clip-sound" @click="toggleSound">
                {{ muted ? "Unmute" : "Mute" }}
            </button>
            <input
                class="clip-progress"
                type="range"
                min="0"
                :max="duration || 1"
                step="0.01"
                :value="position"
                :style="{ '--clip-progress': `${progress}%` }"
                :disabled="!duration || !canSeek"
                aria-label="Clip position"
                :aria-valuetext="`${timeLabel(position)} of ${timeLabel(duration)}`"
                @input="seek"
            />
        </div>
    </div>
</template>

<style scoped>
.clip {
    --clip-max-height: min(500px, 68dvh);
    --clip-ink: #f7f5ef;
    --clip-surface: #151814;

    position: relative;
    width: min(
        100%,
        max(144px, calc(var(--clip-max-height) * var(--clip-ratio)))
    );
    min-height: 120px;
    max-height: var(--clip-max-height);
    aspect-ratio: var(--clip-ratio);
    margin-inline: auto;
    overflow: hidden;
    border-radius: 8px;
    background: var(--clip-surface);
    color: var(--clip-ink);
}

.clip video,
.clip-toggle {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
}

.clip video {
    object-fit: contain;
}

.clip-toggle {
    display: grid;
    place-items: center;
    cursor: pointer;
}

.clip-toggle:focus-visible {
    outline: 2px solid var(--route-tape);
    outline-offset: -4px;
}

.clip-play-icon {
    display: grid;
    width: 52px;
    height: 52px;
    place-items: center;
    border-radius: 50%;
    background: rgb(21 24 20 / 78%);
}

.clip-play-icon::after {
    width: 0;
    height: 0;
    margin-left: 3px;
    border-block: 9px solid transparent;
    border-inline-start: 14px solid var(--clip-ink);
    content: "";
}

.clip-playing .clip-play-icon {
    visibility: hidden;
}

.clip-playing:focus-visible .clip-play-icon {
    visibility: visible;
}

.clip-playing:focus-visible .clip-play-icon::after {
    width: 14px;
    height: 16px;
    margin: 0;
    border: 0;
    border-inline: 4px solid var(--clip-ink);
}

.clip-controls {
    position: absolute;
    inset: auto 0 0;
    display: grid;
    grid-template-columns: 1fr auto;
    align-items: center;
    gap: 0 8px;
    padding-inline: 12px;
    background: linear-gradient(transparent, rgb(21 24 20 / 82%));
    pointer-events: none;
}

.clip-time {
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.clip-controls .clip-sound,
.clip-progress {
    pointer-events: auto;
}

.clip-controls :is(button, input):focus-visible {
    outline-color: var(--route-tape);
    outline-offset: 0;
}

.clip-sound {
    grid-column: 2;
    min-height: 44px;
    padding-inline: 6px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.clip-progress {
    appearance: none;
    grid-column: 1 / -1;
    width: 100%;
    height: 24px;
    margin: 0;
    background: linear-gradient(
            to right,
            var(--route-tape) var(--clip-progress),
            rgb(247 245 239 / 35%) var(--clip-progress)
        )
        center / 100% 3px no-repeat;
    cursor: pointer;
}

.clip-progress:disabled {
    cursor: default;
}

.clip-progress::-webkit-slider-thumb {
    appearance: none;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--route-tape);
}

.clip-progress::-moz-range-thumb {
    width: 8px;
    height: 8px;
    border: 0;
    border-radius: 50%;
    background: var(--route-tape);
}

.clip-progress:disabled::-webkit-slider-thumb {
    opacity: 0;
}

.clip-progress:disabled::-moz-range-thumb {
    opacity: 0;
}

.clip-status {
    position: absolute;
    inset: 12px 12px auto;
    width: fit-content;
    max-width: calc(100% - 24px);
    padding: 4px 8px;
    border-radius: 4px;
    background: rgb(21 24 20 / 78%);
    font-size: 12px;
    pointer-events: none;
}
</style>
