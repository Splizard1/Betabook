<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const darkMode = ref(document.documentElement.dataset.theme === 'dark');
const signOutForm = useForm({});
const signOutError = ref('');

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
            <button type="button" class="theme-toggle" :aria-pressed="darkMode" @click="toggleTheme">
                <span class="theme-toggle-track" aria-hidden="true"></span>
                Dark mode
            </button>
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
    text-decoration: underline;
    text-decoration-color: var(--route-ink);
    text-underline-offset: 6px;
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

.theme-toggle {
    justify-self: end;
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
        padding-inline-start: 0;
        border-inline-start: 0;
    }
}
</style>
