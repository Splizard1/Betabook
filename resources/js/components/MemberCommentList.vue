<script setup>
import { useHttp, useRemember } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import { usePostActivity } from "../usePostActivity.js";
import PostDialog from "./PostDialog.vue";

const props = defineProps({
    memberId: { type: Number, required: true },
    active: Boolean,
});
const request = useHttp();
const postRequest = useHttp();
const saved = useRemember({ page: 1 }, `MemberCommentList:${props.memberId}`);
const comments = ref(null);
const failure = ref(false);
const heading = ref(null);
const selected = ref(null);
const openingCommentId = ref(null);
const discussionError = ref(null);
let requestedPage = saved.value.page;
let opener;
let refreshComments = false;

const dateFormat = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium" });
const {
    withCurrentActivity, syncPosts, postEdited, toggleLike, changeComment,
    updateCommentCount, removePost, likeKey, pendingLikes, likeErrors,
    pendingComments, commentUpdates, pendingPostDeletes,
} = usePostActivity();
const dialogPost = computed(() => selected.value && withCurrentActivity(selected.value.post));

async function loadComments(page = saved.value.page, focusHeading = false) {
    if (request.processing) return;
    requestedPage = page;
    failure.value = false;

    try {
        const result = await request.get(`/api/users/${props.memberId}/comments?page=${page}`);
        if (!result) {
            failure.value = true;
            return;
        }

        if (page > result.last_page) {
            await loadComments(result.last_page, focusHeading);
            return;
        }

        comments.value = result;
        saved.value.page = result.current_page;
        if (focusHeading) {
            await nextTick();
            heading.value?.focus();
        }
    } catch {
        failure.value = true;
    }
}

async function openDiscussion(event, comment) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (postRequest.processing) return;

    const trigger = event.currentTarget;
    openingCommentId.value = comment.id;
    discussionError.value = null;

    try {
        const post = await postRequest.get(`/api/posts/${comment.post_id}`);
        if (!post || !props.active) return;

        syncPosts([post]);
        opener = { trigger, left: window.scrollX, top: window.scrollY };
        selected.value = { post, commentId: comment.id };
    } catch (error) {
        discussionError.value = {
            commentId: comment.id,
            message: error.response?.status === 404
                ? "This post is no longer available."
                : "Could not open this post. Try again.",
        };
    } finally {
        openingCommentId.value = null;
    }
}

async function closeDiscussion() {
    const scroll = opener;
    const trigger = scroll?.trigger;
    opener = null;
    selected.value = null;
    await nextTick();
    (trigger?.isConnected ? trigger : heading.value)?.focus({ preventScroll: true });
    if (scroll) window.scrollTo(scroll.left, scroll.top);

    // Refresh only after a write so closing a discussion keeps the current list and scroll.
    if (refreshComments) {
        refreshComments = false;
        await loadComments();
        await nextTick();
        if (!trigger?.isConnected && document.activeElement === document.body) {
            heading.value?.focus({ preventScroll: true });
        }
    }
}

async function changeDiscussionComment(method, data) {
    const change = await changeComment(dialogPost.value, method, data);
    if (change) refreshComments = true;
    return change;
}

function saveDiscussionPost(post) {
    postEdited(post);
    refreshComments = true;
}

async function deleteDiscussionPost() {
    if (await removePost(dialogPost.value.id)) {
        refreshComments = true;
        await closeDiscussion();
    }
}

onMounted(() => loadComments());
onBeforeUnmount(() => {
    request.cancel();
    postRequest.cancel();
});
</script>

<template>
    <section class="mt-3 grid gap-3" aria-labelledby="member-comments-heading">
        <h2 id="member-comments-heading" ref="heading" tabindex="-1" class="sr-only">Comments</h2>

        <ul v-if="comments?.data.length" class="grid gap-3">
            <li
                v-for="comment in comments.data"
                :key="comment.id"
                class="grid min-w-0 gap-2 rounded-xl border border-rule bg-paper p-4 sm:px-5"
            >
                <div class="flex flex-wrap items-baseline gap-x-2 text-[13px] text-pencil">
                    <time :datetime="comment.created_at">
                        {{ dateFormat.format(new Date(comment.created_at)) }}
                    </time>
                    <span v-if="comment.edited_at">Edited</span>
                </div>
                <p class="whitespace-pre-wrap wrap-anywhere">{{ comment.body }}</p>
                <p :id="`comment-context-${comment.id}`" class="wrap-anywhere text-[14px] text-pencil">
                    {{ comment.parent_id ? "Reply on" : "On" }}
                    <span class="font-semibold text-weathered-ink">
                        {{ comment.post_author ? `${comment.post_author}’s post` : "a post" }}
                    </span>
                    <template v-if="comment.post_excerpt"> · {{ comment.post_excerpt }}</template>
                </p>
                <a
                    :href="`/posts/${comment.post_id}?comment=${comment.id}`"
                    :aria-describedby="`comment-context-${comment.id}`"
                    aria-haspopup="dialog"
                    :aria-busy="openingCommentId === comment.id"
                    class="profile-link inline-flex min-h-11 items-center justify-self-start text-[14px]"
                    @click="openDiscussion($event, comment)"
                >
                    {{ openingCommentId === comment.id ? "Opening…" : "View comment" }}
                </a>
                <p v-if="discussionError?.commentId === comment.id" role="alert" class="text-[14px] text-error-ink">
                    {{ discussionError.message }}
                </p>
            </li>
        </ul>
        <p v-else-if="request.processing" role="status" class="text-[14px] text-pencil">Loading comments…</p>
        <p v-else-if="comments && !failure" class="text-[14px] text-pencil">No comments yet.</p>

        <div v-if="failure">
            <p role="alert" class="text-[14px] text-error-ink">Could not load comments.</p>
            <button
                type="button"
                class="profile-link inline-flex min-h-11 cursor-pointer items-center text-[14px]"
                @click="loadComments(requestedPage)"
            >
                Try again
            </button>
        </div>

        <nav
            v-if="comments?.last_page > 1"
            class="flex flex-wrap items-center justify-between gap-x-3 text-[14px]"
            aria-label="Comment pages"
        >
            <button
                type="button"
                class="profile-link min-h-11 enabled:cursor-pointer disabled:opacity-60"
                :disabled="request.processing || comments.current_page === 1"
                @click="loadComments(comments.current_page - 1, true)"
            >
                Newer comments
            </button>
            <span class="tabular-nums text-pencil" aria-live="polite">
                {{ comments.current_page }} of {{ comments.last_page }}
            </span>
            <button
                type="button"
                class="profile-link min-h-11 enabled:cursor-pointer disabled:opacity-60"
                :disabled="request.processing || comments.current_page === comments.last_page"
                @click="loadComments(comments.current_page + 1, true)"
            >
                Older comments
            </button>
        </nav>
    </section>
    <PostDialog
        v-if="dialogPost"
        :key="selected.commentId"
        :post="dialogPost"
        :focus-comment-id="selected.commentId"
        :like-pending="pendingLikes.has(likeKey(dialogPost.id))"
        :like-error="likeErrors.get(likeKey(dialogPost.id))"
        :post-delete-pending="pendingPostDeletes.has(dialogPost.id)"
        :delete-post="deleteDiscussionPost"
        :pending-comment-method="pendingComments.get(dialogPost.id)"
        :comment-change="commentUpdates.get(dialogPost.id)?.change"
        :change-comment="changeDiscussionComment"
        @close="closeDiscussion"
        @toggle-like="toggleLike(dialogPost)"
        @comment-count="updateCommentCount(dialogPost.id, $event)"
        @post-saved="saveDiscussionPost"
    />
</template>
