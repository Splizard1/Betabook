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
.auth-page {
    padding-block: clamp(32px, 8vw, 96px) 48px;
}

.auth-panel {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
    max-width: 800px;
    margin-inline: auto;
    overflow: hidden;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.auth-content {
    padding: 40px;
}

.auth-content h1 {
    margin-bottom: 24px;
    font-size: 40px;
    font-weight: 600;
    letter-spacing: -0.055em;
    line-height: 1.1;
    text-wrap: balance;
}

.auth-content :deep(.auth-form) {
    display: grid;
    gap: 16px;
}

.auth-content :deep(.auth-error) {
    color: var(--error-ink);
    font-size: 14px;
    text-wrap: pretty;
}

.auth-content :deep(.auth-copy) {
    margin-bottom: 16px;
    color: var(--weathered-ink);
    text-wrap: pretty;
}

.auth-content :deep(.auth-form-link) {
    display: inline-flex;
    align-items: center;
    justify-self: end;
    min-height: 44px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.auth-content :deep(.auth-form-link:hover) {
    color: var(--graphite);
}

.auth-content :deep(.auth-footer) {
    margin-top: 16px;
    color: var(--weathered-ink);
    font-size: 14px;
}

.auth-content :deep(.auth-footer a) {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    margin-inline-start: 4px;
    color: var(--route-ink);
    font-weight: 600;
}

.auth-content :deep(.auth-footer a:hover) {
    color: var(--graphite);
}

.auth-content :deep(.auth-button) {
    margin-top: 4px;
}

.auth-photo {
    width: 100%;
    height: 100%;
    object-fit: cover;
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
