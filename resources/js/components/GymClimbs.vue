<script setup>
import { useHttp } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import GymClimbForm from './GymClimbForm.vue';

const props = defineProps({
    gymId: { type: Number, required: true },
    canManage: Boolean,
});
const request = useHttp();
const statusForm = useHttp({ retired: false });
const climbs = ref(null);
const filter = ref('active');
const error = ref('');
const statusError = ref('');
const notice = ref('');
const editing = ref(false);
const selectedClimb = ref(null);
const heading = ref(null);
const editorHeading = ref(null);
const busy = computed(() => request.processing || statusForm.processing || editing.value);
let editTrigger;
let requestedPage = 1;
let active = true;

async function loadClimbs(page = 1, focusHeading = false) {
    if (!active || request.processing) return;

    requestedPage = page;
    error.value = '';
    const query = new URLSearchParams({ page, status: filter.value });

    try {
        const result = await request.get(`/api/gyms/${props.gymId}/climbs?${query}`);
        if (!active || !result) return;

        // The last page can disappear when its last climb is retired or reactivated.
        if (page > result.last_page) {
            await loadClimbs(result.last_page, focusHeading);
            return;
        }

        climbs.value = result;
        if (focusHeading) {
            await nextTick();
            heading.value?.focus();
        }
    } catch {
        if (active) error.value = 'Could not load climbs. Try again.';
    }
}

function showClimbs(status) {
    if (busy.value || filter.value === status) return;

    filter.value = status;
    climbs.value = null;
    statusError.value = '';
    statusForm.clearErrors();
    notice.value = '';
    loadClimbs();
}

async function openEditor(event, climb = null) {
    editTrigger = event.currentTarget;
    selectedClimb.value = climb;
    statusError.value = '';
    statusForm.clearErrors();
    notice.value = '';
    editing.value = true;
    await nextTick();
    editorHeading.value?.focus();
}

async function closeEditor() {
    editing.value = false;
    selectedClimb.value = null;
    await nextTick();
    const target = editTrigger?.isConnected ? editTrigger : heading.value;
    target?.focus({ preventScroll: true });
    editTrigger = null;
}

function reconcileClimb(saved) {
    const list = climbs.value;
    if (!list) return;

    const belongsInList = Boolean(saved.retired_at) === (filter.value === 'retired');
    if (belongsInList) {
        list.data = list.data.map((climb) => climb.id === saved.id ? { ...climb, ...saved } : climb);
    } else {
        list.data = list.data.filter((climb) => climb.id !== saved.id);
    }
}

async function climbSaved(saved) {
    const adding = selectedClimb.value === null;
    notice.value = adding ? 'Climb added.' : 'Climb updated.';

    if (adding) {
        filter.value = 'active';
        climbs.value = null;
    } else {
        reconcileClimb(saved);
    }

    await closeEditor();
    await loadClimbs(adding ? 1 : climbs.value?.current_page);
}

async function changeClimbStatus(climb) {
    if (!props.canManage || busy.value) return;

    statusError.value = '';
    statusForm.clearErrors();
    notice.value = '';
    statusForm.retired = !climb.retired_at;

    try {
        const saved = await statusForm.patch(`/api/climbs/${climb.id}`);
        if (!active || !saved) return;

        notice.value = saved.retired_at ? 'Climb retired.' : 'Climb reactivated.';
        // Keep the list accurate if the refresh fails after the status has been saved.
        reconcileClimb(saved);
        heading.value?.focus({ preventScroll: true });
        await loadClimbs(climbs.value?.current_page);
    } catch (exception) {
        if (!active) return;

        const messages = {
            401: 'Sign in again to manage climbs.',
            403: 'You do not have permission to manage climbs at this gym.',
            404: 'This climb is no longer available.',
            409: 'Verify your email before managing climbs.',
            419: 'Your session expired. Refresh the page and try again.',
        };
        statusError.value = messages[exception.response?.status] ?? 'Could not change the climb status. Try again.';
    }
}

function climbLabel(climb) {
    return [climb.grade, climb.colour, `#${climb.id}`].filter(Boolean).join(' ');
}

onMounted(() => loadClimbs());
onBeforeUnmount(() => {
    active = false;
    request.cancel();
    statusForm.cancel();
});
</script>

<template>
    <section id="gym-climbs" class="gym-climbs" aria-labelledby="gym-climb-heading">
        <div class="climb-heading">
            <h2 id="gym-climb-heading" ref="heading" tabindex="-1">{{ filter === 'active' ? 'Active climbs' : 'Retired climbs' }}</h2>
            <button v-if="canManage && !editing" type="button" class="add-climb" :disabled="busy" @click="openEditor($event)">Add climb</button>
        </div>

        <div v-if="canManage" class="climb-filters" role="group" aria-label="Climb status">
            <button type="button" :aria-pressed="filter === 'active'" :disabled="busy" @click="showClimbs('active')">Active</button>
            <button type="button" :aria-pressed="filter === 'retired'" :disabled="busy" @click="showClimbs('retired')">Retired</button>
        </div>

        <section v-if="editing" class="climb-editor" aria-labelledby="climb-edit-heading">
            <h3 id="climb-edit-heading" ref="editorHeading" tabindex="-1">{{ selectedClimb ? `Edit climb #${selectedClimb.id}` : 'Add a climb' }}</h3>
            <GymClimbForm :gym-id="gymId" :climb="selectedClimb" @saved="climbSaved" @cancel="closeEditor" />
        </section>

        <p v-if="statusForm.processing || notice" class="climb-state" role="status">{{ statusForm.processing ? 'Updating climb…' : notice }}</p>
        <p v-if="statusError || statusForm.errors.retired" class="climb-error" role="alert">{{ statusError || statusForm.errors.retired }}</p>

        <ul v-if="climbs?.data.length" class="climb-list">
            <li v-for="climb in climbs.data" :key="climb.id">
                <div class="climb-details">
                    <span class="climb-grade" :title="climb.grade_system">{{ climb.grade }}</span>
                    <span v-if="climb.colour" class="climb-colour">{{ climb.colour }}</span>
                    <span v-if="canManage" class="climb-reference">{{ climb.grade_system }} · #{{ climb.id }}</span>
                </div>
                <div class="climb-row-actions">
                    <span class="climb-post-count">{{ climb.posts_count }} {{ climb.posts_count === 1 ? 'post' : 'posts' }}</span>
                    <template v-if="canManage">
                        <button type="button" :aria-label="`Edit ${climbLabel(climb)}`" :disabled="busy" @click="openEditor($event, climb)">Edit</button>
                        <button
                            type="button"
                            :aria-label="`${climb.retired_at ? 'Reactivate' : 'Retire'} ${climbLabel(climb)}`"
                            :disabled="busy"
                            @click="changeClimbStatus(climb)"
                        >{{ climb.retired_at ? 'Reactivate' : 'Retire' }}</button>
                    </template>
                </div>
            </li>
        </ul>

        <div v-if="error" class="climb-load-error">
            <p class="climb-error" role="alert">{{ error }}</p>
            <button type="button" :disabled="busy" @click="loadClimbs(requestedPage)">Try again</button>
        </div>
        <p v-else-if="!climbs || request.processing" class="climb-state" role="status">Loading climbs…</p>
        <p v-else-if="!climbs.data.length" class="climb-state">{{ filter === 'active' ? 'No active climbs yet.' : 'No retired climbs yet.' }}</p>

        <nav v-if="climbs?.last_page > 1" class="climb-pagination" aria-label="Climb pages">
            <button type="button" :disabled="busy || climbs.current_page === 1" @click="loadClimbs(climbs.current_page - 1, true)">Previous</button>
            <span aria-live="polite">{{ climbs.current_page }} of {{ climbs.last_page }}</span>
            <button type="button" :disabled="busy || climbs.current_page === climbs.last_page" @click="loadClimbs(climbs.current_page + 1, true)">Next</button>
        </nav>
    </section>
</template>

<style scoped>
.gym-climbs {
    display: grid;
    gap: 12px;
    margin-top: 28px;
}

.climb-heading,
.climb-filters,
.climb-list li,
.climb-row-actions,
.climb-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 12px;
}

.climb-heading,
.climb-list li,
.climb-pagination {
    justify-content: space-between;
}

.climb-heading h2 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.climb-editor {
    display: grid;
    gap: 12px;
    padding: 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.climb-editor h3 {
    font-size: 18px;
    font-weight: 600;
}

.climb-list {
    padding-inline: 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.climb-list li {
    min-height: 48px;
    padding-block: 6px;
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

.climb-reference,
.climb-post-count,
.climb-state,
.climb-pagination span {
    color: var(--pencil);
    font-size: 14px;
}

.climb-post-count {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.gym-climbs button {
    min-height: 44px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.gym-climbs button:enabled:hover {
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 3px;
}

.gym-climbs button:disabled {
    opacity: 0.65;
}

.gym-climbs .add-climb {
    padding-inline: 16px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.gym-climbs .add-climb:enabled:hover {
    background: color-mix(in srgb, var(--route-tape) 90%, var(--route-tape-ink));
    text-decoration: none;
}

.climb-filters button,
.climb-row-actions button {
    padding-inline: 8px;
}

.climb-filters button[aria-pressed='true'] {
    background: var(--plywood);
    color: var(--graphite);
}

.climb-error {
    color: var(--error-ink);
    font-size: 14px;
}
</style>
