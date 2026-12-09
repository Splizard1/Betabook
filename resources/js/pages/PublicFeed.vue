<script setup>
import { Head, Link, router, usePage, useRemember } from "@inertiajs/vue3";
import { computed, nextTick, onUnmounted, ref } from "vue";
import climbingWall from "../../images/climbing-wall.jpg";
import AppHeader from "../components/AppHeader.vue";
import PostComposer from "../components/PostComposer.vue";
import PostCard from "../components/PostCard.vue";
import PostDialog from "../components/PostDialog.vue";
import { usePostActivity } from "../usePostActivity.js";

// Props passed from the server are reactive, but we want to treat them as immutable for this component.
const props = defineProps({
    posts: { type: Object, required: true },
    feedMode: { type: String, default: "all" },
    activePost: { type: Object, default: null },
    postOpenedFromFeed: { type: Boolean, default: false },
    today: { type: String, required: true },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const focusCommentId = computed(() => {
    const url = new URL(page.url, window.location.origin);
    const id = Number(url.searchParams.get("comment"));
    return Number.isSafeInteger(id) && id > 0 ? id : null;
});
const {
    withCurrentActivity,
    postEdited,
    syncPosts,
    toggleLike,
    changeComment,
    updateCommentCount,
    removePost,
    likeKey,
    pendingLikes,
    likeErrors,
    pendingComments,
    commentUpdates,
    deletedPosts,
    pendingPostDeletes,
} = usePostActivity();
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
    if (detail.page.component !== "PublicFeed") return;

    syncPosts(
        [...current.posts.data, current.activePost],
        current.auth?.user?.id,
    );
});

onUnmounted(stopRefreshingLikes);

// Refresh the feed when the user changes, so that the following feed is accurate.
function feedUrl(pageNumber = 1, path = "/") {
    const query = new URLSearchParams();
    if (props.feedMode === "following") query.set("feed", "following");
    if (pageNumber > 1) query.set("page", pageNumber);

    return query.size ? `${path}?${query}` : path;
}

function openComposer() {
    postMessage.value = "";
    composerOpen.value = true;
}

async function closeComposer() {
    composerOpen.value = false;
    await nextTick();
    composerTrigger.value?.focus({ preventScroll: true });
}

function postPublished(post, logged) {
    newlyPublished.value.unshift(post);
    const message = logged ? "Post published and climb logged." : "Post published.";
    postMessage.value = message;
    closeComposer();

    const publishedIds = new Set(newlyPublished.value.map((entry) => entry.id));
    const showRefreshError = () => {
        postMessage.value = `${message} Refresh the feed to update the list.`;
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
        router.visit(`${feedUrl()}#recent-posts`, {
            ...refresh,
            async: true,
            preserveState: true,
        });
    }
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
        url: feedUrl(props.posts.current_page, `/posts/${post.id}`),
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
        url: feedUrl(props.posts.current_page),
        props: (current) => ({ ...current, activePost: null }),
        preserveState: true,
        preserveScroll: true,
        preserveFlash: true,
    });
}

async function deletePost(postId) {
    if (!(await removePost(postId))) return;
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
        url: `${feedUrl(feedPage)}${feedPage > 1 ? "#recent-posts" : ""}`,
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
            <div class="feed-heading flex flex-wrap justify-between items-center gap-3 mb-3">
                <h2 id="recent-posts-heading" ref="feedHeading" tabindex="-1">
                    Recent posts
                </h2>
                <div class="flex flex-wrap items-center gap-3">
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

            <nav v-if="user" class="feed-switch" aria-label="Feed view">
                <Link
                    href="/#recent-posts"
                    :aria-current="feedMode === 'all' ? 'true' : undefined"
                    preserve-state
                    >All posts</Link
                >
                <Link
                    href="/?feed=following#recent-posts"
                    :aria-current="
                        feedMode === 'following' ? 'true' : undefined
                    "
                    preserve-state
                    >Following</Link
                >
            </nav>

            <PostComposer
                v-if="user?.emailVerified"
                :open="composerOpen"
                :today="today"
                @cancel="closeComposer"
                @saved="postPublished"
            />
            <p v-if="postMessage" class="mb-3 text-weathered-ink text-[14px]" role="status">
                {{ postMessage }}
            </p>

            <div v-if="feedPosts.length" class="post-list grid gap-3">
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
                            : feedMode === "following"
                              ? "No posts in your following feed yet."
                              : "No public posts yet."
                    }}
                </p>
                <Link
                    v-if="posts.current_page > 1"
                    :href="`${feedUrl()}#recent-posts`"
                    >Back to recent posts</Link
                >
                <Link
                    v-else-if="feedMode === 'following'"
                    href="/#recent-posts"
                    preserve-state
                    >Browse all posts</Link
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
                <span v-else class="muted text-pencil text-[13px] tabular-nums" aria-disabled="true"
                    >Newer posts</span
                >
                <span class="muted text-pencil text-[13px] tabular-nums"
                    >{{ posts.current_page }} of {{ posts.last_page }}</span
                >
                <Link
                    v-if="posts.next_page_url"
                    :href="`${posts.next_page_url}#recent-posts`"
                    >Older posts</Link
                >
                <span v-else class="muted text-pencil text-[13px] tabular-nums" aria-disabled="true"
                    >Older posts</span
                >
            </nav>
        </section>
    </main>

    <PostDialog
        v-if="dialogPost"
        :key="`${dialogPost.id}:${focusCommentId ?? ''}`"
        :post="dialogPost"
        :focus-comment-id="focusCommentId"
        :like-pending="pendingLikes.has(likeKey(dialogPost.id))"
        :like-error="likeErrors.get(likeKey(dialogPost.id))"
        :post-delete-pending="pendingPostDeletes.has(dialogPost.id)"
        :delete-post="() => deletePost(dialogPost.id)"
        :pending-comment-method="pendingComments.get(dialogPost.id)"
        :comment-change="commentUpdates.get(dialogPost.id)?.change"
        :change-comment="
            (method, data) => changeComment(dialogPost, method, data)
        "
        @close="closePost"
        @toggle-like="toggleLike(dialogPost)"
        @comment-count="updateCommentCount(dialogPost.id, $event)"
        @post-saved="postEdited"
    />
</template>

<style scoped>
@reference "../../css/app.css";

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
    @apply min-h-[260px] overflow-hidden border border-rule;
    @apply rounded-xl bg-plywood;
}

.masthead-copy {
    display: grid;
    align-content: center;
    @apply gap-4 p-10;
}

.masthead h1 {
    max-width: 12ch;
    font-size: clamp(2.5rem, 5vw, 3.75rem);
    @apply font-semibold tracking-[-0.065em] leading-[0.99];
}

.masthead p {
    max-width: 36ch;
    @apply text-weathered-ink text-[16px] leading-[1.5] text-pretty;
}

.masthead-image {
    @apply size-full min-h-0 max-h-[300px] object-cover;
    object-position: center 54%;
    filter: var(--wall-photo-filter);
}

.verification-note {
    @apply flex flex-wrap items-center justify-between gap-x-4 mt-4 py-2 px-4 border border-rule;
    @apply rounded-lg bg-paper text-weathered-ink text-[14px];
}

.verification-note a {
    @apply inline-flex items-center min-h-11 text-route-ink font-semibold;
}

.feed {
    margin-top: 32px;
    scroll-margin-top: 16px;
}

.feed-heading h2 {
    @apply text-[24px] font-semibold tracking-[-0.045em];
}

.feed-switch {
    @apply flex flex-wrap gap-y-1 gap-x-2 mb-3;
}

.feed-switch a {
    @apply inline-flex min-h-11 items-center px-3 rounded-md text-pencil text-[14px] font-semibold;
}

.feed-switch a:hover {
    color: var(--route-ink);
}

.feed-switch a[aria-current="true"] {
    @apply bg-plywood text-graphite;
}

.new-post-button,
.post-sign-in {
    @apply inline-flex items-center min-h-11 rounded-md text-[14px] font-semibold;
}

.new-post-button {
    @apply px-3 bg-route-tape text-route-tape-ink cursor-pointer;
}

.new-post-button:hover {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.post-sign-in {
    @apply text-route-ink font-semibold;
}

.post-sign-in:hover {
    color: var(--graphite);
}

.empty-feed {
    @apply p-6 border border-rule;
    @apply rounded-xl bg-paper;
}

.empty-feed a {
    @apply inline-flex items-center min-h-11 text-route-ink font-semibold;
}

.pagination {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    @apply items-center gap-3 mt-3 text-[14px];
}

.pagination > :first-child {
    justify-self: start;
}

.pagination > :last-child {
    justify-self: end;
}

.pagination a {
    @apply inline-flex items-center min-h-11 text-route-ink font-semibold;
}

:is(.verification-note, .empty-feed, .pagination) a:hover {
    color: var(--graphite);
}

@media (max-width: 639px) {
    .feed-page {
        padding-top: 24px;
    }

    .masthead {
        grid-template-columns: 1fr;
    }

    .masthead-copy {
        @apply gap-3 p-6;
    }

    .masthead-image {
        height: clamp(120px, 34vw, 192px);
    }
}
</style>
