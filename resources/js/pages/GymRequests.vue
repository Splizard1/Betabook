<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import AppHeader from '../components/AppHeader.vue';
import GymDetailsForm from '../components/GymDetailsForm.vue';
import GymRequestList from '../components/GymRequestList.vue';

defineProps({ canReview: Boolean });

const section = ref('new');
const status = ref('');
const requestHeading = ref(null);
const formVersion = ref(0);

function showSection(value) {
    if (section.value === value) return;

    status.value = '';
    section.value = value;
}

async function requestSubmitted() {
    status.value = 'Gym request submitted for review.';
    section.value = 'mine';
    formVersion.value++;
    await nextTick();
    requestHeading.value?.focus();
}
</script>

<template>
    <Head title="Gym requests" />
    <AppHeader />

    <main class="page-width gym-requests-page">
        <Link href="/gyms" class="gym-requests-back">Back to gyms</Link>
        <h1>Gym requests</h1>

        <div class="gym-request-sections" role="group" aria-label="Gym request sections">
            <button type="button" :aria-pressed="section === 'new'" @click="showSection('new')">Request a gym</button>
            <button type="button" :aria-pressed="section === 'mine'" @click="showSection('mine')">My requests</button>
            <button v-if="canReview" type="button" :aria-pressed="section === 'review'" @click="showSection('review')">Review requests</button>
        </div>

        <section v-show="section === 'new'" class="gym-request-form" aria-labelledby="new-gym-request-heading">
            <h2 id="new-gym-request-heading">Request a new gym</h2>
            <p>All gym details are required. If a moderator or admin approves your request, the gym will appear in discovery and you’ll be able to edit its page.</p>
            <GymDetailsForm :key="formVersion" @saved="requestSubmitted" />
        </section>

        <section v-if="section !== 'new'" class="gym-requests-list" aria-labelledby="gym-requests-heading">
            <h2 id="gym-requests-heading" ref="requestHeading" tabindex="-1">{{ section === 'review' ? 'Pending gym requests' : 'My gym requests' }}</h2>
            <p v-if="status" role="status">{{ status }}</p>
            <GymRequestList :key="section" :reviewing="section === 'review'" />
        </section>
    </main>
</template>

<style scoped>
.gym-requests-page {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.gym-requests-back {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 3px;
}

.gym-requests-page h1 {
    margin-top: 4px;
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    line-height: 1.1;
    letter-spacing: -0.045em;
}

.gym-request-sections {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 8px;
    margin-top: 16px;
    border-bottom: 1px solid var(--rule);
}

.gym-request-sections button {
    min-height: 44px;
    padding-inline: 8px;
    border-bottom: 2px solid transparent;
    color: var(--pencil);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.gym-request-sections button:hover,
.gym-request-sections button[aria-pressed='true'] {
    color: var(--route-ink);
}

.gym-request-sections button[aria-pressed='true'] {
    border-color: var(--route-ink);
}

.gym-request-form,
.gym-requests-list {
    display: grid;
    gap: 12px;
    margin-top: 16px;
}

.gym-request-form {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.gym-requests-page h2 {
    justify-self: start;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.gym-request-form > p,
.gym-requests-list > p {
    color: var(--pencil);
    font-size: 14px;
    line-height: 1.5;
}

.gym-request-form form {
    margin-top: 4px;
}
</style>
