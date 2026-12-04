<script setup>
import { Head, Link } from '@inertiajs/vue3';
import climbingWall from '../../images/climbing-wall.jpg';
import PostCard from '../components/PostCard.vue';

defineProps({
    posts: { type: Object, required: true },
});
</script>

<template>
    <Head title="Community feed" />

    <header class="site-header">
        <div class="page-width site-header-inner">
            <Link href="/" class="wordmark">
                <span class="brand-mark" aria-hidden="true"></span>
                Betabook
            </Link>
            <nav aria-label="Main navigation">
                <Link href="/" class="current-page" aria-current="page">Feed</Link>
            </nav>
        </div>
    </header>

    <main class="page-width feed-page">
        <div class="masthead">
            <div class="masthead-copy">
                <h1>Community feed</h1>
                <p>Beta, sends and session updates from your climbing community.</p>
            </div>
            <img :src="climbingWall" alt="" width="1080" height="720" class="masthead-image" />
        </div>

        <section id="recent-posts" class="feed" aria-labelledby="recent-posts-heading">
            <div class="feed-heading">
                <h2 id="recent-posts-heading">Recent posts</h2>
                <span class="muted">{{ posts.total }} {{ posts.total === 1 ? 'post' : 'posts' }}</span>
            </div>

            <div v-if="posts.data.length" class="post-list">
                <PostCard v-for="post in posts.data" :key="post.id" :post="post" />
            </div>

            <div v-else class="empty-feed">
                <p>{{ posts.total ? 'No posts on this page.' : 'No public posts yet.' }}</p>
                <Link v-if="posts.current_page > 1" href="/#recent-posts">Back to recent posts</Link>
            </div>

            <nav v-if="posts.last_page > 1 && posts.data.length" class="pagination" aria-label="Feed pages">
                <Link v-if="posts.prev_page_url" :href="`${posts.prev_page_url}#recent-posts`">Newer posts</Link>
                <span v-else class="muted" aria-disabled="true">Newer posts</span>
                <span class="muted">{{ posts.current_page }} of {{ posts.last_page }}</span>
                <Link v-if="posts.next_page_url" :href="`${posts.next_page_url}#recent-posts`">Older posts</Link>
                <span v-else class="muted" aria-disabled="true">Older posts</span>
            </nav>
        </section>
    </main>
</template>

<style scoped>
.page-width {
    width: min(100% - 48px, 1000px);
    margin-inline: auto;
}

.site-header {
    border-bottom: 1px solid var(--rule);
}

.site-header-inner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 64px;
}

.wordmark,
.current-page {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border-radius: 4px;
    font-weight: 600;
}

.wordmark {
    gap: 8px;
    font-size: 22px;
    letter-spacing: -0.055em;
}

.brand-mark {
    width: 24px;
    height: 24px;
    border-radius: 5px;
    background: var(--graphite);
    display: grid;
    place-items: center;
}

.brand-mark::after {
    content: '';
    width: 12px;
    height: 6px;
    border-radius: 2px;
    background: var(--route-tape);
    transform: rotate(-34deg);
}

.current-page {
    padding-inline: 12px;
    text-decoration: underline;
    text-decoration-color: var(--route-ink);
    text-underline-offset: 6px;
    font-size: 14px;
}

.wordmark:hover,
.current-page:hover,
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
    .page-width {
        width: calc(100% - 32px);
    }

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
