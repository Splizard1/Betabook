<script setup>
import { useHttp } from "@inertiajs/vue3";
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useId,
    watch,
} from "vue";
import { usePostActivity } from "../usePostActivity.js";
import PostCard from "./PostCard.vue";
import PostDialog from "./PostDialog.vue";

const props = defineProps({
    endpoint: { type: String, required: true },
    authorPhotoUrl: { type: String, default: undefined },
    title: { type: String, default: "Posts" },
    emptyMessage: { type: String, default: "No posts yet." },
    primaryHeading: Boolean,
    savedOnly: Boolean,
});
const sort = defineModel("sort", { type: String, default: null });
const emit = defineEmits(["post-count"]);
const headingId = useId();
const request = useHttp();
const result = ref(null);
const failure = ref(false);
const heading = ref(null);
const selectedPost = ref(null);
const status = ref("");
let opener;
let requestedPage = 1;
let active = true;
let refreshAfterLoad = false;

const {
    withCurrentActivity,
    postEdited,
    syncPosts,
    toggleLike,
    changeComment,
    updateCommentCount,
    removePost,
    isSaved,
    likeKey,
    pendingLikes,
    likeErrors,
    pendingComments,
    commentUpdates,
    deletedPosts,
    pendingPostDeletes,
} = usePostActivity();

function displayPost(post) {
    if (props.authorPhotoUrl === undefined) return withCurrentActivity(post);

    return withCurrentActivity({
        ...post,
        user: {
            ...post.user,
            profile: { profile_picture_url: props.authorPhotoUrl },
        },
    });
}

const posts = computed(() =>
    (result.value?.data ?? []).filter(
        (post) =>
            !deletedPosts.has(post.id) && (!props.savedOnly || isSaved(post)),
    ),
);
const dialogPost = computed(
    () => selectedPost.value && displayPost(selectedPost.value),
);

async function loadPosts(page = 1, scrollToPosts = false) {
    if (!active || request.processing) return;
    requestedPage = page;
    failure.value = false;

    try {
        const query = new URLSearchParams({ page });
        if (sort.value) query.set("sort", sort.value);
        const postsPage = await request.get(`${props.endpoint}?${query}`);
        if (!active) return;
        if (!postsPage) {
            failure.value = true;
            return;
        }
        if (page > postsPage.last_page) {
            await loadPosts(postsPage.last_page, scrollToPosts);
            return;
        }

        syncPosts(postsPage.data);
        result.value = postsPage;
        emit("post-count", postsPage.total);
        if (scrollToPosts) {
            await nextTick();
            heading.value?.focus();
        }
    } catch {
        if (active) failure.value = true;
    } finally {
        if (active && refreshAfterLoad) {
            refreshAfterLoad = false;
            loadPosts(requestedPage);
        }
    }
}

watch(sort, () => {
    result.value = null;
    loadPosts();
});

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
    status.value = "";
    opener = event.currentTarget;
    selectedPost.value = post;
}

async function closePost() {
    selectedPost.value = null;
    await nextTick();
    const target = opener?.isConnected ? opener : heading.value;
    target?.focus({ preventScroll: true });
    opener = null;
}

async function deletePost(postId) {
    if (!(await removePost(postId)) || !active) return;

    status.value = "Post deleted.";
    emit("post-count", Math.max(0, result.value.total - 1));
    await closePost();
    await loadPosts(result.value.current_page);
}

function savePost(post) {
    postEdited(post);
    // Changing a post's gym or climb can remove it from the current list.
    loadPosts(result.value.current_page);
}

async function bookmarkChanged(saved, trigger) {
    if (!props.savedOnly) return;

    status.value = saved ? "Post saved." : "Post removed from Saved.";
    await nextTick();
    if (!trigger.isConnected && document.activeElement === document.body) {
        heading.value?.focus({ preventScroll: true });
    }

    // Check if page request started before the bookmark was removed.
    if (request.processing) refreshAfterLoad = true;
    else loadPosts(requestedPage);
}

onMounted(() => loadPosts());
onBeforeUnmount(() => {
    active = false;
    request.cancel();
});
</script>

<template>
    <section
        class="post-list-section grid gap-3 mt-7"
        :aria-labelledby="headingId"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <component
                :is="primaryHeading ? 'h1' : 'h2'"
                :id="headingId"
                ref="heading"
                class="post-list-heading"
                tabindex="-1"
            >
                {{ title }}
            </component>
            <label v-if="sort !== null">
                <span class="sr-only">Sort posts</span>
                <select
                    v-model="sort"
                    class="form-control min-h-11 p-2 text-[14px]"
                    :disabled="request.processing"
                >
                    <option value="most-liked">Most liked</option>
                    <option value="newest">Newest</option>
                </select>
            </label>
        </div>
        <p v-if="status" class="posts-status" role="status">{{ status }}</p>
        <div v-if="posts.length" class="post-list grid gap-3">
            <PostCard
                v-for="post in posts"
                :key="post.id"
                :post="displayPost(post)"
                :like-pending="pendingLikes.has(likeKey(post.id))"
                :like-error="likeErrors.get(likeKey(post.id))"
                :clips-paused="Boolean(dialogPost)"
                @open="openPost($event, post)"
                @toggle-like="toggleLike(post)"
                @bookmark-changed="bookmarkChanged"
            />
        </div>
        <p v-else-if="request.processing" class="posts-status" role="status">
            Loading posts…
        </p>
        <p v-else-if="result && !failure" class="posts-status">
            {{ emptyMessage }}
        </p>
        <div v-if="failure" class="posts-error">
            <p role="alert">Could not load posts.</p>
            <button type="button" @click="loadPosts(requestedPage)">
                Try again
            </button>
        </div>
        <nav
            v-if="result?.last_page > 1"
            class="posts-pagination flex justify-between items-center gap-2"
            aria-label="Post pages"
        >
            <button
                type="button"
                :disabled="request.processing || result.current_page === 1"
                @click="loadPosts(result.current_page - 1, true)"
            >
                {{
                    savedOnly || sort === "most-liked"
                        ? "Previous page"
                        : "Newer posts"
                }}
            </button>
            <span aria-live="polite"
                >{{ result.current_page }} of {{ result.last_page }}</span
            >
            <button
                type="button"
                :disabled="
                    request.processing ||
                    result.current_page === result.last_page
                "
                @click="loadPosts(result.current_page + 1, true)"
            >
                {{
                    savedOnly || sort === "most-liked"
                        ? "Next page"
                        : "Older posts"
                }}
            </button>
        </nav>
    </section>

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
            (method, data) => changeComment(dialogPost, method, data)
        "
        @close="closePost"
        @toggle-like="toggleLike(dialogPost)"
        @comment-count="updateCommentCount(dialogPost.id, $event)"
        @post-saved="savePost"
        @bookmark-changed="bookmarkChanged"
    />
</template>

<style scoped>
@reference "../../css/app.css";

.post-list-heading {
    @apply justify-self-start text-[22px] font-semibold tracking-[-0.035em];
}

.posts-status,
.posts-pagination span {
    @apply text-pencil text-[14px];
}

.posts-pagination button,
.posts-error button {
    @apply min-h-11 rounded-sm text-route-ink text-[14px] font-semibold;
}

.post-list-section button:enabled {
    cursor: pointer;
}

.posts-pagination button:disabled {
    @apply text-pencil opacity-65;
}

.posts-error p {
    @apply text-error-ink text-[14px];
}
</style>
