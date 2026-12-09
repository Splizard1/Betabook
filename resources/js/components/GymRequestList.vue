<script setup>
import { Link, useHttp } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({ reviewing: Boolean });
const request = useHttp();
const decisionForm = useHttp({ status: '', review_note: '' });
const result = ref(null);
const error = ref('');
const decisionError = ref('');
const status = ref('');
const selectedId = ref(null);
const statusLabels = { pending: 'Pending review', approved: 'Approved', rejected: 'Declined' };
let active = true;
let requestedPage = 1;

async function loadRequests(page = 1) {
    if (!active || request.processing) return;

    error.value = '';
    requestedPage = page;
    const params = new URLSearchParams({ type: 'create', page });
    if (!props.reviewing) params.set('mine', '1');

    try {
        const requests = await request.get(`/api/gym-requests?${params}`);
        if (!active || !requests) return;

        // Reviewing the last request on a page can leave that page empty.
        if (page > requests.last_page) {
            await loadRequests(requests.last_page);
            return;
        }

        result.value = requests;
    } catch {
        if (active) error.value = 'Could not load gym requests. Try again.';
    }
}

function chooseDecision(item, decision) {
    selectedId.value = item.id;
    decisionForm.status = decision;
    decisionForm.review_note = '';
    decisionForm.clearErrors();
    decisionError.value = '';
    status.value = '';
}

async function reviewRequest(item) {
    if (!props.reviewing || selectedId.value !== item.id || decisionForm.processing) return;

    decisionError.value = '';
    decisionForm.clearErrors();
    try {
        const reviewed = await decisionForm.patch(`/api/gym-requests/${item.id}`);
        if (!active || !reviewed) return;

        status.value = reviewed.status === 'approved' ? 'Gym request approved.' : 'Gym request declined.';
        selectedId.value = null;
        // Remove the reviewed item immediately, even if refreshing the queue fails.
        result.value.data = result.value.data.filter((entry) => entry.id !== item.id);
        await loadRequests(result.value.current_page);
    } catch (exception) {
        if (!active) return;

        const messages = {
            401: 'Sign in again to review gym requests.',
            403: 'You do not have permission to review gym requests.',
            409: 'This request could not be reviewed. Refresh the review queue and check its status.',
            419: 'Your session expired. Refresh this page and try again.',
        };
        decisionError.value = messages[exception.response?.status] ?? 'Could not review the request. Try again.';
    }
}

onMounted(() => loadRequests());
onBeforeUnmount(() => {
    active = false;
    request.cancel();
    decisionForm.cancel();
});
</script>

<template>
    <div class="gym-request-list grid gap-3">
        <p v-if="status" class="request-note" role="status">{{ status }}</p>

        <ul v-if="result?.data.length" class="grid gap-3">
            <li v-for="item in result.data" :key="item.id" class="request-card">
                <header class="request-heading flex flex-wrap items-center gap-y-2 gap-x-4 justify-between">
                    <h3>{{ item.gym?.name ?? item.gym_details?.name ?? 'Gym request' }}</h3>
                    <span class="py-0.5 px-2 rounded-sm bg-plywood text-weathered-ink text-[13px]">{{ statusLabels[item.status] }}</span>
                </header>
                <p v-if="item.gym_details" class="request-note">
                    {{ [item.gym_details.address, item.gym_details.city, item.gym_details.postcode].filter(Boolean).join(', ') }}
                </p>
                <a
                    v-if="reviewing && /^https?:\/\//i.test(item.gym_details?.website)"
                    :href="item.gym_details.website"
                    class="request-link"
                    target="_blank"
                    rel="noopener noreferrer"
                >Gym website</a>
                <p v-if="reviewing && item.requester" class="request-note">Requested by {{ item.requester.name }}</p>
                <p v-if="reviewing && item.reason" class="text-weathered-ink text-[14px] whitespace-pre-wrap">{{ item.reason }}</p>
                <p v-if="item.review_note" class="text-weathered-ink text-[14px] whitespace-pre-wrap">{{ item.review_note }}</p>
                <Link v-if="item.status === 'approved' && item.gym" :href="`/gyms/${item.gym.id}`" class="request-link">Open gym page</Link>

                <template v-if="reviewing && item.status === 'pending'">
                    <form v-if="selectedId === item.id" class="decision-form grid gap-2 mt-2 text-[14px]" @submit.prevent="reviewRequest(item)">
                        <label :for="`review-note-${item.id}`">Review note (optional)</label>
                        <textarea
                            :id="`review-note-${item.id}`"
                            v-model="decisionForm.review_note"
                            rows="2"
                            maxlength="2000"
                            :readonly="decisionForm.processing"
                            :aria-invalid="Boolean(decisionForm.errors.review_note)"
                            @input="decisionForm.clearErrors('review_note')"
                        ></textarea>
                        <p v-if="decisionError || decisionForm.errors.review_note" class="text-error-ink text-[14px]" role="alert">{{ decisionError || decisionForm.errors.review_note }}</p>
                        <div class="flex flex-wrap items-center gap-y-2 gap-x-4">
                            <button type="submit" class="confirm-review" :disabled="decisionForm.processing">
                                {{ decisionForm.processing ? 'Saving…' : decisionForm.status === 'approved' ? 'Approve request' : 'Decline request' }}
                            </button>
                            <button type="button" :disabled="decisionForm.processing" @click="selectedId = null">Cancel</button>
                        </div>
                    </form>
                    <div v-else class="flex flex-wrap items-center gap-y-2 gap-x-4">
                        <button type="button" :disabled="decisionForm.processing" @click="chooseDecision(item, 'approved')">Approve</button>
                        <button type="button" :disabled="decisionForm.processing" @click="chooseDecision(item, 'rejected')">Decline</button>
                    </div>
                </template>
            </li>
        </ul>

        <div v-if="error" class="flex flex-wrap items-center gap-y-2 gap-x-4">
            <p class="text-error-ink text-[14px]" role="alert">{{ error }}</p>
            <button type="button" @click="loadRequests(requestedPage)">Try again</button>
        </div>
        <p v-else-if="!result || request.processing" class="request-note" role="status">Loading requests…</p>
        <p v-else-if="!result.data.length" class="request-note">{{ reviewing ? 'No gym requests are waiting for review.' : 'You haven’t requested a gym yet.' }}</p>

        <nav v-if="result?.last_page > 1" class="request-pagination flex flex-wrap items-center gap-y-2 gap-x-4 justify-between" aria-label="Gym request pages">
            <button type="button" :disabled="request.processing || decisionForm.processing || result.current_page === 1" @click="loadRequests(result.current_page - 1)">Previous</button>
            <span>{{ result.current_page }} of {{ result.last_page }}</span>
            <button type="button" :disabled="request.processing || decisionForm.processing || result.current_page === result.last_page" @click="loadRequests(result.current_page + 1)">Next</button>
        </nav>
    </div>
</template>

<style scoped>
@reference "../../css/app.css";

.request-card {
    @apply grid gap-1 p-4 border border-rule;
    @apply rounded-xl bg-paper wrap-anywhere;
}

.request-heading h3 {
    font-weight: 600;
}

.request-note,
.request-pagination span {
    @apply text-pencil text-[14px];
}

.request-link {
    @apply inline-flex min-h-11 items-center justify-self-start text-route-ink text-[14px] font-semibold;
}

.request-link:hover {
    color: var(--graphite);
}

.decision-form textarea {
    @apply w-full py-2 px-3 form-control resize-y;
}

.gym-request-list button {
    @apply min-h-11 px-3 rounded-md text-route-ink text-[14px] font-semibold;
}

.gym-request-list button:enabled:hover {
    @apply bg-plywood cursor-pointer;
}

.gym-request-list .confirm-review {
    @apply bg-route-tape text-route-tape-ink;
}

.gym-request-list .confirm-review:enabled:hover {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.gym-request-list button:disabled {
    opacity: 0.65;
}
</style>
