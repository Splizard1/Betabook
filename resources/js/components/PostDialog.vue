<script setup>
import { http, Link, useHttp, usePage } from "@inertiajs/vue3";
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from "vue";
import PostCard from "./PostCard.vue";
import PostComposer from "./PostComposer.vue";

const props = defineProps({
    post: { type: Object, required: true },
    focusCommentId: { type: Number, default: null },
    likePending: { type: Boolean, default: false },
    likeError: { type: String, default: "" },
    postDeletePending: { type: Boolean, default: false },
    deletePost: { type: Function, required: true },
    pendingCommentMethod: { type: String, default: "" },
    commentChange: { type: Object, default: null },
    changeComment: { type: Function, required: true },
});

const emit = defineEmits(["close", "toggle-like", "comment-count", "post-saved", "bookmark-changed"]);
const dialog = ref(null);
const closing = ref(false);
const comments = reactive(new Map());
const nextPage = ref(1);
const lastLoadedPage = ref(0);
const commentError = ref(false);
const commentRequest = useHttp();
const page = usePage();
const user = computed(() => page.props.auth?.user);
const canEditPost = computed(
    () => user.value?.emailVerified && String(user.value.id) === String(props.post.user_id),
);
const canDeletePost = computed(
    () => canEditPost.value || (user.value?.emailVerified && user.value.canDeleteAnyPost),
);
const editingPost = ref(false);
const savingPost = ref(false);
const editPostTrigger = ref(null);
const postEditMessage = ref("");
const confirmingPostDelete = ref(false);
const postDeleteError = ref("");
const postDeleteTrigger = ref(null);
const cancelPostDeleteButton = ref(null);
const draft = ref("");
const submitError = ref("");
const action = ref(null);
const actionDraft = ref("");
const actionError = ref("");
const likingCommentId = ref(null);
const commentLikeErrors = reactive(new Map());
const commentPending = computed(() => Boolean(props.pendingCommentMethod));
const commentBusy = computed(
    () => commentPending.value || commentRequest.processing || likingCommentId.value !== null,
);
const replying = computed(() => action.value?.mode === "reply");
const focusedCommentMissing = computed(
    () => props.focusCommentId !== null && lastLoadedPage.value > 0 && !comments.has(props.focusCommentId),
);
const orderedComments = computed(() => {
    const chronological = [...comments.values()].sort(
        (left, right) =>
            (left.created_at ?? "").localeCompare(right.created_at ?? "") ||
            left.id - right.id,
    );
    const roots = [];
    const replies = new Map();

    // The API paginates all comments together. Group the replies we've loaded under their parents.
    for (const comment of chronological) {
        if (!comments.has(comment.parent_id)) {
            roots.push(comment);
            continue;
        }

        if (!replies.has(comment.parent_id)) replies.set(comment.parent_id, []);
        replies.get(comment.parent_id).push(comment);
    }

    return roots.flatMap((comment) => [comment, ...(replies.get(comment.id) ?? [])]);
});

watch(
    () => props.commentChange,
    (change) => {
        if (!change) return;

        if (change.method === "delete") {
            comments.delete(change.id);
            commentLikeErrors.delete(change.id);
            for (const comment of comments.values()) {
                if (comment.parent_id === change.id) comment.parent_id = null;
            }
            nextPage.value =
                comments.size < props.post.comments_count
                    ? Math.max(lastLoadedPage.value, 1)
                    : null;
            if (nextPage.value !== null && lastLoadedPage.value > 0)
                loadComments();
            return;
        }

        if (change.method === "post" || comments.has(change.id)) {
            comments.set(change.id, change.comment);
        }
        if (
            nextPage.value === null &&
            comments.size < props.post.comments_count
        ) {
            nextPage.value = lastLoadedPage.value;
        }
    },
);

watch(commentPending, (pending) => {
    if (!pending && lastLoadedPage.value === 0 && !commentError.value)
        loadComments();
});

function close() {
    if (!closing.value && !props.postDeletePending && !savingPost.value) {
        closing.value = true;
        emit("close");
    }
}

function handleEscape() {
    if (props.postDeletePending || savingPost.value) return;

    if (editingPost.value) {
        closePostEditor();
    } else if (confirmingPostDelete.value) {
        cancelPostDelete();
    } else if (action.value && !commentPending.value) {
        cancelAction();
    } else {
        close();
    }
}

function openPostEditor() {
    postEditMessage.value = "";
    editingPost.value = true;
}

async function closePostEditor() {
    editingPost.value = false;
    await nextTick();
    editPostTrigger.value?.focus({ preventScroll: true });
}

function postSaved(post) {
    emit("post-saved", post);
    postEditMessage.value = "Post updated.";
    closePostEditor();
}

async function confirmPostDelete() {
    postDeleteError.value = "";
    confirmingPostDelete.value = true;
    await nextTick();
    cancelPostDeleteButton.value?.focus();
}

async function cancelPostDelete() {
    confirmingPostDelete.value = false;
    postDeleteError.value = "";
    await nextTick();
    postDeleteTrigger.value?.focus({ preventScroll: true });
}

async function deletePost() {
    if (!canDeletePost.value || props.postDeletePending) return;
    postDeleteError.value = "";

    try {
        await props.deletePost();
    } catch (error) {
        const messages = {
            401: "Your session has expired. Sign in again to delete this post.",
            403: "You don’t have permission to delete this post.",
            409: "Verify your email to delete posts.",
            419: "Your session has expired. Refresh the page and try again.",
        };
        postDeleteError.value =
            messages[error.response?.status] ??
            "Could not delete this post. Please try again.";
    }
}

async function loadComments() {
    if (nextPage.value === null || commentBusy.value) return;

    commentError.value = false;
    const previousChange = props.commentChange;
    const params = new URLSearchParams({ page: String(nextPage.value) });
    const focusId = lastLoadedPage.value === 0 ? props.focusCommentId : null;
    if (focusId !== null) params.set("focus", String(focusId));

    try {
        const result = await commentRequest.get(
            `/api/posts/${props.post.id}/comments?${params}`,
        );
        for (const comment of [...result.data, ...(result.focused_comments ?? [])]) {
            comments.set(comment.id, comment);
        }
        lastLoadedPage.value = result.current_page;
        nextPage.value =
            result.current_page < result.last_page
                ? result.current_page + 1
                : null;
        if (!commentPending.value && props.commentChange === previousChange) {
            emit("comment-count", result.total);
        }
        if (focusId !== null) {
            await nextTick();
            const target = dialog.value?.querySelector(
                focusedCommentMissing.value ? "#post-comments-title" : `#comment-${focusId}`,
            );
            target?.focus({ preventScroll: true });
            target?.scrollIntoView({ block: "center" });
        }
    } catch {
        commentError.value = true;
    }
}

function commentWriteError(error, fallback) {
    const messages = {
        401: "Your session has expired. Sign in again to manage comments.",
        403: "You don’t have permission to change this comment.",
        404: "This comment is no longer available.",
        409: "Verify your email to manage comments.",
        419: "Your session has expired. Refresh the page and try again.",
        422: "Enter a comment of up to 5,000 characters.",
    };
    return messages[error.response?.status] ?? fallback;
}

async function postComment(parentId = null) {
    const input = parentId === null ? draft : actionDraft;
    const message = parentId === null ? submitError : actionError;
    const body = input.value.trim();
    if (!body || commentBusy.value) return;

    message.value = "";

    try {
        const change = await props.changeComment("post", { body, parentId });
        if (!change) return;

        input.value = "";
        if (parentId !== null) action.value = null;
        await nextTick();
        const entry = dialog.value?.querySelector(`#comment-${change.id}`);
        entry?.focus({ preventScroll: true });
        entry?.scrollIntoView({ block: "nearest" });
    } catch (error) {
        if (parentId !== null && error.response?.status === 422) {
            message.value = "This comment may no longer be available for replies. Reopen the post and try again.";
            return;
        }

        message.value = commentWriteError(
            error,
            parentId === null
                ? "Could not post your comment. Please try again."
                : "Could not post your reply. Please try again.",
        );
    }
}

// Toggle the like on a comment, and update the comment in place. If the request fails, revert the change and show an error.
async function toggleCommentLike(comment) {
    if (!user.value?.emailVerified || commentBusy.value) return;

    const wasLiked = comment.liked_by_me;
    const previousCount = comment.likes_count;
    const liking = !wasLiked;
    likingCommentId.value = comment.id;
    commentLikeErrors.delete(comment.id);
    comment.liked_by_me = liking;
    comment.likes_count = Math.max(0, previousCount + (liking ? 1 : -1));

    try {
        const response = await http.getClient().request({
            method: liking ? "post" : "delete",
            url: `/api/posts/${props.post.id}/comments/${comment.id}/likes`,
            headers: { Accept: "application/json" },
        });
        const result = JSON.parse(response.data);
        comment.liked_by_me = result.liked;
        comment.likes_count = result.likes_count;
    } catch (error) {
        comment.liked_by_me = wasLiked;
        comment.likes_count = previousCount;
        commentLikeErrors.set(comment.id, commentWriteError(error, "Could not update this like. Please try again."));
    } finally {
        likingCommentId.value = null;
    }
}

function canEdit(comment) {
    return (
        user.value?.emailVerified &&
        String(user.value.id) === String(comment.user_id)
    );
}

function canDelete(comment) {
    return canEdit(comment) || user.value?.canDeleteAnyComment;
}

async function beginAction(mode, comment) {
    action.value = { mode, id: comment.id };
    actionDraft.value = mode === "edit" ? comment.body : "";
    actionError.value = "";
    await nextTick();
    const target =
        mode === "delete" ? "#cancel-comment-delete" : "#comment-action-draft";
    dialog.value?.querySelector(target)?.focus();
}

async function cancelAction() {
    const { id, mode } = action.value;
    action.value = null;
    actionError.value = "";
    await nextTick();
    dialog.value
        ?.querySelector(`#comment-${id} [data-action="${mode}"]`)
        ?.focus({ preventScroll: true });
}

async function saveEdit() {
    const body = actionDraft.value.trim();
    if (!body || commentBusy.value) return;

    actionError.value = "";
    try {
        const change = await props.changeComment("patch", {
            id: action.value.id,
            body,
        });
        if (change) await cancelAction();
    } catch (error) {
        actionError.value = commentWriteError(
            error,
            "Could not save your changes. Please try again.",
        );
    }
}

async function deleteComment() {
    if (commentBusy.value) return;

    const id = action.value.id;
    const list = orderedComments.value;
    const index = list.findIndex((comment) => comment.id === id);
    const adjacent = list[index + 1] ?? list[index - 1];
    actionError.value = "";

    try {
        const change = await props.changeComment("delete", { id });
        if (!change) return;

        action.value = null;
        await nextTick();
        const target = adjacent ? `#comment-${adjacent.id}` : "#comment-draft";
        dialog.value?.querySelector(target)?.focus({ preventScroll: true });
    } catch (error) {
        actionError.value = commentWriteError(
            error,
            "Could not delete this comment. Please try again.",
        );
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
        @cancel.prevent="handleEscape"
        @click.self="close"
    >
        <div class="dialog-content">
            <header class="dialog-header">
                <h2 id="post-dialog-title">{{ editingPost ? "Edit post" : "Post" }}</h2>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <button
                        v-if="canEditPost && !editingPost && !confirmingPostDelete"
                        ref="editPostTrigger"
                        type="button"
                        class="comment-action"
                        :disabled="commentPending || Boolean(action)"
                        @click="openPostEditor"
                    >Edit post</button>
                    <button
                        v-if="canDeletePost && !editingPost && !confirmingPostDelete"
                        ref="postDeleteTrigger"
                        type="button"
                        class="comment-action comment-delete"
                        :disabled="commentPending || Boolean(action)"
                        @click="confirmPostDelete"
                    >
                        Delete post
                    </button>
                    <button
                        type="button"
                        class="dialog-close"
                        :disabled="postDeletePending || savingPost"
                        autofocus
                        @click="close"
                    >
                        Close
                    </button>
                </div>
            </header>

            <section
                v-if="confirmingPostDelete"
                class="post-delete-confirmation"
                role="group"
                aria-labelledby="post-delete-title"
            >
                <h3 id="post-delete-title">Delete this post?</h3>
                <p>
                    This will remove the post, its comments and attachments. Are
                    you sure?
                </p>
                <p v-if="postDeleteError" class="text-[14px] text-error-ink" role="alert">
                    {{ postDeleteError }}
                </p>
                <div class="flex flex-wrap items-center gap-y-1 gap-x-2 [justify-content:end]">
                    <button
                        ref="cancelPostDeleteButton"
                        type="button"
                        class="comment-action"
                        :disabled="postDeletePending"
                        @click="cancelPostDelete"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="comment-action comment-delete"
                        :disabled="postDeletePending || commentPending"
                        :aria-busy="postDeletePending"
                        @click="deletePost"
                    >
                        {{ postDeletePending ? "Deleting…" : "Delete post" }}
                    </button>
                </div>
            </section>

            <p v-if="postEditMessage" class="post-edit-message" role="status">{{ postEditMessage }}</p>
            <PostComposer
                v-if="editingPost"
                class="post-editor"
                :post="post"
                open
                @cancel="closePostEditor"
                @saved="postSaved"
                @processing="savingPost = $event"
            />
            <PostCard
                v-else
                :post="post"
                :like-pending="likePending"
                :like-error="likeError"
                detail
                @toggle-like="emit('toggle-like')"
                @bookmark-changed="(saved, trigger) => emit('bookmark-changed', saved, trigger)"
            />

            <section v-show="!editingPost" class="comments" aria-labelledby="post-comments-title">
                <h3 id="post-comments-title" tabindex="-1">Comments</h3>
                <p v-if="focusedCommentMissing" class="text-[14px] text-weathered-ink" role="status">
                    This comment is no longer available.
                </p>

                <form
                    v-if="user?.emailVerified"
                    class="comment-composer"
                    @submit.prevent="postComment()"
                >
                    <label for="comment-draft">Write a comment</label>
                    <textarea
                        id="comment-draft"
                        v-model="draft"
                        rows="3"
                        maxlength="5000"
                        :readonly="commentPending"
                        :aria-describedby="
                            submitError ? 'comment-submit-error' : undefined
                        "
                        required
                    ></textarea>
                    <p
                        v-if="submitError"
                        id="comment-submit-error"
                        class="text-[14px] text-error-ink"
                        role="alert"
                    >
                        {{ submitError }}
                    </p>
                    <button
                        type="submit"
                        class="comment-submit"
                        :disabled="commentBusy || !!action || !draft.trim()"
                        :aria-busy="!replying && pendingCommentMethod === 'post'"
                    >
                        {{
                            !replying && pendingCommentMethod === "post"
                                ? "Posting…"
                                : "Post comment"
                        }}
                    </button>
                </form>
                <Link
                    v-else-if="user"
                    href="/verify-email"
                    class="comment-prompt"
                    >Verify your email to join the conversation</Link
                >
                <Link v-else href="/login" class="comment-prompt"
                    >Sign in to join the conversation</Link
                >

                <ul v-if="comments.size" class="comment-list grid gap-3 w-full">
                    <li
                        v-for="comment in orderedComments"
                        :id="`comment-${comment.id}`"
                        :key="comment.id"
                        :class="{
                            'comment-reply': comments.has(comment.parent_id),
                            'comment-highlighted': comment.id === focusCommentId,
                        }"
                        tabindex="-1"
                    >
                        <span v-if="comment.id === focusCommentId" class="sr-only">Highlighted comment</span>
                        <div class="flex flex-wrap items-center gap-y-1 gap-x-2 justify-between">
                            <p class="text-[14px] flex flex-wrap items-baseline gap-y-1 gap-x-2 font-semibold">
                                <span v-if="comments.has(comment.parent_id)" class="sr-only">
                                    Reply to {{ comments.get(comment.parent_id).user?.name || "Climber" }} by
                                </span>
                                <Link
                                    v-if="comment.user?.id"
                                    :href="`/members/${comment.user.id}`"
                                    class="profile-link"
                                    :aria-label="`View ${comment.user.name || 'Climber'}'s profile`"
                                >{{ comment.user.name || "Climber" }}</Link>
                                <span v-else>Climber</span>
                                <span
                                    v-if="comment.edited_at"
                                    class="text-pencil text-[12px] font-normal"
                                    >Edited</span
                                >
                            </p>
                            <div
                                v-if="
                                    canDelete(comment) &&
                                    action?.id !== comment.id
                                "
                                class="flex flex-wrap items-center gap-y-1 gap-x-2"
                            >
                                <button
                                    v-if="canEdit(comment)"
                                    type="button"
                                    class="comment-action"
                                    data-action="edit"
                                    :disabled="!!action || commentPending"
                                    @click="beginAction('edit', comment)"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="comment-action"
                                    data-action="delete"
                                    :disabled="!!action || commentPending"
                                    @click="beginAction('delete', comment)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <p v-if="action?.id !== comment.id || action.mode !== 'edit'" class="comment-body mt-1 whitespace-pre-wrap">
                            {{ comment.body }}
                        </p>

                        <div
                            v-if="(user?.emailVerified || comment.likes_count > 0) && action?.id !== comment.id"
                            class="flex flex-wrap items-center gap-y-1 gap-x-2"
                        >
                            <button
                                v-if="user?.emailVerified"
                                type="button"
                                class="comment-action comment-like"
                                :aria-label="`Like comment by ${comment.user?.name || 'Climber'}`"
                                :aria-description="`${comment.likes_count} ${comment.likes_count === 1 ? 'like' : 'likes'}`"
                                :aria-pressed="comment.liked_by_me"
                                :aria-disabled="commentBusy || undefined"
                                :aria-busy="likingCommentId === comment.id"
                                :title="comment.liked_by_me ? 'Unlike comment' : 'Like comment'"
                                @click="toggleCommentLike(comment)"
                            >
                                <span aria-hidden="true">{{ comment.liked_by_me ? "♥" : "♡" }}</span>
                                <span aria-hidden="true">{{ comment.likes_count }}</span>
                            </button>
                            <span v-else class="mt-1.5 text-pencil text-[13px]">
                                {{ comment.likes_count }} {{ comment.likes_count === 1 ? "like" : "likes" }}
                            </span>
                            <button
                                v-if="user?.emailVerified && comment.parent_id === null"
                                type="button"
                                class="comment-action"
                                data-action="reply"
                                :disabled="!!action || commentBusy"
                                @click="beginAction('reply', comment)"
                            >
                                Reply
                            </button>
                        </div>
                        <p v-if="commentLikeErrors.has(comment.id)" class="text-[14px] text-error-ink" role="alert">
                            {{ commentLikeErrors.get(comment.id) }}
                        </p>

                        <form
                            v-if="
                                action?.id === comment.id &&
                                (action.mode === 'edit' || replying)
                            "
                            class="comment-composer mt-3"
                            @submit.prevent="replying ? postComment(comment.id) : saveEdit()"
                        >
                            <label for="comment-action-draft">
                                {{ replying ? `Reply to ${comment.user?.name || 'Climber'}` : "Edit comment" }}
                            </label>
                            <textarea
                                id="comment-action-draft"
                                v-model="actionDraft"
                                rows="3"
                                maxlength="5000"
                                :readonly="commentPending"
                                :aria-describedby="
                                    actionError
                                        ? 'comment-action-error'
                                        : undefined
                                "
                                required
                            ></textarea>
                            <p
                                v-if="actionError"
                                id="comment-action-error"
                                class="text-[14px] text-error-ink"
                                role="alert"
                            >
                                {{ actionError }}
                            </p>
                            <div class="flex flex-wrap items-center gap-y-1 gap-x-2 [justify-content:end]">
                                <button
                                    type="button"
                                    class="comment-action"
                                    :disabled="commentPending"
                                    @click="cancelAction"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    class="comment-submit"
                                    :disabled="
                                        commentBusy ||
                                        !actionDraft.trim() ||
                                        (!replying && actionDraft.trim() === comment.body)
                                    "
                                    :aria-busy="
                                        pendingCommentMethod === (replying ? 'post' : 'patch')
                                    "
                                >
                                    {{
                                        replying
                                            ? (commentPending ? "Posting…" : "Post reply")
                                            : (commentPending ? "Saving…" : "Save changes")
                                    }}
                                </button>
                            </div>
                        </form>

                        <div
                            v-if="
                                action?.id === comment.id &&
                                action.mode === 'delete'
                            "
                            class="mt-3 grid gap-2 pt-2 border-t border-t-rule text-[14px]"
                            role="group"
                            aria-labelledby="comment-delete-title"
                        >
                            <p id="comment-delete-title">
                                Delete this comment?
                            </p>
                            <p
                                v-if="actionError"
                                class="text-[14px] text-error-ink"
                                role="alert"
                            >
                                {{ actionError }}
                            </p>
                            <div class="flex flex-wrap items-center gap-y-1 gap-x-2 [justify-content:end]">
                                <button
                                    id="cancel-comment-delete"
                                    type="button"
                                    class="comment-action"
                                    :disabled="commentPending"
                                    @click="cancelAction"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    class="comment-action comment-delete"
                                    :disabled="commentBusy"
                                    :aria-busy="
                                        pendingCommentMethod === 'delete'
                                    "
                                    @click="deleteComment"
                                >
                                    {{
                                        pendingCommentMethod === "delete"
                                            ? "Deleting…"
                                            : "Delete comment"
                                    }}
                                </button>
                            </div>
                        </div>
                    </li>
                </ul>

                <p v-if="commentError" class="text-[14px] text-error-ink" role="alert">
                    Could not load comments.
                </p>
                <p
                    v-else-if="!comments.size && commentRequest.processing"
                    class="text-[14px] text-weathered-ink"
                    role="status"
                >
                    Loading comments…
                </p>
                <p
                    v-else-if="!comments.size && nextPage === null"
                    class="text-[14px] text-weathered-ink"
                >
                    No comments yet.
                </p>

                <button
                    v-if="commentError || (comments.size && nextPage !== null)"
                    type="button"
                    class="comment-more"
                    :disabled="commentBusy"
                    @click="loadComments"
                >
                    {{
                        commentRequest.processing
                            ? "Loading…"
                            : commentError
                              ? "Try again"
                              : "More comments"
                    }}
                </button>
            </section>
        </div>
    </dialog>
</template>

<style scoped>
@reference "../../css/app.css";

:global(html:has(.post-dialog[open])) {
    overflow: hidden;
}

.post-dialog {
    width: min(100% - 32px, 640px);
    max-width: none;
    max-height: min(88dvh, 840px);
    @apply m-auto overflow-auto overscroll-contain border border-rule;
    @apply rounded-xl bg-paper text-graphite;
}

.post-dialog::backdrop {
    background: rgb(20 22 17 / 64%);
}

.dialog-header {
    @apply sticky z-1 top-0 flex items-center justify-between gap-4 py-2 px-6 border-b border-b-rule;
    background: var(--paper);
}

.dialog-header h2,
.comments h3 {
    @apply text-[20px] font-semibold tracking-[-0.025em];
}

.dialog-content > .post-editor {
    margin: 0;
    border: 0;
}

.post-edit-message {
    padding: 12px 24px 0;
    @apply text-route-ink text-[14px];
}

.post-delete-confirmation {
    @apply grid gap-2;
    margin: 12px 24px 0;
    @apply p-3 border border-rule;
    @apply rounded-lg bg-chalk text-[14px];
}

.post-delete-confirmation h3 {
    font-weight: 600;
}

.comments h3 {
    font-size: 16px;
}

.dialog-close,
.comment-more,
.comment-prompt {
    @apply inline-flex items-center min-h-11 rounded-sm text-route-ink text-[14px] font-semibold;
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
    @apply opacity-70 cursor-wait;
}

.comments {
    @apply grid gap-3 justify-items-start py-4 px-6 border-t border-t-rule;
}

.comment-composer {
    @apply grid gap-2 w-full;
}

.comment-composer label {
    @apply text-[14px] font-semibold;
}

.comment-composer textarea {
    @apply w-full min-h-20 py-2 px-3 resize-y form-control;
}

.comment-submit {
    @apply justify-self-end min-h-11 py-2 px-4 rounded-md bg-route-tape text-route-tape-ink text-[14px] font-semibold;
}

.comment-submit:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.comments button:disabled {
    cursor: default;
}

.comments button[aria-busy="true"] {
    cursor: wait;
}

.comment-list li {
    @apply py-3 px-4 rounded-lg bg-chalk wrap-anywhere;
    scroll-margin-top: 72px;
}

.comment-list li:focus-visible {
    outline: 2px solid var(--route-ink);
}

.comment-list .comment-reply {
    margin-inline-start: clamp(12px, 4vw, 28px);
    border-inline-start: 2px solid var(--control-border);
}

.comment-list .comment-highlighted {
    background: color-mix(in srgb, var(--route-tape) 25%, var(--chalk));
    box-shadow: inset 0 0 0 1px var(--route-ink);
}

.comment-action {
    @apply min-h-11 px-2 rounded-md text-route-ink text-[14px] font-semibold;
}

.comment-action:hover:enabled:not([aria-disabled="true"]) {
    background: var(--plywood);
}

.comment-like {
    @apply inline-flex items-center gap-1.5 min-w-11 text-pencil tabular-nums;
}

.comment-like span:first-child {
    @apply text-[18px] leading-none;
}

.comment-like[aria-pressed="true"] {
    color: var(--route-ink);
}

.comment-delete {
    color: var(--error-ink);
}

@media (max-width: 639px) {
    .dialog-header,
    .comments {
        padding-inline: 16px;
    }

    .post-delete-confirmation {
        margin-inline: 16px;
    }

    .post-edit-message {
        padding-inline: 16px;
    }
}
</style>
