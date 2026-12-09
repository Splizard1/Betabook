<script setup>
import { Link, useForm, useHttp, usePage } from "@inertiajs/vue3";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";

const page = usePage();
const user = computed(() => page.props.auth?.user);
const darkMode = ref(document.documentElement.dataset.theme === "dark");
const signOutForm = useForm({});
const signOutError = ref("");
const accountMenu = ref(null);
const accountTrigger = ref(null);
const memberInitial = computed(
    () =>
        Array.from(user.value?.name?.trim() ?? "")[0]?.toLocaleUpperCase() ||
        "?",
);
const avatarUrl = computed(() => user.value?.profilePictureUrl);
const failedAvatar = ref(null);
const unread = ref(0);
const notificationRequest = useHttp();
let notificationTimer;

watch(
    [
        () => user.value?.id,
        () => page.url,
        () => page.props.unreadNotifications,
    ],
    ([, , count]) => {
        notificationRequest.cancel();
        unread.value = count ?? 0;
    },
    { immediate: true },
);

async function refreshUnread() {
    if (!user.value || document.hidden || notificationRequest.processing)
        return;

    try {
        const result = await notificationRequest.get(
            "/api/notifications/unread",
        );
        unread.value = result.count;
    } catch {
        // Keep the last known count until the next refresh.
    }
}

function closeAccountMenu() {
    if (accountMenu.value) accountMenu.value.open = false;
}

function dismissAccountMenu(event) {
    if (accountMenu.value?.open && !accountMenu.value.contains(event.target)) {
        closeAccountMenu();
    }
}

function handleAccountFocusOut(event) {
    if (
        event.relatedTarget &&
        !event.currentTarget.contains(event.relatedTarget)
    ) {
        closeAccountMenu();
    }
}

function handleAccountEscape(event) {
    if (!accountMenu.value?.open) return;

    event.preventDefault();
    closeAccountMenu();
    accountTrigger.value?.focus();
}

watch(() => page.url, closeAccountMenu);

onMounted(() => {
    notificationTimer = window.setInterval(refreshUnread, 60_000);
    document.addEventListener("pointerdown", dismissAccountMenu);
});

onUnmounted(() => {
    window.clearInterval(notificationTimer);
    notificationRequest.cancel();
    document.removeEventListener("pointerdown", dismissAccountMenu);
});

function toggleTheme() {
    darkMode.value = !darkMode.value;
    const theme = darkMode.value ? "dark" : "light";
    document.documentElement.dataset.theme = theme;

    try {
        localStorage.setItem("betabook-theme", theme);
    } catch {
        // The selected theme still applies for this visit.
    }
}

function showSignOutError() {
    signOutError.value = "Could not sign out. Please try again.";
    return false;
}

function signOut() {
    signOutError.value = "";
    signOutForm.post("/logout", {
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
                <span class="brand-mark" aria-hidden="true">BB</span>
                Betabook
            </Link>
            <nav aria-label="Main navigation">
                <Link
                    href="/"
                    :aria-current="
                        page.component === 'PublicFeed' ? 'page' : undefined
                    "
                    >Feed</Link
                >
                <Link
                    href="/gyms"
                    :aria-current="
                        page.component === 'GymDiscovery' ? 'page' : undefined
                    "
                    >Gyms</Link
                >
                <Link
                    v-if="user"
                    href="/climb-log"
                    :aria-current="
                        page.component === 'ClimbLog' ? 'page' : undefined
                    "
                    >Climb log</Link
                >
            </nav>
            <div class="header-controls">
                <Link
                    v-if="user"
                    href="/notifications"
                    class="notification-link"
                    :aria-label="
                        unread
                            ? `Notifications, ${unread} unread`
                            : 'Notifications'
                    "
                    :aria-current="
                        page.component === 'Notifications' ? 'page' : undefined
                    "
                    title="Notifications"
                >
                    <svg
                        class="notification-bell"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            d="M6 10a6 6 0 0 1 12 0v2.5a5 5 0 0 0 2 4V18H4v-1.5a5 5 0 0 0 2-4V10Z"
                        />
                        <path d="M10 21h4" />
                    </svg>
                    <span
                        v-if="unread"
                        class="notification-count"
                        aria-hidden="true"
                        >{{ unread > 99 ? "99+" : unread }}</span
                    >
                </Link>
                <details
                    v-if="user"
                    ref="accountMenu"
                    class="account-menu"
                    @keydown.esc="handleAccountEscape"
                    @focusout="handleAccountFocusOut"
                >
                    <summary
                        ref="accountTrigger"
                        class="account-trigger"
                        :aria-label="`Account menu for ${user.name}`"
                    >
                        <span class="member-avatar" aria-hidden="true">
                            <img
                                v-if="avatarUrl && failedAvatar !== avatarUrl"
                                :key="avatarUrl"
                                :src="avatarUrl"
                                alt=""
                                @error="failedAvatar = avatarUrl"
                            />
                            <span v-else>{{ memberInitial }}</span>
                        </span>
                        <span class="member-name" aria-hidden="true">{{
                            user.name
                        }}</span>
                        <span class="account-chevron" aria-hidden="true"></span>
                    </summary>
                    <div class="account-panel">
                        <p class="account-name">{{ user.name }}</p>
                        <Link
                            :href="`/members/${user.id}`"
                            :aria-current="
                                page.component === 'MemberProfile' &&
                                String(page.props.memberId) === String(user.id)
                                    ? 'page'
                                    : undefined
                            "
                            >Your profile</Link
                        >
                        <Link
                            v-if="user.mainGymId"
                            :href="`/gyms/${user.mainGymId}`"
                            :aria-current="
                                page.component === 'GymPage' &&
                                String(page.props.gym?.id) ===
                                    String(user.mainGymId)
                                    ? 'page'
                                    : undefined
                            "
                            >Your gym</Link
                        >
                        <button
                            type="button"
                            class="theme-toggle"
                            :aria-pressed="darkMode"
                            @click="toggleTheme"
                        >
                            Dark mode
                            <span
                                class="theme-toggle-track"
                                aria-hidden="true"
                            ></span>
                        </button>
                        <button
                            type="button"
                            class="sign-out"
                            :disabled="signOutForm.processing"
                            @click="signOut"
                        >
                            {{
                                signOutForm.processing
                                    ? "Signing out…"
                                    : "Sign out"
                            }}
                        </button>
                    </div>
                </details>
                <template v-else>
                    <button
                        type="button"
                        class="theme-toggle guest-theme-toggle"
                        aria-label="Dark mode"
                        title="Dark mode"
                        :aria-pressed="darkMode"
                        @click="toggleTheme"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                d="M20.5 15.2A8.5 8.5 0 0 1 8.8 3.5a8.8 8.8 0 1 0 11.7 11.7Z"
                            />
                        </svg>
                    </button>
                    <Link
                        href="/login"
                        class="sign-in"
                        :aria-current="
                            page.component === 'Login' ? 'page' : undefined
                        "
                        >Sign in</Link
                    >
                </template>
            </div>
        </div>
        <p v-if="signOutError" class="page-width sign-out-error" role="alert">
            {{ signOutError }}
        </p>
    </header>
</template>

<style scoped>
.site-header {
    border-bottom: 1px solid var(--rule);
}

.site-header-inner {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    gap: 16px;
    min-height: 64px;
}

.site-header a,
.site-header button,
.account-trigger {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 600;
}

.site-header a:hover,
.site-header button:hover:enabled {
    color: var(--route-ink);
}

.site-header nav {
    display: flex;
    gap: 4px;
    white-space: nowrap;
}

.site-header nav a {
    padding-inline: 10px;
    color: var(--weathered-ink);
}

.site-header a[aria-current="page"] {
    color: var(--route-ink);
    font-weight: 700;
}

.site-header nav a:hover,
.site-header nav a[aria-current="page"] {
    background: var(--plywood);
    color: var(--route-ink);
}

.site-header .wordmark {
    justify-self: start;
    gap: 8px;
    font-size: 22px;
    letter-spacing: -0.055em;
}

.brand-mark {
    display: grid;
    flex: 0 0 24px;
    place-items: center;
    width: 24px;
    height: 24px;
    border-radius: 5px;
    background: var(--brand-mark-fill);
    color: var(--brand-mark-ink);
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -0.04em;
}

.header-controls {
    display: flex;
    align-items: center;
    justify-self: end;
    gap: 8px;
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
    content: "";
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--pencil);
}

.theme-toggle[aria-pressed="true"] .theme-toggle-track {
    justify-content: flex-end;
    border-color: var(--route-tape);
    background: var(--route-tape);
}

.theme-toggle[aria-pressed="true"] .theme-toggle-track::after {
    background: var(--route-tape-ink);
}

.site-header .notification-link {
    position: relative;
    justify-content: center;
    width: 44px;
    flex: 0 0 44px;
    color: var(--weathered-ink);
}

.site-header .notification-link:hover,
.site-header .notification-link[aria-current="page"] {
    background: var(--plywood);
    color: var(--route-ink);
}

.notification-bell {
    width: 22px;
    height: 22px;
}

.notification-count {
    position: absolute;
    inset: 2px 0 auto auto;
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

.account-menu {
    position: relative;
}

.account-trigger {
    gap: 8px;
    padding-inline: 6px 9px;
    color: var(--weathered-ink);
    cursor: pointer;
    list-style: none;
}

.account-trigger::-webkit-details-marker {
    display: none;
}

.account-trigger:hover,
.account-menu[open] .account-trigger {
    background: var(--plywood);
    color: var(--graphite);
}

.account-trigger:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 4px;
}

.member-avatar {
    display: grid;
    flex: 0 0 28px;
    place-items: center;
    width: 28px;
    height: 28px;
    overflow: hidden;
    border-radius: 50%;
    background: var(--plywood);
    color: var(--graphite);
    font-size: 13px;
}

.member-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.account-menu[open] .member-avatar,
.account-trigger:hover .member-avatar {
    background: var(--paper);
}

.member-name {
    max-width: 104px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.account-chevron {
    width: 6px;
    height: 6px;
    margin-block-start: -3px;
    border-inline-end: 1.5px solid currentColor;
    border-block-end: 1.5px solid currentColor;
    transform: rotate(45deg);
}

.account-panel {
    position: absolute;
    z-index: 5;
    inset: calc(100% + 4px) 0 auto auto;
    display: grid;
    width: 208px;
    padding: 4px;
    border: 1px solid var(--rule);
    border-radius: 8px;
    background: var(--paper);
}

.account-name {
    display: none;
    padding: 8px 10px;
    color: var(--pencil);
    font-size: 13px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.account-panel :is(a, button) {
    width: 100%;
    justify-content: space-between;
    padding-inline: 10px;
    text-align: start;
}

.account-panel :is(a, button:enabled):hover {
    background: var(--plywood);
}

.account-panel .sign-out {
    border-top: 1px solid var(--rule);
    cursor: pointer;
}

.account-panel .sign-out:disabled {
    opacity: 0.65;
    cursor: wait;
}

.sign-in {
    color: var(--route-ink);
    white-space: nowrap;
}

.site-header .guest-theme-toggle {
    justify-content: center;
    width: 44px;
}

.guest-theme-toggle svg {
    width: 20px;
    height: 20px;
}

.sign-out-error {
    padding-bottom: 12px;
    color: var(--error-ink);
    font-size: 14px;
    text-align: end;
}

@media (max-width: 719px) {
    .site-header-inner {
        grid-template-columns: minmax(0, 1fr) auto;
        column-gap: 12px;
        row-gap: 0;
        padding-block: 4px;
    }

    .site-header nav {
        grid-column: 1 / -1;
        grid-row: 2;
    }

    .member-name {
        display: none;
    }

    .account-name {
        display: block;
    }

    .header-controls {
        gap: 4px;
    }
}
</style>
