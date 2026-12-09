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

    <main class="page-width gym-requests-page max-w-[720px] page-spacing">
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
@reference "../../css/app.css";

.gym-requests-back {
    @apply inline-flex min-h-11 items-center text-route-ink text-[14px] font-semibold;
}

.gym-requests-back:hover {
    color: var(--graphite);
}

.gym-requests-page h1 {
    margin-top: 4px;
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold leading-[1.1] tracking-[-0.045em];
}

.gym-request-sections {
    @apply flex flex-wrap gap-y-1 gap-x-2 mt-4 border-b border-b-rule;
}

.gym-request-sections button {
    @apply min-h-11 px-2;
    border-bottom: 2px solid transparent;
    @apply text-pencil text-[14px] font-semibold cursor-pointer;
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
    @apply grid gap-3 mt-4;
}

.gym-request-form {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.gym-requests-page h2 {
    @apply justify-self-start text-[22px] font-semibold tracking-[-0.035em];
}

.gym-request-form > p,
.gym-requests-list > p {
    @apply text-pencil text-[14px] leading-[1.5];
}

.gym-request-form form {
    margin-top: 4px;
}
</style>
