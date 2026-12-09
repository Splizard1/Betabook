<script setup>
import { Head } from '@inertiajs/vue3';
import climbingWall from '../../images/climbing-wall.jpg';
import AppHeader from './AppHeader.vue';

defineProps({
    title: { type: String, required: true },
});
</script>

<template>
    <Head :title="title" />
    <AppHeader />

    <main class="page-width auth-page">
        <div class="auth-panel">
            <div class="auth-content">
                <h1>{{ title }}</h1>
                <slot />
            </div>
            <img :src="climbingWall" alt="" width="1080" height="720" class="auth-photo" />
        </div>
    </main>
</template>

<style scoped>
@reference "../../css/app.css";

.auth-page {
    padding-block: clamp(32px, 8vw, 96px) 48px;
}

.auth-panel {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
    @apply max-w-[800px] mx-auto overflow-hidden border border-rule;
    @apply rounded-xl bg-paper;
}

.auth-content {
    padding: 40px;
}

.auth-content h1 {
    @apply mb-6 text-[40px] font-semibold tracking-[-0.055em] leading-[1.1] text-balance;
}

.auth-content :deep(.auth-form) {
    @apply grid gap-4;
}

.auth-content :deep(.auth-error) {
    @apply text-error-ink text-[14px] text-pretty;
}

.auth-content :deep(.auth-copy) {
    @apply mb-4 text-weathered-ink text-pretty;
}

.auth-content :deep(.auth-form-link) {
    @apply inline-flex items-center justify-self-end min-h-11 text-route-ink text-[14px] font-semibold;
}

.auth-content :deep(.auth-form-link:hover) {
    color: var(--graphite);
}

.auth-content :deep(.auth-footer) {
    @apply mt-4 text-weathered-ink text-[14px];
}

.auth-content :deep(.auth-footer a) {
    @apply inline-flex items-center min-h-11 ms-1 text-route-ink font-semibold;
}

.auth-content :deep(.auth-footer a:hover) {
    color: var(--graphite);
}

.auth-content :deep(.auth-button) {
    margin-top: 4px;
}

.auth-photo {
    @apply size-full object-cover;
    object-position: 60% center;
    filter: var(--wall-photo-filter);
}

@media (max-width: 639px) {
    .auth-panel {
        grid-template-columns: minmax(0, 1fr);
    }

    .auth-content {
        padding: 24px;
    }

    .auth-photo {
        display: none;
    }
}
</style>
