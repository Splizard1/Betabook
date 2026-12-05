<script>
import { reactive } from "vue";

// Inertia restores older feed props when going back from the post dialog.
const changedLikes = reactive(new Map());
</script>

<script setup>
import { Head, Link, router, useHttp, usePage } from "@inertiajs/vue3";
import { computed, onUnmounted, ref } from "vue";
import climbingWall from "../../images/climbing-wall.jpg";
import AppHeader from "../components/AppHeader.vue";
import PostCard from "../components/PostCard.vue";
import PostDialog from "../components/PostDialog.vue";

const props = defineProps({
    posts: { type: Object, required: true },
    activePost: { type: Object, default: null },
    postOpenedFromFeed: { type: Boolean, default: false },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const dialogPost = computed(() => props.activePost && withCurrentLikes(props.activePost));
const likeRequest = useHttp();
const likeFailure = ref(null);

const stopRefreshingLikes = router.on("success", ({ detail }) => {
    const current = detail.page.props;
    const viewerId = current.auth?.user?.id;

    if (detail.page.component !== "PublicFeed" || viewerId == null) return;

    for (const post of [...current.posts.data, current.activePost].filter(Boolean)) {
        const key = `${viewerId}:${post.id}`;
        if (changedLikes.has(key)) {
            changedLikes.set(key, {
                liked_by_me: post.liked_by_me,
                likes_count: post.likes_count,
            });
        }
    }
});

onUnmounted(stopRefreshingLikes);

function withCurrentLikes(post) {
    const update = changedLikes.get(`${user.value?.id}:${post.id}`);
    return update ? { ...post, ...update } : post;
}

function openPost(event, post) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    likeFailure.value = null;
    router.push({
        url: `/posts/${post.id}`,
        props: (current) => ({ ...current, activePost: post, postOpenedFromFeed: true }),
        preserveState: true,
        preserveScroll: true,
        preserveFlash: true,
    });
}

function closePost() {
    if (props.postOpenedFromFeed) {
        const postHref = `/posts/${props.activePost.id}`;
        router.once("navigate", ({ detail }) => {
            if (detail.page.component === "PublicFeed" && !detail.page.props.activePost) {
                document.querySelector(`.post-list a[href="${postHref}"]`)?.focus({ preventScroll: true });
            }
        });
        window.history.back();
        return;
    }

    router.replace({
        url: props.posts.current_page > 1 ? `/?page=${props.posts.current_page}` : "/",
        props: (current) => ({ ...current, activePost: null }),
        preserveState: true,
        preserveScroll: true,
        preserveFlash: true,
    });
}

async function toggleLike() {
    const post = dialogPost.value;
    const viewerId = user.value?.id;

    if (!post || !user.value?.emailVerified || likeRequest.processing) return;

    likeFailure.value = null;
    const method = post.liked_by_me ? "delete" : "post";

    try {
        const result = await likeRequest[method](`/api/posts/${post.id}/likes`);
        changedLikes.set(`${viewerId}:${post.id}`, {
            liked_by_me: result.liked,
            likes_count: result.likes_count,
        });
    } catch (error) {
        likeFailure.value = {
            postId: post.id,
            message: error.response?.status === 401
                ? "Your session has expired. Sign in again to like this post."
                : "Could not update this like. Please try again.",
        };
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
                <h2 id="recent-posts-heading">Recent posts</h2>
                <span class="muted"
                    >{{ posts.total }}
                    {{ posts.total === 1 ? "post" : "posts" }}</span
                >
            </div>

            <div v-if="posts.data.length" class="post-list">
                <PostCard
                    v-for="post in posts.data"
                    :key="post.id"
                    :post="withCurrentLikes(post)"
                    @open="openPost($event, post)"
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
        :user="user"
        :like-pending="likeRequest.processing"
        :like-error="likeFailure?.postId === dialogPost.id ? likeFailure.message : ''"
        @close="closePost"
        @toggle-like="toggleLike"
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
    justify-content: space-between;
    align-items: baseline;
    gap: 12px;
    margin-bottom: 12px;
}

.feed-heading h2 {
    font-size: 24px;
    font-weight: 600;
    letter-spacing: -0.045em;
}

.muted {
    color: var(--pencil);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
}

.post-list,
.empty-feed {
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.post-list > article + article {
    border-top: 1px solid var(--rule);
}

.empty-feed {
    padding: 24px;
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
