import { http, usePage } from "@inertiajs/vue3";
import { reactive } from "vue";

// Share post changes across the feed, lists, and open discussions.
const changedLikes = reactive(new Map());
const pendingLikes = reactive(new Set());
const likeErrors = reactive(new Map());
const changedSaves = reactive(new Map());
const pendingSaves = reactive(new Set());
const saveErrors = reactive(new Map());
const commentUpdates = reactive(new Map());
const pendingComments = reactive(new Map());
const deletedPosts = reactive(new Set());
const pendingPostDeletes = reactive(new Set());
const editedPosts = reactive(new Map());

export function usePostActivity() {
    const page = usePage();
    const likeKey = (postId, viewerId = page.props.auth?.user?.id) =>
        `${viewerId}:${postId}`;

    function isSaved(post) {
        return changedSaves.get(likeKey(post.id)) ?? Boolean(post.saved_by_me);
    }

    function withCurrentActivity(post) {
        const saved = editedPosts.get(post.id);
        const changes =
            saved && (!post.updated_at || saved.updated_at >= post.updated_at)
                ? saved
                : null;
        return {
            ...post,
            ...changes,
            ...changedLikes.get(likeKey(post.id)),
            comments_count:
                commentUpdates.get(post.id)?.count ?? post.comments_count,
        };
    }

    function postEdited({
        id,
        body,
        gym,
        gym_id,
        climb,
        climb_id,
        is_beta_request,
        youtube_video_id,
        media,
        updated_at,
    }) {
        editedPosts.set(id, {
            body,
            gym,
            gym_id,
            climb,
            climb_id,
            is_beta_request,
            youtube_video_id,
            media,
            updated_at,
        });
    }

    function updateCommentCount(postId, count) {
        commentUpdates.set(postId, { ...commentUpdates.get(postId), count });
    }

    function syncPosts(posts, viewerId) {
        for (const post of posts.filter(Boolean)) {
            const key = likeKey(post.id, viewerId);
            if (changedLikes.has(key) && !pendingLikes.has(key)) {
                changedLikes.set(key, {
                    liked_by_me: post.liked_by_me,
                    likes_count: post.likes_count,
                });
            }
            if (commentUpdates.has(post.id) && !pendingComments.has(post.id)) {
                updateCommentCount(post.id, post.comments_count);
            }
        }
    }

    async function toggleLike(post) {
        const key = likeKey(post.id);
        if (!page.props.auth?.user?.emailVerified || pendingLikes.has(key))
            return;

        const previous = changedLikes.get(key);
        const current = withCurrentActivity(post);
        const liking = !current.liked_by_me;
        likeErrors.delete(key);
        pendingLikes.add(key);
        changedLikes.set(key, {
            liked_by_me: liking,
            likes_count: Math.max(0, current.likes_count + (liking ? 1 : -1)),
        });

        try {
            const response = await http.getClient().request({
                method: liking ? "post" : "delete",
                url: `/api/posts/${post.id}/likes`,
                headers: { Accept: "application/json" },
            });
            const result = JSON.parse(response.data);
            changedLikes.set(key, {
                liked_by_me: result.liked,
                likes_count: result.likes_count,
            });
        } catch (error) {
            if (previous) changedLikes.set(key, previous);
            else changedLikes.delete(key);

            likeErrors.set(
                key,
                error.response?.status === 401
                    ? "Your session has expired. Sign in again to like this post."
                    : "Could not update this like. Please try again.",
            );
        } finally {
            pendingLikes.delete(key);
        }
    }

    async function toggleSave(post, onChange) {
        const key = likeKey(post.id);
        if (!page.props.auth?.user || pendingSaves.has(key)) return;

        const saved = !isSaved(post);
        pendingSaves.add(key);
        saveErrors.delete(key);

        try {
            await http.getClient().request({
                method: saved ? "put" : "delete",
                url: `/api/posts/${post.id}/save`,
                headers: { Accept: "application/json" },
            });
            changedSaves.set(key, saved);
            onChange(saved);
        } catch (error) {
            saveErrors.set(
                key,
                error.response?.status === 401
                    ? "Sign in again to update your saved posts."
                    : "Could not update your saved posts. Try again.",
            );
        } finally {
            pendingSaves.delete(key);
        }
    }

    async function changeComment(post, method, { id, body, parentId }) {
        const postId = post.id;
        if (pendingComments.has(postId)) return;

        const previousCount =
            commentUpdates.get(postId)?.count ?? post.comments_count;
        pendingComments.set(postId, method);

        try {
            const response = await http.getClient().request({
                method,
                url:
                    id == null
                        ? `/api/posts/${postId}/comments`
                        : `/api/posts/${postId}/comments/${id}`,
                data: body === undefined ? undefined : { body, parent_id: parentId },
                headers: { Accept: "application/json" },
            });
            const comment =
                method === "delete" ? null : JSON.parse(response.data);
            const change = { method, id: id ?? comment.id, comment };
            const count = response.headers["x-comments-count"];
            const countChange =
                method === "post" ? 1 : method === "delete" ? -1 : 0;
            commentUpdates.set(postId, {
                count:
                    count === undefined
                        ? Math.max(0, previousCount + countChange)
                        : Number(count),
                change,
            });
            return change;
        } finally {
            pendingComments.delete(postId);
        }
    }

    async function removePost(postId) {
        if (pendingPostDeletes.has(postId)) return false;
        pendingPostDeletes.add(postId);

        try {
            await http.getClient().request({
                method: "delete",
                url: `/api/posts/${postId}`,
                headers: { Accept: "application/json" },
            });
        } catch (error) {
            if (error.response?.status !== 404) throw error;
        } finally {
            pendingPostDeletes.delete(postId);
        }

        deletedPosts.add(postId);
        editedPosts.delete(postId);
        return true;
    }

    return {
        withCurrentActivity,
        postEdited,
        syncPosts,
        toggleLike,
        isSaved,
        toggleSave,
        changeComment,
        updateCommentCount,
        removePost,
        likeKey,
        pendingLikes,
        likeErrors,
        pendingSaves,
        saveErrors,
        pendingComments,
        commentUpdates,
        deletedPosts,
        pendingPostDeletes,
    };
}
