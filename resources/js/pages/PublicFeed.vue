<script>
import { reactive } from "vue";

// Inertia restores older feed when going back from the post dialog.
const changedLikes = reactive(new Map());
const pendingLikes = reactive(new Set());
const likeErrors = reactive(new Map());
const commentUpdates = reactive(new Map());
const pendingComments = reactive(new Map());
const deletedPosts = reactive(new Set());
const pendingPostDeletes = reactive(new Set());
const editedPosts = reactive(new Map());
</script>

<script setup>
import {
    Head,
    Link,
    http,
    router,
    usePage,
    useRemember,
} from "@inertiajs/vue3";
import { computed, nextTick, onUnmounted, ref } from "vue";
import climbingWall from "../../images/climbing-wall.jpg";
import AppHeader from "../components/AppHeader.vue";
import PostComposer from "../components/PostComposer.vue";
import PostCard from "../components/PostCard.vue";
import PostDialog from "../components/PostDialog.vue";

const props = defineProps({
    posts: { type: Object, required: true },
    activePost: { type: Object, default: null },
    postOpenedFromFeed: { type: Boolean, default: false },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const dialogPost = computed(() =>
    props.activePost && !deletedPosts.has(props.activePost.id)
        ? withCurrentActivity(props.activePost)
        : null,
);
const composerOpen = ref(false);
const composerTrigger = ref(null);
const feedHeading = ref(null);
const postMessage = ref("");
// Keep saved posts in feed history if someone opens one before the refresh finishes.
const newlyPublished = useRemember([], "PublicFeed:recentlyPublished");

// Show saved posts on page one while Laravel refreshes more data.
const addedPosts = computed(() =>
    props.posts.current_page === 1
        ? newlyPublished.value.filter(
              (post) => !props.posts.data.some((entry) => entry.id === post.id),
          )
        : [],
);
const feedPosts = computed(() =>
    [...addedPosts.value, ...props.posts.data]
        .filter((post) => !deletedPosts.has(post.id))
        .slice(0, props.posts.per_page),
);

const stopRefreshingLikes = router.on("success", ({ detail }) => {
    const current = detail.page.props;
    const viewerId = current.auth?.user?.id;

    if (detail.page.component !== "PublicFeed") return;

    for (const post of [...current.posts.data, current.activePost].filter(
        Boolean,
    )) {
        const key = `${viewerId}:${post.id}`;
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
});

onUnmounted(stopRefreshingLikes);

function openComposer() {
    postMessage.value = "";
    composerOpen.value = true;
}

async function closeComposer() {
    composerOpen.value = false;
    await nextTick();
    composerTrigger.value?.focus({ preventScroll: true });
}

function postPublished(post) {
    newlyPublished.value.unshift(post);
    postMessage.value = "Post published.";
    closeComposer();

    const publishedIds = new Set(newlyPublished.value.map((entry) => entry.id));
    const showRefreshError = () => {
        postMessage.value =
            "Post published. Refresh the feed to update the list.";
        return false;
    };
    const refresh = {
        only: ["posts"],
        onSuccess: () => {
            newlyPublished.value = newlyPublished.value.filter(
                (entry) => !publishedIds.has(entry.id),
            );
        },
        onHttpException: showRefreshError,
        onNetworkError: showRefreshError,
    };

    if (props.posts.current_page === 1) {
        router.reload(refresh);
    } else {
        router.visit("/#recent-posts", {
            ...refresh,
            async: true,
            preserveState: true,
        });
    }
}

function likeKey(postId) {
    return `${user.value?.id}:${postId}`;
}

function withCurrentActivity(post) {
    const saved = editedPosts.get(post.id);
    const changes =
        saved && (!post.updated_at || saved.updated_at >= post.updated_at)
            ? saved
            : null;
    const likes = changedLikes.get(likeKey(post.id));
    const replies = commentUpdates.get(post.id);
    return {
        ...post,
        ...changes,
        ...likes,
        comments_count: replies?.count ?? post.comments_count,
    };
}

function postEdited({
    id,
    body,
    gym,
    gym_id,
    climb,
    climb_id,
    media,
    updated_at,
}) {
    // The previous feed entry still remembers the old content when Inertia restores it.
    editedPosts.set(id, {
        body,
        gym,
        gym_id,
        climb,
        climb_id,
        media,
        updated_at,
    });
}

function openPost(event, post) {
    if (
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
    )
        return;

    event.preventDefault();
    router.push({
        url: `/posts/${post.id}`,
        props: (current) => ({
            ...current,
            activePost: post,
            postOpenedFromFeed: true,
        }),
        preserveState: true,
        preserveScroll: true,
        preserveFlash: true,
    });
}

function closePost() {
    if (props.postOpenedFromFeed) {
        const postHref = `/posts/${props.activePost.id}`;
        router.once("navigate", ({ detail }) => {
            if (
                detail.page.component === "PublicFeed" &&
                !detail.page.props.activePost
            ) {
                document
                    .querySelector(`.post-list a[href="${postHref}"]`)
                    ?.focus({ preventScroll: true });
            }
        });
        window.history.back();
        return;
    }

    router.replace({
        url:
            props.posts.current_page > 1
                ? `/?page=${props.posts.current_page}`
                : "/",
        props: (current) => ({ ...current, activePost: null }),
        preserveState: true,
        preserveScroll: true,
        preserveFlash: true,
    });
}

async function deletePost(postId) {
    if (pendingPostDeletes.has(postId)) return;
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

    // A restored feed can contain a snapshot from before the deletion.
    deletedPosts.add(postId);
    editedPosts.delete(postId);
    newlyPublished.value = newlyPublished.value.filter(
        (post) => post.id !== postId,
    );
    postMessage.value = "Post deleted.";

    if (page.component !== "PublicFeed" || page.props.activePost?.id !== postId)
        return;

    const previousPage = props.posts.current_page;
    const lastPage = Math.max(
        1,
        Math.ceil((props.posts.total - 1) / props.posts.per_page),
    );
    const feedPage = Math.min(previousPage, lastPage);
    router.replace({
        url: feedPage > 1 ? `/?page=${feedPage}#recent-posts` : "/",
        props: (current) => ({
            ...current,
            activePost: null,
            postOpenedFromFeed: false,
        }),
        preserveState: true,
        preserveScroll: true,
        preserveFlash: true,
        onSuccess: async () => {
            await nextTick();
            feedHeading.value?.focus({ preventScroll: true });
            router.reload({ only: ["posts"] });
        },
    });
}

async function toggleLike(post) {
    const key = likeKey(post.id);
    if (!user.value?.emailVerified || pendingLikes.has(key)) return;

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
        if (previous) {
            changedLikes.set(key, previous);
        } else {
            changedLikes.delete(key);
        }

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

function updateCommentCount(postId, count) {
    commentUpdates.set(postId, { ...commentUpdates.get(postId), count });
}

async function changeComment(postId, method, { id, body }) {
    if (pendingComments.has(postId)) return;

    const previousCount =
        commentUpdates.get(postId)?.count ?? props.activePost.comments_count;
    pendingComments.set(postId, method);

    try {
        const response = await http.getClient().request({
            method,
            url:
                id == null
                    ? `/api/posts/${postId}/comments`
                    : `/api/posts/${postId}/comments/${id}`,
            data: body === undefined ? undefined : { body },
            headers: { Accept: "application/json" },
        });
        const comment = method === "delete" ? null : JSON.parse(response.data);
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
</script>

<template>
    <Head title="Community feed" />

    <AppHeader />

    <main class="page-width feed-page">
        <div class="masthead">
            <div class="masthead-copy">
                <h1>Community feed</h1>
                <p>
                    Beta, sends and session updates from your climbing
                    community.
                </p>
            </div>
            <img
                :src="climbingWall"
                alt=""
                width="1080"
                height="720"
                class="masthead-image"
            />
        </div>

        <p
            v-if="page.flash?.verificationStatus === 'email-verified'"
            class="verification-note"
            role="status"
        >
            Email verified! You can now post, like and follow. Enjoy and welcome
            to Betabook.
        </p>
        <aside
            v-else-if="page.props.auth?.user?.emailVerified === false"
            class="verification-note"
        >
            <p>Verify your email to post, like and follow.</p>
            <Link href="/verify-email">Verify email</Link>
        </aside>

        <section
            id="recent-posts"
            class="feed"
            aria-labelledby="recent-posts-heading"
        >
            <div class="feed-heading">
                <h2 id="recent-posts-heading" ref="feedHeading" tabindex="-1">
                    Recent posts
                </h2>
                <div class="feed-tools">
                    <button
                        v-if="user?.emailVerified"
                        v-show="!composerOpen"
                        ref="composerTrigger"
                        type="button"
                        class="new-post-button"
                        aria-controls="new-post-composer"
                        @click="openComposer"
                    >
                        New post
                    </button>
                    <Link v-else-if="!user" href="/login" class="post-sign-in"
                        >Sign in to post</Link
                    >
                </div>
            </div>

            <PostComposer
                v-if="user?.emailVerified"
                :open="composerOpen"
                @cancel="closeComposer"
                @saved="postPublished"
            />
            <p v-if="postMessage" class="post-message" role="status">
                {{ postMessage }}
            </p>

            <div v-if="feedPosts.length" class="post-list">
                <PostCard
                    v-for="post in feedPosts"
                    :key="post.id"
                    :post="withCurrentActivity(post)"
                    :like-pending="pendingLikes.has(likeKey(post.id))"
                    :like-error="likeErrors.get(likeKey(post.id))"
                    :clips-paused="Boolean(dialogPost)"
                    @open="openPost($event, post)"
                    @toggle-like="toggleLike(post)"
                />
            </div>

            <div v-else class="empty-feed">
                <p>
                    {{
                        posts.total
                            ? "No posts on this page."
                            : "No public posts yet."
                    }}
                </p>
                <Link v-if="posts.current_page > 1" href="/#recent-posts"
                    >Back to recent posts</Link
                >
            </div>

            <nav
                v-if="posts.last_page > 1 && posts.data.length"
                class="pagination"
                aria-label="Feed pages"
            >
                <Link
                    v-if="posts.prev_page_url"
                    :href="`${posts.prev_page_url}#recent-posts`"
                    >Newer posts</Link
                >
                <span v-else class="muted" aria-disabled="true"
                    >Newer posts</span
                >
                <span class="muted"
                    >{{ posts.current_page }} of {{ posts.last_page }}</span
                >
                <Link
                    v-if="posts.next_page_url"
                    :href="`${posts.next_page_url}#recent-posts`"
                    >Older posts</Link
                >
                <span v-else class="muted" aria-disabled="true"
                    >Older posts</span
                >
            </nav>
        </section>
    </main>

    <PostDialog
        v-if="dialogPost"
        :key="dialogPost.id"
        :post="dialogPost"
        :like-pending="pendingLikes.has(likeKey(dialogPost.id))"
        :like-error="likeErrors.get(likeKey(dialogPost.id))"
        :post-delete-pending="pendingPostDeletes.has(dialogPost.id)"
        :delete-post="() => deletePost(dialogPost.id)"
        :pending-comment-method="pendingComments.get(dialogPost.id)"
        :comment-change="commentUpdates.get(dialogPost.id)?.change"
        :change-comment="
            (method, data) => changeComment(dialogPost.id, method, data)
        "
        @close="closePost"
        @toggle-like="toggleLike(dialogPost)"
        @comment-count="updateCommentCount(dialogPost.id, $event)"
        @post-saved="postEdited"
    />
</template>

<style scoped>
.pagination a:hover,
.empty-feed a:hover {
    color: var(--route-ink);
}

.feed-page {
    padding-block: 40px 64px;
}

.masthead {
    display: grid;
    grid-template-columns: 1.25fr 1fr;
    min-height: 260px;
    overflow: hidden;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--plywood);
}

.masthead-copy {
    display: grid;
    align-content: center;
    gap: 16px;
    padding: 40px;
}

.masthead h1 {
    max-width: 12ch;
    font-size: clamp(2.5rem, 5vw, 3.75rem);
    font-weight: 600;
    letter-spacing: -0.065em;
    line-height: 0.99;
}

.masthead p {
    max-width: 36ch;
    color: var(--weathered-ink);
    font-size: 16px;
    line-height: 1.5;
    text-wrap: pretty;
}

.masthead-image {
    width: 100%;
    height: 100%;
    min-height: 0;
    max-height: 300px;
    object-fit: cover;
    object-position: center 54%;
    filter: var(--wall-photo-filter);
}

.verification-note {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    column-gap: 16px;
    margin-top: 16px;
    padding: 8px 16px;
    border: 1px solid var(--rule);
    border-radius: 8px;
    background: var(--paper);
    color: var(--weathered-ink);
    font-size: 14px;
}

.verification-note a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    color: var(--route-ink);
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 4px;
}

.feed {
    margin-top: 32px;
    scroll-margin-top: 16px;
}

.feed-heading {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
}

.feed-heading h2 {
    font-size: 24px;
    font-weight: 600;
    letter-spacing: -0.045em;
}

.feed-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
}

.new-post-button,
.post-sign-in {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 600;
}

.new-post-button {
    padding-inline: 12px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    cursor: pointer;
}

.new-post-button:hover {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.post-sign-in {
    color: var(--route-ink);
    text-decoration: underline;
    text-underline-offset: 4px;
}

.post-sign-in:hover {
    color: var(--graphite);
}

.post-message {
    margin-bottom: 12px;
    color: var(--weathered-ink);
    font-size: 14px;
}

.muted {
    color: var(--pencil);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
}

.post-list {
    display: grid;
    gap: 12px;
}

.empty-feed {
    padding: 24px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.empty-feed a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    text-decoration: underline;
    text-underline-offset: 4px;
}

.pagination {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 12px;
    margin-top: 12px;
    font-size: 14px;
}

.pagination > :first-child {
    justify-self: start;
}

.pagination > :last-child {
    justify-self: end;
}

.pagination a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 4px;
}

@media (max-width: 639px) {
    .feed-page {
        padding-top: 24px;
    }

    .masthead {
        grid-template-columns: 1fr;
    }

    .masthead-copy {
        gap: 12px;
        padding: 24px;
    }

    .masthead-image {
        height: clamp(120px, 34vw, 192px);
    }
}
</style>
