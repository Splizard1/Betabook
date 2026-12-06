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
    <div class="gym-request-list">
        <p v-if="status" class="request-note" role="status">{{ status }}</p>

        <ul v-if="result?.data.length" class="request-items">
            <li v-for="item in result.data" :key="item.id" class="request-card">
                <header class="request-heading">
                    <h3>{{ item.gym?.name ?? item.gym_details?.name ?? 'Gym request' }}</h3>
                    <span class="request-status">{{ statusLabels[item.status] }}</span>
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
                <p v-if="reviewing && item.reason" class="request-message">{{ item.reason }}</p>
                <p v-if="item.review_note" class="request-message">{{ item.review_note }}</p>
                <Link v-if="item.status === 'approved' && item.gym" :href="`/gyms/${item.gym.id}`" class="request-link">Open gym page</Link>

                <template v-if="reviewing && item.status === 'pending'">
                    <form v-if="selectedId === item.id" class="decision-form" @submit.prevent="reviewRequest(item)">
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
                        <p v-if="decisionError || decisionForm.errors.review_note" class="request-error" role="alert">{{ decisionError || decisionForm.errors.review_note }}</p>
                        <div class="request-actions">
                            <button type="submit" class="confirm-review" :disabled="decisionForm.processing">
                                {{ decisionForm.processing ? 'Saving…' : decisionForm.status === 'approved' ? 'Approve request' : 'Decline request' }}
                            </button>
                            <button type="button" :disabled="decisionForm.processing" @click="selectedId = null">Cancel</button>
                        </div>
                    </form>
                    <div v-else class="request-actions">
                        <button type="button" :disabled="decisionForm.processing" @click="chooseDecision(item, 'approved')">Approve</button>
                        <button type="button" :disabled="decisionForm.processing" @click="chooseDecision(item, 'rejected')">Decline</button>
                    </div>
                </template>
            </li>
        </ul>

        <div v-if="error" class="request-actions">
            <p class="request-error" role="alert">{{ error }}</p>
            <button type="button" @click="loadRequests(requestedPage)">Try again</button>
        </div>
        <p v-else-if="!result || request.processing" class="request-note" role="status">Loading requests…</p>
        <p v-else-if="!result.data.length" class="request-note">{{ reviewing ? 'No gym requests are waiting for review.' : 'You haven’t requested a gym yet.' }}</p>

        <nav v-if="result?.last_page > 1" class="request-pagination" aria-label="Gym request pages">
            <button type="button" :disabled="request.processing || decisionForm.processing || result.current_page === 1" @click="loadRequests(result.current_page - 1)">Previous</button>
            <span>{{ result.current_page }} of {{ result.last_page }}</span>
            <button type="button" :disabled="request.processing || decisionForm.processing || result.current_page === result.last_page" @click="loadRequests(result.current_page + 1)">Next</button>
        </nav>
    </div>
</template>

<style scoped>
.gym-request-list,
.request-items {
    display: grid;
    gap: 12px;
}

.request-card {
    display: grid;
    gap: 4px;
    padding: 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    overflow-wrap: anywhere;
}

.request-heading,
.request-actions,
.request-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 16px;
}

.request-heading,
.request-pagination {
    justify-content: space-between;
}

.request-heading h3 {
    font-weight: 600;
}

.request-status {
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--plywood);
    color: var(--weathered-ink);
    font-size: 13px;
}

.request-note,
.request-pagination span {
    color: var(--pencil);
    font-size: 14px;
}

.request-message {
    color: var(--weathered-ink);
    font-size: 14px;
    white-space: pre-wrap;
}

.request-link {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    justify-self: start;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 3px;
}

.decision-form {
    display: grid;
    gap: 8px;
    margin-top: 8px;
    font-size: 14px;
}

.decision-form textarea {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
    resize: vertical;
}

.gym-request-list button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.gym-request-list button:enabled:hover {
    background: var(--plywood);
    cursor: pointer;
}

.gym-request-list .confirm-review {
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.gym-request-list .confirm-review:enabled:hover {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
}

.gym-request-list button:disabled {
    opacity: 0.65;
}

.request-error {
    color: var(--error-ink);
    font-size: 14px;
}
</style>
