<script setup>
import { useHttp } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { usePostActivity } from '../usePostActivity.js';
import PostCard from './PostCard.vue';
import PostDialog from './PostDialog.vue';

const props = defineProps({
    endpoint: { type: String, required: true },
    authorPhotoUrl: { type: String, default: undefined },
    title: { type: String, default: 'Posts' },
    emptyMessage: { type: String, default: 'No posts yet.' },
});
const emit = defineEmits(['post-count']);
const headingId = useId();
const request = useHttp();
const result = ref(null);
const failure = ref(false);
const heading = ref(null);
const selectedPost = ref(null);
const status = ref('');
let opener;
let requestedPage = 1;
let active = true;

const {
    withCurrentActivity, postEdited, syncPosts, toggleLike, changeComment,
    updateCommentCount, removePost, likeKey, pendingLikes, likeErrors,
    pendingComments, commentUpdates, deletedPosts, pendingPostDeletes,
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

const posts = computed(() => (result.value?.data ?? []).filter((post) => !deletedPosts.has(post.id)));
const dialogPost = computed(() => selectedPost.value && displayPost(selectedPost.value));

async function loadPosts(page = 1, scrollToPosts = false) {
    if (!active || request.processing) return;
    requestedPage = page;
    failure.value = false;

    try {
        const postsPage = await request.get(`${props.endpoint}?page=${page}`);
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
        emit('post-count', postsPage.total);
        if (scrollToPosts) {
            await nextTick();
            heading.value?.focus();
        }
    } catch {
        if (active) failure.value = true;
    }
}

function openPost(event, post) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    status.value = '';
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

    status.value = 'Post deleted.';
    emit('post-count', Math.max(0, result.value.total - 1));
    await closePost();
    await loadPosts(result.value.current_page);
}

function savePost(post) {
    postEdited(post);
    // Changing a post's gym or climb can remove it from the current list.
    loadPosts(result.value.current_page);
}

onMounted(() => loadPosts());
onBeforeUnmount(() => {
    active = false;
    request.cancel();
});
</script>

<template>
    <section class="post-list-section" :aria-labelledby="headingId">
        <h2 :id="headingId" ref="heading" tabindex="-1">{{ title }}</h2>
        <p v-if="status" class="posts-status" role="status">{{ status }}</p>
        <div v-if="posts.length" class="post-list">
            <PostCard
                v-for="post in posts"
                :key="post.id"
                :post="displayPost(post)"
                :like-pending="pendingLikes.has(likeKey(post.id))"
                :like-error="likeErrors.get(likeKey(post.id))"
                :clips-paused="Boolean(dialogPost)"
                @open="openPost($event, post)"
                @toggle-like="toggleLike(post)"
            />
        </div>
        <p v-else-if="request.processing" class="posts-status" role="status">Loading posts…</p>
        <p v-else-if="result && !failure" class="posts-status">{{ emptyMessage }}</p>
        <div v-if="failure" class="posts-error">
            <p role="alert">Could not load posts.</p>
            <button type="button" @click="loadPosts(requestedPage)">Try again</button>
        </div>
        <nav v-if="result?.last_page > 1" class="posts-pagination" aria-label="Post pages">
            <button type="button" :disabled="request.processing || result.current_page === 1" @click="loadPosts(result.current_page - 1, true)">
                Newer posts
            </button>
            <span aria-live="polite">{{ result.current_page }} of {{ result.last_page }}</span>
            <button type="button" :disabled="request.processing || result.current_page === result.last_page" @click="loadPosts(result.current_page + 1, true)">
                Older posts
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
        :change-comment="(method, data) => changeComment(dialogPost, method, data)"
        @close="closePost"
        @toggle-like="toggleLike(dialogPost)"
        @comment-count="updateCommentCount(dialogPost.id, $event)"
        @post-saved="savePost"
    />
</template>

<style scoped>
.post-list-section {
    display: grid;
    gap: 12px;
    margin-top: 28px;
}

.post-list-section h2 {
    justify-self: start;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.post-list {
    display: grid;
    gap: 12px;
}

.posts-status,
.posts-pagination span {
    color: var(--pencil);
    font-size: 14px;
}

.posts-pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
}

.posts-pagination button,
.posts-error button {
    min-height: 44px;
    border-radius: 4px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.post-list-section button:enabled {
    cursor: pointer;
}

.posts-pagination button:disabled {
    color: var(--pencil);
    opacity: 0.65;
}

.posts-error p {
    color: var(--error-ink);
    font-size: 14px;
}
</style>
