<script setup>
import { Head, InfiniteScroll, Link, router, usePage, useRemember } from "@inertiajs/vue3";
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue";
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
const query = computed(() => new URL(page.url, window.location.origin).searchParams);
const startingPage = computed(() => {
    const number = Number(query.value.get("page"));
    return Number.isSafeInteger(number) && number > 1 ? number : null;
});
const startingCursor = computed(() => query.value.get("cursor"));
const startsAtNewest = computed(() => !startingPage.value && !startingCursor.value);
const focusCommentId = computed(() => {
    const id = Number(query.value.get("comment"));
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
const pageHeading = ref(null);
const postMessage = ref("");
const loadMoreError = ref(false);
const showBackToTop = ref(false);
const resetFeedHeaders = { "X-Inertia-Reset": "posts" };
let loadedPostCount = null;

function showLoadMoreError() {
    loadMoreError.value = true;
    return false;
}

const scrollParams = {
    onStart: () => {
        loadedPostCount = props.posts.data.length;
        loadMoreError.value = false;
    },
    onFinish: () => { loadedPostCount = null; },
    onHttpException: showLoadMoreError,
    onNetworkError: showLoadMoreError,
};

function updateBackToTop() {
    showBackToTop.value = window.scrollY > 500;
}

function backToTop() {
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    pageHeading.value?.focus({ preventScroll: true });
    window.scrollTo({ top: 0, behavior: reducedMotion ? "auto" : "smooth" });
}

onMounted(() => {
    updateBackToTop();
    window.addEventListener("scroll", updateBackToTop, { passive: true });
});

watch(() => props.feedMode, () => { loadMoreError.value = false; });
// Keep saved posts in feed history if someone opens one before the refresh finishes.
const newlyPublished = useRemember([], "PublicFeed:recentlyPublished");

// Keep new posts at the top while the older pages stay in place.
const addedPosts = computed(() =>
    startsAtNewest.value
        ? newlyPublished.value.filter(
              (post) => !props.posts.data.some((entry) => entry.id === post.id),
          )
        : [],
);
const feedPosts = computed(() =>
    [...addedPosts.value, ...props.posts.data]
        .filter((post) => !deletedPosts.has(post.id)),
);

const stopRefreshingLikes = router.on("success", ({ detail }) => {
    const current = detail.page.props;
    if (detail.page.component !== "PublicFeed") return;

    // Only sync fresh entries. Inertia also returns the already-loaded posts after a merge.
    const refreshedPosts = loadedPostCount === null
        ? [...current.posts.data, current.activePost]
        : current.posts.data.slice(loadedPostCount);
    syncPosts(refreshedPosts, current.auth?.user?.id);
});

onUnmounted(() => {
    stopRefreshingLikes();
    window.removeEventListener("scroll", updateBackToTop);
});

function feedUrl(path = "/", newest = false) {
    const params = new URLSearchParams();
    if (props.feedMode === "following") params.set("feed", "following");
    if (!newest) {
        if (startingCursor.value) params.set("cursor", startingCursor.value);
        if (startingPage.value) params.set("page", startingPage.value);
    }

    return params.size ? `${path}?${params}` : path;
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

    if (startsAtNewest.value) return;

    const showRefreshError = () => {
        postMessage.value = `${message} Refresh the feed to update the list.`;
        return false;
    };
    router.visit(`${feedUrl("/", true)}#recent-posts`, {
        only: ["posts"],
        reset: ["posts"],
        preserveState: true,
        onHttpException: showRefreshError,
        onNetworkError: showRefreshError,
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
        url: feedUrl(`/posts/${post.id}`),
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
                const opener = document.querySelector(`.post-list a[href="${postHref}"]`);
                (opener ?? feedHeading.value)?.focus({ preventScroll: true });
            }
        });
        window.history.back();
        return;
    }

    router.replace({
        url: feedUrl(),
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

    closePost();
}
</script>

<template>
    <Head title="Community feed" />

    <AppHeader />

    <main class="page-width feed-page">
        <div class="masthead">
            <div class="masthead-copy">
                <h1 ref="pageHeading" tabindex="-1">Community feed</h1>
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
                    :headers="resetFeedHeaders"
                    preserve-state
                    >All posts</Link
                >
                <Link
                    href="/?feed=following#recent-posts"
                    :aria-current="
                        feedMode === 'following' ? 'true' : undefined
                    "
                    :headers="resetFeedHeaders"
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

            <Link
                v-if="!startsAtNewest"
                :href="`${feedUrl('/', true)}#recent-posts`"
                :headers="resetFeedHeaders"
                class="profile-link mb-2 inline-flex min-h-11 items-center text-sm"
            >
                Back to recent posts
            </Link>

            <InfiniteScroll
                v-if="feedPosts.length || posts.next_page_url"
                :key="feedMode"
                data="posts"
                class="post-list grid gap-3"
                :buffer="280"
                :manual="loadMoreError || Boolean(dialogPost)"
                :params="scrollParams"
                only-next
                preserve-url
            >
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

                <template #next="{ loading, fetch, hasMore }">
                    <div v-if="hasMore" class="mt-4 grid justify-items-center gap-2">
                        <p v-if="loadMoreError" class="text-sm text-error-ink" role="status">
                            Could not load more posts.
                        </p>
                        <button
                            type="button"
                            class="min-h-11 rounded-md border border-rule bg-paper px-4 text-sm font-semibold text-route-ink enabled:cursor-pointer enabled:hover:bg-plywood disabled:opacity-65"
                            :disabled="loading"
                            :aria-busy="loading"
                            @click="fetch()"
                        >
                            {{ loading ? "Loading posts…" : loadMoreError ? "Try again" : "Load more" }}
                        </button>
                    </div>
                </template>
            </InfiniteScroll>

            <div v-else class="empty-feed">
                <p>
                    {{
                        !startsAtNewest
                            ? "No posts on this page."
                            : feedMode === "following"
                              ? "No posts in your following feed yet."
                              : "No public posts yet."
                    }}
                </p>
                <Link
                    v-if="startsAtNewest && feedMode === 'following'"
                    href="/#recent-posts"
                    :headers="resetFeedHeaders"
                    preserve-state
                    >Browse all posts</Link
                >
            </div>
        </section>
    </main>

    <button v-if="showBackToTop && !dialogPost" type="button" class="back-to-top" @click="backToTop">
        <span aria-hidden="true">↑</span>
        Back to top
    </button>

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

.back-to-top {
    @apply fixed right-4 bottom-4 z-10 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-rule bg-paper px-3 text-sm font-semibold text-route-ink shadow-sm hover:bg-plywood;
}

:is(.verification-note, .empty-feed) a:hover {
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
