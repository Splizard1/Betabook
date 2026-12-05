<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    post: { type: Object, required: true },
    detail: { type: Boolean, default: false },
});

defineEmits(['open']);

const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const author = computed(() => props.post.user?.name || 'Climber');
const initials = computed(() => author.value.trim().split(/\s+/u).slice(0, 2)
    .map((word) => Array.from(word)[0] ?? '').join('').toUpperCase());
const failedAttachments = ref(new Set());
</script>

<template>
    <article class="post" :class="{ 'post-detail': detail }">
        <header class="post-author">
            <span class="avatar" aria-hidden="true">{{ initials }}</span>
            <div>
                <h3>{{ author }}</h3>
                <time v-if="post.created_at" :datetime="post.created_at">
                    {{ dateFormat.format(new Date(post.created_at)) }}
                </time>
            </div>
        </header>

        <div class="post-content">
            <p v-if="post.climb" class="climb">
                <span class="grade" :title="post.climb.grade_system">{{ post.climb.grade }}</span>
                <span v-if="post.climb.colour || post.climb.gym?.name">
                    {{ [post.climb.colour, post.climb.gym?.name].filter(Boolean).join(' · ') }}
                </span>
                <span v-if="post.climb.retired_at">Retired</span>
            </p>

            <p class="post-body">{{ post.body }}</p>

            <div v-if="post.media.length" class="attachments" :class="{ 'attachments-grid': post.media.length > 1 }">
                <template v-for="(attachment, index) in post.media" :key="attachment.id">
                    <p v-if="failedAttachments.has(attachment.id)" class="attachment-error">
                        {{ attachment.type === 'image' ? 'Photo' : 'Video' }} unavailable
                    </p>
                    <a
                        v-else-if="attachment.type === 'image'"
                        :href="attachment.url"
                        target="_blank"
                        rel="noopener"
                        class="attachment"
                    >
                        <img
                            :src="attachment.url"
                            :alt="`Open photo ${index + 1} from ${author}'s post`"
                            loading="lazy"
                            @error="failedAttachments.add(attachment.id)"
                        />
                    </a>
                    <video
                        v-else
                        :src="attachment.url"
                        :aria-label="`Video from ${author}'s post`"
                        class="attachment post-video"
                        controls
                        playsinline
                        preload="none"
                        @error="failedAttachments.add(attachment.id)"
                    ></video>
                </template>
            </div>

            <footer class="post-meta">
                <span :class="{ liked: post.liked_by_me }">
                    {{ post.likes_count }} {{ post.likes_count === 1 ? 'like' : 'likes' }}
                    <span v-if="post.liked_by_me" class="sr-only">, including yours</span>
                </span>
                <span aria-hidden="true">·</span>
                <span>{{ post.comments_count }} {{ post.comments_count === 1 ? 'comment' : 'comments' }}</span>
                <a
                    v-if="!detail"
                    :href="`/posts/${post.id}`"
                    :aria-label="`View post by ${author}`"
                    class="post-link"
                    @click="$emit('open', $event)"
                >View post</a>
            </footer>
        </div>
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
    border-radius: 8px;
    background: var(--plywood);
    color: var(--weathered-ink);
    font-size: 12px;
    font-weight: 600;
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

.grade {
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-weight: 600;
}

.liked {
    color: var(--route-ink);
    font-weight: 600;
}

.post-link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    margin-inline-start: auto;
    color: var(--route-ink);
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 4px;
}

.post-link:hover {
    color: var(--graphite);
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

.attachment img,
.post-video {
    display: block;
    width: 100%;
    max-height: 440px;
    object-fit: contain;
}

.post-video {
    grid-column: 1 / -1;
    aspect-ratio: 16 / 9;
    background: var(--graphite);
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
