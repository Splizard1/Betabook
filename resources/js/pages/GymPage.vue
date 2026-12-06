<script setup>
import { Head, useHttp } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import AppHeader from '../components/AppHeader.vue';
import GymPostcodeEditor from '../components/GymPostcodeEditor.vue';
import PostList from '../components/PostList.vue';

const props = defineProps({
    gym: { type: Object, required: true },
    canEditPostcode: Boolean,
});

const section = ref('climbs');
const postsOpened = ref(false);
const climbs = ref(null);
const climbHeading = ref(null);
const climbError = ref(false);
const gymPostcode = ref(props.gym.postcode);
const request = useHttp();
const website = computed(() => /^https?:\/\//i.test(props.gym.website) ? props.gym.website : null);
let requestedPage = 1;

function showPosts() {
    postsOpened.value = true;
    section.value = 'posts';
}

async function loadClimbs(page = 1, focusHeading = false) {
    if (request.processing) return;

    requestedPage = page;
    climbError.value = false;
    try {
        const result = await request.get(`/api/gyms/${props.gym.id}/climbs?page=${page}`);
        if (!result) return;

        climbs.value = result;
        if (focusHeading && section.value === 'climbs') {
            await nextTick();
            climbHeading.value?.focus();
        }
    } catch {
        climbError.value = true;
    }
}

onMounted(() => loadClimbs());
onBeforeUnmount(() => request.cancel());
</script>

<template>
    <Head :title="gym.name" />
    <AppHeader />

    <main class="page-width gym-page">
        <header class="gym-header">
            <h1>{{ gym.name }}</h1>
            <p v-if="gym.city || gymPostcode" class="gym-city">{{ [gym.city, gymPostcode].filter(Boolean).join(' · ') }}</p>
            <p v-if="gym.address && gym.address !== gym.city" class="gym-address">{{ gym.address }}</p>
            <a v-if="website" :href="website" class="gym-website" target="_blank" rel="noopener noreferrer">Gym website</a>
            <GymPostcodeEditor v-if="canEditPostcode" :gym-id="gym.id" :postcode="gymPostcode" @saved="gymPostcode = $event" />
        </header>

        <div class="gym-sections" role="group" aria-label="Gym sections">
            <button
                type="button"
                aria-controls="gym-climbs"
                :aria-pressed="section === 'climbs'"
                @click="section = 'climbs'"
            >Climbs</button>
            <button
                type="button"
                aria-controls="gym-posts"
                :aria-pressed="section === 'posts'"
                @click="showPosts"
            >Posts</button>
        </div>

        <section v-show="section === 'climbs'" id="gym-climbs" class="gym-climbs" aria-labelledby="gym-climb-heading">
            <h2 id="gym-climb-heading" ref="climbHeading" tabindex="-1">Active climbs</h2>
            <ul v-if="climbs?.data.length" class="climb-list">
                <li v-for="climb in climbs.data" :key="climb.id">
                    <div class="climb-details">
                        <span class="climb-grade" :title="climb.grade_system">{{ climb.grade }}</span>
                        <span v-if="climb.colour" class="climb-colour">{{ climb.colour }}</span>
                    </div>
                    <span class="climb-post-count">{{ climb.posts_count }} {{ climb.posts_count === 1 ? 'post' : 'posts' }}</span>
                </li>
            </ul>
            <div v-if="climbError" class="climb-error">
                <p role="alert">Could not load climbs.</p>
                <button type="button" @click="loadClimbs(requestedPage)">Try again</button>
            </div>
            <p v-else-if="!climbs" class="climb-state" role="status">Loading climbs…</p>
            <p v-else-if="!climbs.data.length" class="climb-state">No active climbs yet.</p>

            <nav v-if="climbs?.last_page > 1" class="climb-pagination" aria-label="Climb pages">
                <button
                    type="button"
                    :disabled="request.processing || climbs.current_page === 1"
                    @click="loadClimbs(climbs.current_page - 1, true)"
                >Previous</button>
                <span aria-live="polite">{{ climbs.current_page }} of {{ climbs.last_page }}</span>
                <button
                    type="button"
                    :disabled="request.processing || climbs.current_page === climbs.last_page"
                    @click="loadClimbs(climbs.current_page + 1, true)"
                >Next</button>
            </nav>
        </section>

        <div v-show="section === 'posts'" id="gym-posts">
            <PostList v-if="postsOpened" :endpoint="`/api/gyms/${gym.id}/posts`" empty-message="No posts tagged to this gym yet." />
        </div>
    </main>
</template>

<style scoped>
.gym-page {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.gym-header {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    overflow-wrap: anywhere;
}

.gym-header h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.1;
}

.gym-city {
    margin-top: 12px;
    color: var(--weathered-ink);
    font-weight: 600;
}

.gym-address {
    margin-top: 4px;
    color: var(--pencil);
    font-size: 14px;
    white-space: pre-line;
}

.gym-website {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    margin-top: 4px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 4px;
}

.gym-sections {
    display: flex;
    gap: 8px;
    margin-top: 16px;
    border-bottom: 1px solid var(--rule);
}

.gym-sections button {
    min-height: 44px;
    padding-inline: 12px;
    border-bottom: 2px solid transparent;
    color: var(--pencil);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.gym-sections button:hover,
.gym-sections button[aria-pressed='true'] {
    color: var(--route-ink);
}

.gym-sections button[aria-pressed='true'] {
    border-color: var(--route-ink);
}

.gym-climbs {
    display: grid;
    gap: 12px;
    margin-top: 28px;
}

.gym-climbs h2 {
    justify-self: start;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.climb-list {
    padding-inline: 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.climb-list li {
    display: flex;
    min-height: 48px;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
    padding-block: 8px;
    font-size: 14px;
}

.climb-list li + li {
    border-top: 1px solid var(--rule);
}

.climb-details {
    display: flex;
    min-width: 0;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 8px;
    overflow-wrap: anywhere;
}

.climb-grade {
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-weight: 600;
}

.climb-colour {
    color: var(--weathered-ink);
    text-transform: capitalize;
}

.climb-post-count {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.climb-post-count,
.climb-state,
.climb-pagination span {
    color: var(--pencil);
    font-size: 14px;
}

.climb-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.climb-pagination button,
.climb-error button {
    min-height: 44px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.climb-pagination button:enabled,
.climb-error button {
    cursor: pointer;
}

.climb-pagination button:disabled {
    color: var(--pencil);
    opacity: 0.65;
}

.climb-error p {
    color: var(--error-ink);
    font-size: 14px;
}
</style>
