<script setup>
import { Link, useHttp, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import PostCard from './PostCard.vue';

const props = defineProps({
    post: { type: Object, required: true },
    likePending: { type: Boolean, default: false },
    likeError: { type: String, default: '' },
    commentPending: { type: Boolean, default: false },
    latestReply: { type: Object, default: null },
    submitComment: { type: Function, required: true },
});

const emit = defineEmits(['close', 'toggle-like', 'comment-count']);
const dialog = ref(null);
const closing = ref(false);
const comments = reactive(new Map());
const nextPage = ref(1);
const lastLoadedPage = ref(0);
const commentError = ref(false);
const commentRequest = useHttp();
const page = usePage();
const user = computed(() => page.props.auth?.user);
const draft = ref('');
const submitError = ref('');
const orderedComments = computed(() => [...comments.values()].sort((left, right) => (
    (left.created_at ?? '').localeCompare(right.created_at ?? '') || left.id - right.id
)));

watch(() => props.latestReply, (comment) => {
    if (!comment) return;

    comments.set(comment.id, comment);
    if (nextPage.value === null && comments.size < props.post.comments_count) {
        nextPage.value = lastLoadedPage.value;
    }
});

function close() {
    if (!closing.value) {
        closing.value = true;
        emit('close');
    }
}

async function loadComments() {
    if (nextPage.value === null || commentRequest.processing) return;

    commentError.value = false;
    const previousReply = props.latestReply;

    try {
        const result = await commentRequest.get(`/api/posts/${props.post.id}/comments?page=${nextPage.value}`);
        for (const comment of result.data) {
            comments.set(comment.id, comment);
        }
        lastLoadedPage.value = result.current_page;
        nextPage.value = result.current_page < result.last_page ? result.current_page + 1 : null;
        if (!props.commentPending && props.latestReply === previousReply) {
            emit('comment-count', result.total);
        }
    } catch {
        commentError.value = true;
    }
}

async function postComment() {
    const body = draft.value.trim();
    if (!body || props.commentPending) return;

    submitError.value = '';

    try {
        const comment = await props.submitComment(body);
        if (!comment) return;

        draft.value = '';
        await nextTick();
        const reply = dialog.value?.querySelector(`#comment-${comment.id}`);
        reply?.focus({ preventScroll: true });
        reply?.scrollIntoView({ block: 'nearest' });
    } catch (error) {
        const messages = {
            401: 'Your session has expired. Sign in again to comment.',
            409: 'Verify your email to post a comment.',
            419: 'Your session has expired. Refresh the page and try again.',
            422: 'Enter a comment of up to 5,000 characters.',
        };
        submitError.value = messages[error.response?.status] ?? 'Could not post your comment. Please try again.';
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

            <PostCard
                :post="post"
                :like-pending="likePending"
                :like-error="likeError"
                detail
                @toggle-like="emit('toggle-like')"
            />

            <section class="comments" aria-labelledby="post-comments-title">
                <h3 id="post-comments-title">Comments</h3>

                <form v-if="user?.emailVerified" class="comment-composer" @submit.prevent="postComment">
                    <label for="comment-draft">Write a comment</label>
                    <textarea
                        id="comment-draft"
                        v-model="draft"
                        rows="3"
                        maxlength="5000"
                        :readonly="commentPending"
                        :aria-describedby="submitError ? 'comment-submit-error' : undefined"
                        required
                    ></textarea>
                    <p v-if="submitError" id="comment-submit-error" class="dialog-error" role="alert">{{ submitError }}</p>
                    <button type="submit" :disabled="commentPending || !draft.trim()" :aria-busy="commentPending">
                        {{ commentPending ? 'Posting…' : 'Post comment' }}
                    </button>
                </form>
                <Link v-else-if="user" href="/verify-email" class="comment-prompt">Verify your email to comment</Link>
                <Link v-else href="/login" class="comment-prompt">Sign in to comment</Link>

                <ul v-if="comments.size" class="comment-list">
                    <li v-for="comment in orderedComments" :id="`comment-${comment.id}`" :key="comment.id" tabindex="-1">
                        <p class="comment-author">{{ comment.user?.name || 'Climber' }}</p>
                        <p class="comment-body">{{ comment.body }}</p>
                    </li>
                </ul>

                <p v-if="commentError" class="dialog-error" role="alert">Could not load comments.</p>
                <p v-else-if="!comments.size && commentRequest.processing" class="comment-status" role="status">
                    Loading comments…
                </p>
                <p v-else-if="!comments.size && nextPage === null" class="comment-status">No comments yet.</p>

                <button
                    v-if="commentError || (comments.size && nextPage !== null)"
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
.comment-more,
.comment-prompt {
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
.comment-prompt {
    text-decoration: underline;
}

.dialog-close:hover,
.comment-more:hover:enabled,
.comment-prompt:hover {
    color: var(--graphite);
}

.post-dialog button:enabled {
    cursor: pointer;
}

.post-dialog button:disabled {
    opacity: 0.7;
    cursor: wait;
}

.comments {
    display: grid;
    gap: 12px;
    justify-items: start;
    padding: 16px 24px;
    border-top: 1px solid var(--rule);
}

.comment-composer {
    display: grid;
    gap: 8px;
    width: 100%;
}

.comment-composer label {
    font-size: 14px;
    font-weight: 600;
}

.comment-composer textarea {
    width: 100%;
    min-height: 80px;
    padding: 8px 12px;
    resize: vertical;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.comment-composer button {
    justify-self: end;
    min-height: 44px;
    padding: 8px 16px;
    border-radius: 6px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-size: 14px;
    font-weight: 600;
}

.comment-composer button:hover:enabled {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.comment-composer button:disabled {
    cursor: default;
}

.comment-composer button[aria-busy='true'] {
    cursor: wait;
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
    scroll-margin-top: 72px;
}

.comment-list li:focus-visible {
    outline: 2px solid var(--route-ink);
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
    .comments {
        padding-inline: 16px;
    }
}
</style>
