<script setup>
import { Link, useForm, useHttp, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const darkMode = ref(document.documentElement.dataset.theme === 'dark');
const signOutForm = useForm({});
const signOutError = ref('');
const unread = ref(0);
const notificationRequest = useHttp();
let notificationTimer;

watch(
    [() => user.value?.id, () => page.url, () => page.props.unreadNotifications],
    ([, , count]) => {
        notificationRequest.cancel();
        unread.value = count ?? 0;
    },
    { immediate: true },
);

async function refreshUnread() {
    if (!user.value || document.hidden || notificationRequest.processing) return;

    try {
        const result = await notificationRequest.get('/api/notifications/unread');
        unread.value = result.count;
    } catch {
        // Keep the last known count until the next refresh.
    }
}

onMounted(() => {
    notificationTimer = window.setInterval(refreshUnread, 60_000);
});

onUnmounted(() => {
    window.clearInterval(notificationTimer);
    notificationRequest.cancel();
});

function toggleTheme() {
    darkMode.value = !darkMode.value;
    const theme = darkMode.value ? 'dark' : 'light';
    document.documentElement.dataset.theme = theme;

    try {
        localStorage.setItem('betabook-theme', theme);
    } catch {
        // The selected theme still applies for this visit.
    }
}

function showSignOutError() {
    signOutError.value = 'Could not sign out. Please try again.';
    return false;
}

function signOut() {
    signOutError.value = '';
    signOutForm.post('/logout', {
        preserveScroll: true,
        onHttpException: showSignOutError,
        onNetworkError: showSignOutError,
    });
}
</script>

<template>
    <header class="site-header">
        <div class="page-width site-header-inner">
            <Link href="/" class="wordmark">
                <span class="brand-mark" aria-hidden="true"></span>
                Betabook
            </Link>
            <div class="header-controls">
                <button type="button" class="theme-toggle" :aria-pressed="darkMode" @click="toggleTheme">
                    <span class="theme-toggle-track" aria-hidden="true"></span>
                    Dark mode
                </button>
                <Link
                    v-if="user"
                    href="/notifications"
                    class="notification-link"
                    :aria-label="unread ? `Notifications, ${unread} unread` : 'Notifications'"
                    :aria-current="page.component === 'Notifications' ? 'page' : undefined"
                    title="Notifications"
                >
                    <span class="notification-bell" aria-hidden="true"></span>
                    <span v-if="unread" class="notification-count" aria-hidden="true">{{ unread > 99 ? '99+' : unread }}</span>
                </Link>
            </div>
            <nav aria-label="Main navigation">
                <Link href="/" :aria-current="page.component === 'PublicFeed' ? 'page' : undefined">Feed</Link>
                <Link href="/gyms" :aria-current="page.component === 'GymDiscovery' ? 'page' : undefined">Gyms</Link>
                <Link v-if="user" href="/climb-log" :aria-current="page.component === 'ClimbLog' ? 'page' : undefined">Climb log</Link>
            </nav>
            <div class="account" role="group" aria-label="Account">
                <template v-if="user">
                    <Link
                        :href="`/members/${user.id}`"
                        class="member-name"
                        :title="user.name"
                        aria-label="Your profile"
                        :aria-current="page.component === 'MemberProfile' && page.props.memberId === String(user.id) ? 'page' : undefined"
                    ><span>{{ user.name }}</span></Link>
                    <button type="button" class="account-action" :disabled="signOutForm.processing" @click="signOut">
                        {{ signOutForm.processing ? 'Signing out…' : 'Sign out' }}
                    </button>
                </template>
                <Link
                    v-else
                    href="/login"
                    class="account-action"
                    :aria-current="page.component === 'Login' ? 'page' : undefined"
                >Sign in</Link>
            </div>
        </div>
        <p v-if="signOutError" class="page-width sign-out-error" role="alert">{{ signOutError }}</p>
    </header>
</template>

<style scoped>
.site-header {
    border-bottom: 1px solid var(--rule);
}

.site-header-inner {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto auto;
    align-items: center;
    gap: 16px;
    min-height: 64px;
}

.site-header a,
.site-header button {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 600;
}

.site-header a:hover,
.site-header button:hover:enabled {
    color: var(--route-ink);
}

.site-header nav {
    display: flex;
    flex-wrap: wrap;
    gap: 0 16px;
    white-space: nowrap;
}

.site-header a[aria-current='page'] {
    color: var(--route-ink);
    font-weight: 700;
}

.site-header .wordmark {
    justify-self: start;
    gap: 8px;
    font-size: 22px;
    letter-spacing: -0.055em;
}

.brand-mark {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    border-radius: 5px;
    background: var(--brand-mark-fill);
}

.brand-mark::after {
    content: '';
    width: 12px;
    height: 6px;
    border-radius: 2px;
    background: var(--brand-mark-stripe);
    transform: rotate(-34deg);
}

.header-controls {
    display: flex;
    align-items: center;
    justify-self: end;
    gap: 4px;
}

.theme-toggle {
    gap: 8px;
    color: var(--weathered-ink);
    white-space: nowrap;
    cursor: pointer;
}

.theme-toggle-track {
    display: flex;
    align-items: center;
    width: 28px;
    height: 16px;
    padding-inline: 2px;
    border: 1px solid var(--pencil);
    border-radius: 999px;
}

.theme-toggle-track::after {
    content: '';
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--pencil);
}

.theme-toggle[aria-pressed='true'] .theme-toggle-track {
    justify-content: flex-end;
    border-color: var(--route-tape);
    background: var(--route-tape);
}

.theme-toggle[aria-pressed='true'] .theme-toggle-track::after {
    background: var(--route-tape-ink);
}

.account {
    display: flex;
    align-items: center;
    justify-self: end;
    gap: 12px;
    padding-inline-start: 16px;
    border-inline-start: 1px solid var(--rule);
}

.site-header .notification-link {
    position: relative;
    justify-content: center;
    width: 44px;
    flex: 0 0 44px;
    color: var(--weathered-ink);
}

.site-header .notification-link:hover,
.site-header .notification-link[aria-current='page'] {
    background: var(--plywood);
    color: var(--route-ink);
}

.notification-bell {
    position: relative;
    width: 15px;
    height: 15px;
    margin-bottom: 3px;
    border: 1.5px solid currentColor;
    border-radius: 8px 8px 3px 3px;
}

.notification-bell::after {
    position: absolute;
    inset: auto 3px -5px;
    height: 3px;
    border-radius: 0 0 5px 5px;
    background: currentColor;
    content: '';
}

.notification-count {
    position: absolute;
    inset: 1px 0 auto auto;
    min-width: 17px;
    padding: 1px 4px;
    border-radius: 999px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-size: 11px;
    font-variant-numeric: tabular-nums;
    line-height: 15px;
    text-align: center;
}

.member-name {
    max-width: min(32vw, 200px);
    color: var(--weathered-ink);
    font-size: 14px;
}

.member-name span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.account-action {
    color: var(--route-ink);
    white-space: nowrap;
}

button.account-action:enabled {
    cursor: pointer;
}

button.account-action:disabled {
    opacity: 0.65;
}

.sign-out-error {
    padding-bottom: 12px;
    color: var(--error-ink);
    font-size: 14px;
    text-align: end;
}

@media (max-width: 639px) {
    .site-header-inner {
        grid-template-columns: minmax(0, 1fr) auto;
        column-gap: 12px;
        row-gap: 0;
        padding-block: 4px;
    }

    .account {
        min-width: 0;
        gap: 6px;
        padding-inline-start: 0;
        border-inline-start: 0;
    }

    .member-name {
        max-width: 18vw;
        min-width: 0;
    }
}
</style>
