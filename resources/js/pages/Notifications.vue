<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppHeader from '../components/AppHeader.vue';

defineProps({ notifications: { type: Object, required: true } });

const page = usePage();
const pending = ref(null);
const error = ref('');
const messages = {
    post_like: 'liked your post',
    post_comment: 'commented on your post',
    comment_like: 'liked your comment',
    comment_reply: 'replied to your comment',
};

function markRead(entry = null) {
    if (pending.value) return;

    const id = entry?.id;
    pending.value = id ?? 'all';
    error.value = '';

    const showError = () => {
        error.value = id ? 'Could not open this notification. Try again.' : 'Could not mark notifications as read. Try again.';
        return false;
    };

    router.patch(id ? `/notifications/${id}/open` : '/notifications/read-all', {}, {
        preserveScroll: !entry?.post_available,
        onHttpException: showError,
        onNetworkError: showError,
        onFinish: () => { pending.value = null; },
    });
}
</script>

<template>
    <Head title="Notifications" />
    <AppHeader />

    <main class="page-width notifications-page">
        <div class="notifications-heading">
            <h1>Notifications</h1>
            <button
                v-if="page.props.unreadNotifications > 0 || pending === 'all'"
                type="button"
                class="notifications-action"
                :disabled="Boolean(pending)"
                @click="markRead()"
            >{{ pending === 'all' ? 'Marking as read…' : 'Mark all as read' }}</button>
        </div>

        <p v-if="error" class="notifications-error" role="alert">{{ error }}</p>

        <p v-if="!notifications.data.length" class="notifications-empty">
            No notifications yet.
        </p>
        <ul v-else class="notifications-list">
            <li v-for="entry in notifications.data" :key="entry.id">
                <button
                    type="button"
                    class="notification-row"
                    :class="{ unread: !entry.read }"
                    :disabled="Boolean(pending)"
                    :aria-busy="pending === entry.id"
                    @click="markRead(entry)"
                >
                    <span class="notification-indicator">
                        <span class="sr-only">{{ entry.read ? 'Read' : 'Unread' }}</span>
                    </span>
                    <span class="notification-description">
                        <span><strong>{{ entry.actor || 'A member' }}</strong> {{ messages[entry.action] }}.</span>
                        <span v-if="!entry.post_available" class="notification-unavailable">This post is no longer available.</span>
                    </span>
                    <time :datetime="entry.created_at">{{ entry.time_ago }}</time>
                </button>
            </li>
        </ul>

        <nav v-if="notifications.prev_page_url || notifications.next_page_url" class="notifications-pages" aria-label="Notification pages">
            <Link v-if="notifications.prev_page_url" :href="notifications.prev_page_url" class="notifications-action">Newer</Link>
            <Link v-if="notifications.next_page_url" :href="notifications.next_page_url" class="notifications-action">Older</Link>
        </nav>
    </main>
</template>

<style scoped>
.notifications-page {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.notifications-heading {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 4px 16px;
    margin-bottom: 16px;
}

.notifications-heading h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    line-height: 1.1;
    letter-spacing: -0.045em;
}

.notifications-action {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border-radius: 4px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.notifications-action:not(:disabled):hover {
    color: var(--graphite);
}

.notifications-action:disabled {
    opacity: 0.65;
}

.notifications-error {
    margin-bottom: 12px;
    color: var(--error-ink);
    font-size: 14px;
}

.notifications-empty,
.notifications-list {
    border: 1px solid var(--rule);
    border-radius: 8px;
    background: var(--paper);
}

.notifications-empty {
    padding: 24px;
    color: var(--pencil);
}

.notifications-list li + li {
    border-top: 1px solid var(--rule);
}

.notifications-list li:first-child .notification-row {
    border-start-start-radius: 7px;
    border-start-end-radius: 7px;
}

.notifications-list li:last-child .notification-row {
    border-end-start-radius: 7px;
    border-end-end-radius: 7px;
}

.notification-row {
    display: grid;
    grid-template-columns: 8px minmax(0, 1fr) auto;
    align-items: baseline;
    gap: 4px 12px;
    width: 100%;
    min-height: 56px;
    padding: 16px;
    color: var(--weathered-ink);
    text-align: start;
}

.notification-row.unread {
    color: var(--graphite);
}

.notification-row:hover:enabled {
    background: var(--plywood);
}

.notification-row:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: -2px;
}

.notification-row[aria-busy='true'] {
    cursor: wait;
}

.notification-indicator {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.unread .notification-indicator {
    background: var(--route-ink);
}

.notification-description {
    display: grid;
    gap: 4px;
    overflow-wrap: anywhere;
}

.notification-description strong {
    font-weight: 600;
}

.notification-unavailable,
.notification-row time {
    color: var(--pencil);
    font-size: 13px;
}

.notifications-pages {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    margin-top: 8px;
}

@media (max-width: 480px) {
    .notification-row {
        grid-template-columns: 8px minmax(0, 1fr);
        padding: 12px;
    }

    .notification-row time {
        grid-column: 2;
    }
}
</style>
