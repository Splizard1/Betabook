<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { climbLayoutHref, climbLocationLabel } from '../climbLocation.js';
import PostClip from './PostClip.vue';
import PostPhotoViewer from './PostPhotoViewer.vue';

const props = defineProps({
    post: { type: Object, required: true },
    detail: { type: Boolean, default: false },
    likePending: { type: Boolean, default: false },
    likeError: { type: String, default: '' },
    clipsPaused: Boolean,
});

defineEmits(['open', 'toggle-like']);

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
const likePrompt = computed(() => user.value ? 'Verify your email to like this post' : 'Sign in to like this post');
const likeCount = computed(() => `${props.post.likes_count} ${props.post.likes_count === 1 ? 'like' : 'likes'}`);
const heart = computed(() => props.post.liked_by_me ? '♥︎' : '♡');
const climbLabel = computed(() => props.post.climb && [
    props.post.climb.grade, props.post.climb.colour, `#${props.post.climb.id}`,
].filter(Boolean).join(' · '));
const locationLabel = computed(() => climbLocationLabel(props.post.climb));
const layoutHref = computed(() => climbLayoutHref(props.post.climb));
const gym = computed(() => props.post.gym ?? props.post.climb?.gym);
const gymLabel = computed(() => [gym.value?.name, gym.value?.city].filter(Boolean).join(' · '));

function photoIndex(attachment) {
    return photos.value.findIndex((photo) => photo.id === attachment.id);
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
        <header class="post-author">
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

        <div class="post-content">
            <p v-if="post.climb || gymLabel" class="climb">
                <Link
                    v-if="post.climb"
                    :href="`/climbs/${post.climb.id}`"
                    class="post-climb-link"
                    :title="post.climb.grade_system"
                    :aria-label="`Open climb ${climbLabel}`"
                >{{ climbLabel }}</Link>
                <Link v-if="layoutHref" :href="layoutHref" class="post-location-link" :aria-label="`View ${climbLabel} on layout, ${locationLabel}`">{{ locationLabel }}</Link>
                <span v-else-if="locationLabel">{{ locationLabel }}</span>
                <Link v-if="gym?.id && gymLabel" :href="`/gyms/${gym.id}`" class="post-gym-link">{{ gymLabel }}</Link>
                <span v-else-if="gymLabel">{{ gymLabel }}</span>
                <span v-if="post.climb?.retired_at">Retired</span>
            </p>

            <p class="post-body">{{ post.body }}</p>

            <div v-if="post.media.length" class="attachments" :class="{ 'attachments-grid': post.media.length > 1 }">
                <template v-for="attachment in post.media" :key="attachment.id">
                    <p v-if="failedAttachments.has(attachment.id)" class="attachment-error">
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
                        class="post-clip"
                        @error="failedAttachments.add(attachment.id)"
                    />
                </template>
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
            </footer>
            <p v-if="likeError" class="like-error" role="alert">{{ likeError }}</p>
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
.post {
    display: grid;
    grid-template-columns: minmax(0, 184px) minmax(0, 1fr);
    align-items: start;
    gap: 24px;
    padding: 24px;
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

.post-author {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.post-detail {
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
}

.avatar {
    display: grid;
    flex: 0 0 40px;
    place-items: center;
    height: 40px;
    overflow: hidden;
    border-radius: 8px;
    background: var(--plywood);
    color: var(--weathered-ink);
    font-size: 12px;
    font-weight: 600;
}

.avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.post-author h3 {
    color: var(--graphite);
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.post-author time,
.post-meta,
.climb {
    color: var(--pencil);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
}

.post-content {
    display: grid;
    min-width: 0;
    gap: 8px;
}

.post-body {
    color: var(--graphite);
    font-size: 16px;
    line-height: 1.55;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.post-meta,
.climb {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.post-climb-link {
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-weight: 600;
    overflow-wrap: anywhere;
}

.post-link::after {
    position: absolute;
    z-index: 1;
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

.post:not(.post-detail) :is(.post-like, .attachment, .post-clip, .post-gym-link, .post-climb-link, .post-location-link) {
    position: relative;
    z-index: 2;
}

:is(.post-gym-link, .post-location-link) {
    color: var(--route-ink);
    font-weight: 600;
}

:is(.post-gym-link, .post-location-link):hover {
    color: var(--graphite);
}

.post-climb-link:hover {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.post-like {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 44px;
    min-height: 44px;
    padding-inline: 6px;
    border-radius: 6px;
    cursor: pointer;
}

.post-like:hover {
    background: var(--plywood);
    color: var(--route-ink);
}

.post-like[aria-pressed='true'],
.post-like.liked,
.like-prompt {
    color: var(--route-ink);
    font-weight: 600;
}

.post-like[aria-disabled='true'] {
    cursor: wait;
}

.heart {
    width: 20px;
    font-family: 'Segoe UI Symbol', Arial, sans-serif;
    font-size: 20px;
    line-height: 1;
    text-align: center;
}

.like-error {
    color: var(--error-ink);
    font-size: 14px;
}

.attachments {
    display: grid;
    gap: 8px;
    margin-block: 4px;
}

.attachments-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.attachment {
    overflow: hidden;
    border-radius: 8px;
    background: var(--plywood);
    outline: 1px solid rgb(0 0 0 / 10%);
    outline-offset: -1px;
}

.attachment:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 2px;
}

.photo-trigger {
    display: block;
    width: 100%;
    cursor: zoom-in;
}

.attachment img {
    display: block;
    width: 100%;
    max-height: 440px;
    object-fit: contain;
}

.post-clip {
    grid-column: 1 / -1;
}

.attachment-error {
    padding: 16px;
    border-radius: 8px;
    background: var(--plywood);
    color: var(--weathered-ink);
    font-size: 14px;
}

@media (max-width: 639px) {
    .post {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
        padding: 16px;
    }
}
</style>
