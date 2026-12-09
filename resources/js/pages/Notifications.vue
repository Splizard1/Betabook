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

    <main class="page-width max-w-[720px] page-spacing">
        <div class="notifications-heading flex flex-wrap justify-between items-center gap-y-1 gap-x-4 mb-4">
            <h1>Notifications</h1>
            <button
                v-if="page.props.unreadNotifications > 0 || pending === 'all'"
                type="button"
                class="notifications-action"
                :disabled="Boolean(pending)"
                @click="markRead()"
            >{{ pending === 'all' ? 'Marking as read…' : 'Mark all as read' }}</button>
        </div>

        <p v-if="error" class="mb-3 text-error-ink text-[14px]" role="alert">{{ error }}</p>

        <p v-if="!notifications.data.length" class="notifications-empty p-6 text-pencil">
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
                    <span class="notification-indicator size-2 rounded-[50%]">
                        <span class="sr-only">{{ entry.read ? 'Read' : 'Unread' }}</span>
                    </span>
                    <span class="notification-description grid gap-1 wrap-anywhere">
                        <span><strong>{{ entry.actor || 'A member' }}</strong> {{ messages[entry.action] }}.</span>
                        <span v-if="!entry.post_available" class="notification-unavailable">This post is no longer available.</span>
                    </span>
                    <time :datetime="entry.created_at">{{ entry.time_ago }}</time>
                </button>
            </li>
        </ul>

        <nav v-if="notifications.prev_page_url || notifications.next_page_url" class="flex justify-between gap-4 mt-2" aria-label="Notification pages">
            <Link v-if="notifications.prev_page_url" :href="notifications.prev_page_url" class="notifications-action">Newer</Link>
            <Link v-if="notifications.next_page_url" :href="notifications.next_page_url" class="notifications-action">Older</Link>
        </nav>
    </main>
</template>

<style scoped>
@reference "../../css/app.css";

.notifications-heading h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold leading-[1.1] tracking-[-0.045em];
}

.notifications-action {
    @apply inline-flex items-center min-h-11 rounded-sm text-route-ink text-[14px] font-semibold;
}

.notifications-action:not(:disabled):hover {
    color: var(--graphite);
}

.notifications-action:disabled {
    opacity: 0.65;
}

.notifications-empty,
.notifications-list {
    border: 1px solid var(--rule);
    @apply rounded-lg bg-paper;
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
    @apply items-baseline gap-y-1 gap-x-3 w-full min-h-14 p-4 text-weathered-ink text-start;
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

.unread .notification-indicator {
    background: var(--route-ink);
}

.notification-description strong {
    font-weight: 600;
}

.notification-unavailable,
.notification-row time {
    @apply text-pencil text-[13px];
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
