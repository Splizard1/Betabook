<script setup>
import { Link, useHttp } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import PostCard from './PostCard.vue';

const props = defineProps({
    post: { type: Object, required: true },
    user: { type: Object, default: null },
    likePending: { type: Boolean, default: false },
    likeError: { type: String, default: '' },
});

const emit = defineEmits(['close', 'toggle-like']);
const dialog = ref(null);
const closing = ref(false);
const comments = ref([]);
const nextPage = ref(1);
const commentError = ref(false);
const commentRequest = useHttp();

function close() {
    if (!closing.value) {
        closing.value = true;
        emit('close');
    }
}

async function loadComments() {
    if (nextPage.value === null || commentRequest.processing) return;

    commentError.value = false;

    try {
        const result = await commentRequest.get(`/api/posts/${props.post.id}/comments?page=${nextPage.value}`);
        comments.value.push(...result.data);
        nextPage.value = result.current_page < result.last_page ? result.current_page + 1 : null;
    } catch {
        commentError.value = true;
    }
}

onMounted(() => {
    dialog.value.showModal();
    loadComments();
});

onBeforeUnmount(() => {
    commentRequest.cancel();
    dialog.value.close();
});
</script>

<template>
    <dialog
        ref="dialog"
        class="post-dialog"
        aria-labelledby="post-dialog-title"
        @cancel.prevent="close"
        @click.self="close"
    >
        <div class="dialog-content">
            <header class="dialog-header">
                <h2 id="post-dialog-title">Post</h2>
                <button type="button" class="dialog-close" autofocus @click="close">Close</button>
            </header>

            <PostCard :post="post" detail />

            <div class="reaction">
                <button
                    v-if="user?.emailVerified"
                    type="button"
                    class="like-button"
                    :disabled="likePending"
                    @click="emit('toggle-like')"
                >{{ post.liked_by_me ? 'Unlike' : 'Like' }}</button>
                <Link v-else-if="user" href="/verify-email">Verify your email to like this post</Link>
                <Link v-else href="/login">Sign in to like this post</Link>
                <p v-if="likeError" class="dialog-error" role="alert">{{ likeError }}</p>
            </div>

            <section class="comments" aria-labelledby="post-comments-title">
                <h3 id="post-comments-title">Comments</h3>
                <ul v-if="comments.length" class="comment-list">
                    <li v-for="comment in comments" :key="comment.id">
                        <p class="comment-author">{{ comment.user?.name || 'Climber' }}</p>
                        <p class="comment-body">{{ comment.body }}</p>
                    </li>
                </ul>

                <p v-if="commentError" class="dialog-error" role="alert">Could not load comments.</p>
                <p v-else-if="!comments.length && commentRequest.processing" class="comment-status" role="status">
                    Loading comments…
                </p>
                <p v-else-if="!comments.length && nextPage === null" class="comment-status">No comments yet.</p>

                <button
                    v-if="commentError || (comments.length && nextPage !== null)"
                    type="button"
                    class="comment-more"
                    :disabled="commentRequest.processing"
                    @click="loadComments"
                >{{ commentRequest.processing ? 'Loading…' : commentError ? 'Try again' : 'More comments' }}</button>
            </section>
        </div>
    </dialog>
</template>

<style scoped>
:global(html:has(.post-dialog[open])) {
    overflow: hidden;
}

.post-dialog {
    width: min(100% - 32px, 640px);
    max-width: none;
    max-height: min(88dvh, 840px);
    margin: auto;
    overflow: auto;
    overscroll-behavior: contain;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    color: var(--graphite);
}

.post-dialog::backdrop {
    background: rgb(20 22 17 / 64%);
}

.dialog-header {
    position: sticky;
    z-index: 1;
    top: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 8px 24px;
    border-bottom: 1px solid var(--rule);
    background: var(--paper);
}

.dialog-header h2,
.comments h3 {
    font-size: 20px;
    font-weight: 600;
    letter-spacing: -0.025em;
}

.comments h3 {
    font-size: 16px;
}

.dialog-close,
.reaction a,
.like-button,
.comment-more {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border-radius: 4px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    text-underline-offset: 4px;
}

.dialog-close,
.comment-more,
.reaction a {
    text-decoration: underline;
}

.dialog-close:hover,
.comment-more:hover:enabled,
.reaction a:hover {
    color: var(--graphite);
}

.post-dialog button:enabled {
    cursor: pointer;
}

.post-dialog button:disabled {
    opacity: 0.7;
    cursor: wait;
}

.reaction {
    display: grid;
    justify-items: start;
    gap: 8px;
    padding: 0 24px 16px;
}

.like-button {
    min-width: 80px;
    justify-content: center;
    padding-inline: 16px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.like-button:hover:enabled {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.comments {
    display: grid;
    gap: 12px;
    justify-items: start;
    padding: 16px 24px;
    border-top: 1px solid var(--rule);
}

.comment-list {
    display: grid;
    gap: 12px;
    width: 100%;
}

.comment-list li {
    padding: 12px 16px;
    border-radius: 8px;
    background: var(--chalk);
    overflow-wrap: anywhere;
}

.comment-author,
.comment-status,
.dialog-error {
    font-size: 14px;
}

.comment-author {
    font-weight: 600;
}

.comment-body {
    margin-top: 4px;
    white-space: pre-wrap;
}

.comment-status {
    color: var(--weathered-ink);
}

.dialog-error {
    color: var(--error-ink);
}

@media (max-width: 639px) {
    .dialog-header,
    .reaction,
    .comments {
        padding-inline: 16px;
    }
}
</style>
