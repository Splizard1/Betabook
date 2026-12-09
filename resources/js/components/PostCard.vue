<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { climbHoldColour, climbLabel, climbLayoutHref, climbLocationLabel } from '../climbLocation.js';
import { usePostActivity } from '../usePostActivity.js';
import PostClip from './PostClip.vue';
import PostPhotoViewer from './PostPhotoViewer.vue';
import PostYouTube from './PostYouTube.vue';

const props = defineProps({
    post: { type: Object, required: true },
    detail: { type: Boolean, default: false },
    likePending: { type: Boolean, default: false },
    likeError: { type: String, default: '' },
    clipsPaused: Boolean,
});

const emit = defineEmits(['open', 'toggle-like', 'bookmark-changed']);

const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const author = computed(() => props.post.user?.name || 'Climber');
const initials = computed(() => author.value.trim().split(/\s+/u).slice(0, 2)
    .map((word) => Array.from(word)[0] ?? '').join('').toUpperCase());
const avatarUrl = computed(() => props.post.user?.profile?.profile_picture_url);
const failedAvatar = ref(null);
const failedAttachments = ref(new Set());
const photos = computed(() => props.post.media.filter((attachment) => attachment.type === 'image'));
const viewingPhoto = ref(null);
let photoTrigger = null;
const page = usePage();
const user = computed(() => page.props.auth?.user);
const { isSaved, likeKey, pendingSaves, saveErrors, toggleSave } = usePostActivity();
const saved = computed(() => isSaved(props.post));
const savePending = computed(() => pendingSaves.has(likeKey(props.post.id)));
const saveError = computed(() => saveErrors.get(likeKey(props.post.id)));
const likePrompt = computed(() => user.value ? 'Verify your email to like this post' : 'Sign in to like this post');
const likeCount = computed(() => `${props.post.likes_count} ${props.post.likes_count === 1 ? 'like' : 'likes'}`);
const heart = computed(() => props.post.liked_by_me ? '♥︎' : '♡');
const holdColour = computed(() => climbHoldColour(props.post.climb));
const locationLabel = computed(() => climbLocationLabel(props.post.climb));
const layoutHref = computed(() => climbLayoutHref(props.post.climb));
const gym = computed(() => props.post.gym ?? props.post.climb?.gym);
const gymLabel = computed(() => gym.value?.name ?? '');

function photoIndex(attachment) {
    return photos.value.findIndex((photo) => photo.id === attachment.id);
}

function toggleBookmark(event) {
    const trigger = event.currentTarget;
    toggleSave(props.post, (bookmarked) => emit('bookmark-changed', bookmarked, trigger));
}

function openPhoto(attachment, event) {
    photoTrigger = event.currentTarget;
    viewingPhoto.value = photoIndex(attachment);
}

function closePhoto() {
    viewingPhoto.value = null;
    photoTrigger?.focus({ preventScroll: true });
    photoTrigger = null;
}
</script>

<template>
    <article class="post" :class="{ 'post-detail': detail }">
        <header class="post-author flex items-center gap-3 min-w-0">
            <span class="avatar" aria-hidden="true">
                <img
                    v-if="avatarUrl && failedAvatar !== avatarUrl"
                    :key="avatarUrl"
                    :src="avatarUrl"
                    alt=""
                    loading="lazy"
                    @error="failedAvatar = avatarUrl"
                />
                <span v-else>{{ initials }}</span>
            </span>
            <div>
                <h3 v-if="detail">
                    <Link
                        v-if="post.user?.id"
                        :href="`/members/${post.user.id}`"
                        class="profile-link"
                        :aria-label="`View ${author}'s profile`"
                    >{{ author }}</Link>
                    <template v-else>{{ author }}</template>
                </h3>
                <h3 v-else>
                    <a
                        :href="`/posts/${post.id}`"
                        :aria-label="`Open post by ${author}`"
                        class="post-link"
                        @click="$emit('open', $event)"
                    >{{ author }}</a>
                </h3>
                <time v-if="post.created_at" :datetime="post.created_at">
                    {{ dateFormat.format(new Date(post.created_at)) }}
                </time>
            </div>
        </header>

        <div class="post-content grid min-w-0 gap-2">
            <div class="grid min-w-0 gap-2">
                <p v-if="post.climb || gymLabel" class="post-tags">
                    <span
                        v-if="post.is_beta_request && post.climb"
                        class="font-semibold text-weathered-ink"
                    >Beta request</span>
                    <Link
                        v-if="post.climb"
                        :href="`/climbs/${post.climb.id}`"
                        class="post-climb-link"
                        :title="post.climb.grade_system"
                        :aria-label="`Open climb ${climbLabel(post.climb)}`"
                    >
                        <span
                            v-if="holdColour"
                            class="size-2.5 shrink-0 rounded-full border border-current/60"
                            :style="{ backgroundColor: holdColour }"
                            aria-hidden="true"
                        ></span>
                        {{ climbLabel(post.climb) }}
                    </Link>
                    <span v-if="gymLabel || locationLabel" class="wrap-anywhere">
                        <Link v-if="gym?.id && gymLabel" :href="`/gyms/${gym.id}`" class="post-gym-link">{{ gymLabel }}</Link>
                        <span v-else-if="gymLabel">{{ gymLabel }}</span>
                        <span v-if="gymLabel && locationLabel" aria-hidden="true"> · </span>
                        <Link
                            v-if="layoutHref"
                            :href="layoutHref"
                            class="post-location-link"
                            title="View on layout"
                            :aria-label="`View ${climbLabel(post.climb)} on layout, ${locationLabel}`"
                        >{{ locationLabel }}</Link>
                        <span v-else-if="locationLabel">{{ locationLabel }}</span>
                    </span>
                    <span v-if="post.climb?.retired_at">Retired</span>
                </p>
                <p class="text-graphite text-[16px] leading-[1.55] wrap-anywhere whitespace-pre-wrap">{{ post.body }}</p>
            </div>

            <div v-if="post.media.length || post.youtube_video_id" class="attachments grid gap-2 my-1" :class="{ 'attachments-grid': post.media.length > 1 }">
                <template v-for="attachment in post.media" :key="attachment.id">
                    <p v-if="failedAttachments.has(attachment.id)" class="p-4 rounded-lg bg-plywood text-weathered-ink text-[14px]">
                        {{ attachment.type === 'image' ? 'Photo' : 'Video' }} unavailable
                    </p>
                    <button
                        v-else-if="attachment.type === 'image'"
                        type="button"
                        class="attachment photo-trigger"
                        :aria-label="`Open photo ${photoIndex(attachment) + 1} from ${author}'s post`"
                        aria-haspopup="dialog"
                        @click="openPhoto(attachment, $event)"
                    >
                        <img
                            :src="attachment.url"
                            alt=""
                            loading="lazy"
                            @error="failedAttachments.add(attachment.id)"
                        />
                    </button>
                    <PostClip
                        v-else
                        :key="attachment.playback_url ?? attachment.url"
                        :src="attachment.playback_url ?? attachment.url"
                        :label="`Clip from ${author}'s post`"
                        :duration-seconds="attachment.duration_seconds"
                        :inactive="clipsPaused || viewingPhoto !== null"
                        class="post-clip col-span-full"
                        @error="failedAttachments.add(attachment.id)"
                    />
                </template>
                <PostYouTube
                    v-if="post.youtube_video_id"
                    :key="post.youtube_video_id"
                    :video-id="post.youtube_video_id"
                    :author="author"
                    :inactive="clipsPaused || viewingPhoto !== null"
                    class="post-youtube col-span-full"
                />
            </div>

            <footer class="post-meta">
                <button
                    v-if="user?.emailVerified"
                    type="button"
                    class="post-like"
                    aria-label="Like post"
                    :aria-description="likeCount"
                    :aria-pressed="post.liked_by_me"
                    :aria-disabled="likePending || undefined"
                    :title="post.liked_by_me ? 'Unlike post' : 'Like post'"
                    @click="$emit('toggle-like')"
                >
                    <span class="heart" aria-hidden="true">{{ heart }}</span>
                    <span aria-hidden="true">{{ post.likes_count }}</span>
                </button>
                <Link
                    v-else
                    :href="user ? '/verify-email' : '/login'"
                    class="post-like"
                    :class="{ liked: post.liked_by_me }"
                    :aria-label="`${likePrompt}. ${likeCount}`"
                    :title="likePrompt"
                >
                    <span class="heart" aria-hidden="true">{{ heart }}</span>
                    <span aria-hidden="true">{{ post.likes_count }}</span>
                    <span v-if="detail" class="like-prompt">{{ user ? 'Verify email to like' : 'Sign in to like' }}</span>
                </Link>
                <span>{{ post.comments_count }} {{ post.comments_count === 1 ? 'comment' : 'comments' }}</span>
                <button
                    v-if="user"
                    type="button"
                    class="post-bookmark ml-auto"
                    aria-label="Save post"
                    :aria-pressed="saved"
                    :aria-disabled="savePending || undefined"
                    :title="saved ? 'Remove from saved' : 'Save post'"
                    @click="toggleBookmark"
                >
                    <svg
                        class="size-5"
                        viewBox="0 0 24 24"
                        :fill="saved ? 'currentColor' : 'none'"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M6 4h12v17l-6-4-6 4z" />
                    </svg>
                </button>
            </footer>
            <p v-if="likeError" class="like-error text-error-ink text-[14px]" role="alert">{{ likeError }}</p>
            <p v-if="saveError" class="text-[14px] text-error-ink" role="alert">{{ saveError }}</p>
        </div>
        <PostPhotoViewer
            v-if="viewingPhoto !== null"
            :photos="photos"
            :start-index="viewingPhoto"
            :author="author"
            @close="closePhoto"
        />
    </article>
</template>

<style scoped>
@reference "../../css/app.css";

.post {
    display: grid;
    grid-template-columns: minmax(0, 184px) minmax(0, 1fr);
    @apply [align-items:start] gap-6 p-6;
}

.post:not(.post-detail) {
    --post-radius: 12px;

    position: relative;
    isolation: isolate;
    border: 1px solid var(--rule);
    border-radius: var(--post-radius);
    background: var(--paper);
}

@media (hover: hover) {
    .post:not(.post-detail):hover {
        border-color: color-mix(in srgb, var(--route-ink) 32%, var(--rule));
        background: color-mix(in srgb, var(--paper) 85%, var(--route-tape));
    }
}

.post-detail {
    @apply grid-cols-1 gap-4;
}

@media (min-width: 640px) {
    
    .post:where(:not(.post-detail):has(.clip-portrait)) {
        @apply gap-y-2;

        > .post-content {
            display: contents;
        }

        > .post-content > .attachments {
            @apply col-span-full min-w-0;
        }

        > .post-content > :not(.attachments) {
            @apply col-start-2;
        }
    }
}

.avatar {
    display: grid;
    flex: 0 0 40px;
    @apply place-items-center h-10 overflow-hidden rounded-lg bg-plywood text-weathered-ink text-[12px] font-semibold;
}

.avatar img {
    @apply size-full object-cover;
}

.post-author h3 {
    @apply text-graphite text-[14px] font-semibold wrap-anywhere;
}

.post-author time,
.post-meta,
.post-tags {
    @apply text-pencil text-[13px] tabular-nums;
}

.post-meta {
    @apply flex flex-wrap items-center gap-2;
}

.post-tags {
    @apply flex flex-wrap items-center gap-x-3 gap-y-1;
}

.post-climb-link {
    @apply inline-flex items-center gap-x-1.5 py-0.5 px-2 rounded-sm bg-route-tape text-route-tape-ink font-semibold wrap-anywhere;
}

.post-link::after {
    @apply absolute z-1;
    inset: 0;
    border-radius: var(--post-radius);
    content: '';
}

.post-link:focus-visible {
    outline: none;
}

.post-link:focus-visible::after {
    outline: 2px solid var(--route-ink);
    outline-offset: -2px;
}

.post:not(.post-detail) :is(.post-like, .post-bookmark, .attachment, .post-clip, .post-youtube, .post-gym-link, .post-climb-link, .post-location-link) {
    @apply relative z-2;
}

.post-gym-link {
    @apply text-route-ink font-semibold;
}

:is(.post-gym-link, .post-location-link):hover {
    color: var(--graphite);
}

.post-climb-link:hover {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.post-like {
    @apply inline-flex items-center justify-center gap-1.5 min-w-11 min-h-11 px-1.5 rounded-md cursor-pointer;
}

.post-bookmark {
    @apply grid size-11 cursor-pointer place-items-center rounded-md;
}

.post-like:hover,
.post-bookmark:hover {
    @apply bg-plywood text-route-ink;
}

.post-like[aria-pressed='true'],
.post-bookmark[aria-pressed='true'],
.post-like.liked,
.like-prompt {
    @apply text-route-ink font-semibold;
}

:is(.post-like, .post-bookmark)[aria-disabled='true'] {
    cursor: wait;
}

.heart {
    width: 20px;
    font-family: 'Segoe UI Symbol', Arial, sans-serif;
    @apply text-[20px] leading-none text-center;
}

.attachments-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.attachment {
    @apply overflow-hidden rounded-lg bg-plywood;
    outline: 1px solid rgb(0 0 0 / 10%);
    outline-offset: -1px;
}

.attachment:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 2px;
}

.photo-trigger {
    @apply block w-full;
    cursor: zoom-in;
}

.attachment img {
    @apply block w-full max-h-[440px] object-contain;
}

@media (max-width: 639px) {
    .post {
        @apply grid-cols-1 gap-3 p-4;
    }
}
</style>
