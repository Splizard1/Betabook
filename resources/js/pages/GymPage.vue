<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AppHeader from '../components/AppHeader.vue';
import GymClimbs from '../components/GymClimbs.vue';
import GymDetailsForm from '../components/GymDetailsForm.vue';
import PostList from '../components/PostList.vue';

const props = defineProps({
    gym: { type: Object, required: true },
    canEditGym: Boolean,
});

const section = ref('climbs');
const postsOpened = ref(false);
const gym = ref(props.gym);
const editing = ref(false);
const editButton = ref(null);
const editHeading = ref(null);
const editStatus = ref('');
const website = computed(() => /^https?:\/\//i.test(gym.value.website) ? gym.value.website : null);

function showPosts() {
    postsOpened.value = true;
    section.value = 'posts';
}

async function openEditor() {
    editStatus.value = '';
    editing.value = true;
    await nextTick();
    editHeading.value?.focus();
}

async function closeEditor() {
    editing.value = false;
    await nextTick();
    editButton.value?.focus({ preventScroll: true });
}

function gymSaved(updatedGym) {
    gym.value = updatedGym;
    editStatus.value = 'Gym details saved.';
    closeEditor();
}

</script>

<template>
    <Head :title="gym.name" />
    <AppHeader />

    <main class="page-width gym-page">
        <header class="gym-header">
            <div class="gym-heading">
                <h1>{{ gym.name }}</h1>
                <button v-if="canEditGym && !editing" ref="editButton" type="button" class="gym-link" @click="openEditor">Edit gym details</button>
            </div>
            <p v-if="gym.city || gym.postcode" class="gym-city">{{ [gym.city, gym.postcode].filter(Boolean).join(' · ') }}</p>
            <p v-if="gym.address && gym.address !== gym.city" class="gym-address">{{ gym.address }}</p>
            <a v-if="website" :href="website" class="gym-link" target="_blank" rel="noopener noreferrer">Gym website</a>
            <p v-if="editStatus" class="gym-status" role="status">{{ editStatus }}</p>
        </header>

        <section v-if="editing" class="gym-edit" aria-labelledby="gym-edit-heading">
            <h2 id="gym-edit-heading" ref="editHeading" tabindex="-1">Edit gym details</h2>
            <GymDetailsForm :gym="gym" @saved="gymSaved" @cancel="closeEditor" />
        </section>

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

        <GymClimbs v-show="section === 'climbs'" :gym-id="gym.id" :can-manage="canEditGym" />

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

.gym-heading {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 4px 16px;
}

.gym-heading button {
    margin-top: 0;
    cursor: pointer;
}

.gym-edit {
    display: grid;
    gap: 16px;
    margin-top: 16px;
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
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

.gym-link {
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

.gym-edit h2 {
    justify-self: start;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.gym-status {
    color: var(--pencil);
    font-size: 14px;
}
</style>
