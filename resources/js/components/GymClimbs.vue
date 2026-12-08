<script setup>
import { Link, useHttp, useRemember } from "@inertiajs/vue3";
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
} from "vue";
import GymClimbForm from "./GymClimbForm.vue";
import { climbLocationLabel } from "../climbLocation.js";

const props = defineProps({
    gymId: { type: Number, required: true },
    canManage: Boolean,
});
const emit = defineEmits(["place-climb"]);
const request = useHttp();
const statusForm = useHttp({ retired: false });
const climbs = ref(null);
const filters = useRemember(
    reactive({ status: "active", grade: "", colour: "", page: 1 }),
    `GymClimbs:${props.gymId}`,
);
const filterOptions = ref(null);
const hasDetailFilters = computed(() =>
    Boolean(filters.grade || filters.colour),
);
const optionOrder = new Intl.Collator("en-GB", {
    numeric: true,
    sensitivity: "base",
});
const grades = computed(() =>
    filterChoices(filters.grade, filterOptions.value?.grades),
);
const colours = computed(() =>
    filterChoices(filters.colour, filterOptions.value?.colours),
);
const error = ref("");
const statusError = ref("");
const notice = ref("");
const editing = ref(false);
const selectedClimb = ref(null);
const heading = ref(null);
const editorHeading = ref(null);
const busy = computed(
    () => request.processing || statusForm.processing || editing.value,
);
let editTrigger;
let requestedPage = 1;
let active = true;

function filterChoices(selected, options = []) {
    return [...new Set([...options, selected].filter(Boolean))].sort(
        optionOrder.compare,
    );
}

async function loadClimbs(
    page = 1,
    { focusHeading = false, refreshFilters = false } = {},
) {
    if (!active || request.processing) return;

    requestedPage = page;
    error.value = "";
    const query = new URLSearchParams({ page, status: filters.status });
    if (filters.grade) query.set("grade", filters.grade);
    if (filters.colour) query.set("colour", filters.colour);
    if (!filterOptions.value || refreshFilters)
        query.set("include_filters", "1");

    try {
        const result = await request.get(
            `/api/gyms/${props.gymId}/climbs?${query}`,
        );
        if (!active) return;
        if (!result) throw new Error("Climb filters were rejected.");
        if (result.filters) filterOptions.value = result.filters;

        // The last page can disappear when its last climb is retired or reactivated.
        if (page > result.last_page) {
            await loadClimbs(result.last_page, { focusHeading });
            return;
        }

        climbs.value = result;
        filters.page = result.current_page;
        if (focusHeading) {
            await nextTick();
            heading.value?.focus();
        }
    } catch {
        if (active) error.value = "Could not load climbs. Try again.";
    }
}

function applyFilters(values) {
    if (
        busy.value ||
        Object.entries(values).every(([key, value]) => filters[key] === value)
    )
        return;

    Object.assign(filters, values);
    climbs.value = null;
    statusError.value = "";
    statusForm.clearErrors();
    notice.value = "";
    loadClimbs();
}

async function openEditor(event, climb = null) {
    editTrigger = event.currentTarget;
    selectedClimb.value = climb;
    statusError.value = "";
    statusForm.clearErrors();
    notice.value = "";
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

    const belongsInList =
        Boolean(saved.retired_at) === (filters.status === "retired");
    if (belongsInList) {
        list.data = list.data.map((climb) =>
            climb.id === saved.id ? { ...climb, ...saved } : climb,
        );
    } else {
        list.data = list.data.filter((climb) => climb.id !== saved.id);
    }
}

async function climbSaved(saved, place) {
    const adding = selectedClimb.value === null;
    // If the climb was added, switch to the active climbs list and clear any filters that would hide it.
    const page = adding ? 1 : climbs.value?.current_page;
    notice.value = adding ? "Climb added." : "Climb updated.";

    if (adding)
        Object.assign(filters, { status: "active", grade: "", colour: "" });

    if (adding || hasDetailFilters.value) {
        climbs.value = null;
    } else {
        reconcileClimb(saved);
    }

    await closeEditor();
    if (place) emit("place-climb", saved);
    await loadClimbs(page, { refreshFilters: true });
}

async function changeClimbStatus(climb) {
    if (!props.canManage || busy.value) return;

    statusError.value = "";
    statusForm.clearErrors();
    notice.value = "";
    statusForm.retired = !climb.retired_at;

    try {
        const saved = await statusForm.patch(`/api/climbs/${climb.id}`);
        if (!active || !saved) return;

        notice.value = saved.retired_at
            ? "Climb retired."
            : "Climb reactivated.";
        // Keep the list accurate if the refresh fails after the status has been saved.
        reconcileClimb(saved);
        heading.value?.focus({ preventScroll: true });
        await loadClimbs(climbs.value?.current_page);
    } catch (exception) {
        if (!active) return;

        const messages = {
            401: "Sign in again to manage climbs.",
            403: "You do not have permission to manage climbs at this gym.",
            404: "This climb is no longer available.",
            409: "Verify your email before managing climbs.",
            419: "Your session expired. Refresh the page and try again.",
        };
        statusError.value =
            messages[exception.response?.status] ??
            "Could not change the climb status. Try again.";
    }
}

function climbLabel(climb) {
    return [climb.grade, climb.colour, `#${climb.id}`]
        .filter(Boolean)
        .join(" ");
}

onMounted(() => loadClimbs(filters.page));
onBeforeUnmount(() => {
    active = false;
    request.cancel();
    statusForm.cancel();
});
</script>

<template>
    <section
        id="gym-climbs"
        class="gym-climbs"
        aria-labelledby="gym-climb-heading"
    >
        <div class="climb-heading">
            <h2 id="gym-climb-heading" ref="heading" tabindex="-1">
                {{
                    filters.status === "active"
                        ? "Active climbs"
                        : "Retired climbs"
                }}
            </h2>
            <button
                v-if="canManage && !editing"
                type="button"
                class="add-climb"
                :disabled="busy"
                @click="openEditor($event)"
            >
                Add climb
            </button>
        </div>

        <div class="climb-filters" role="group" aria-label="Climb status">
            <button
                type="button"
                :aria-pressed="filters.status === 'active'"
                :disabled="busy"
                @click="applyFilters({ status: 'active' })"
            >
                Active
            </button>
            <button
                type="button"
                :aria-pressed="filters.status === 'retired'"
                :disabled="busy"
                @click="applyFilters({ status: 'retired' })"
            >
                Retired
            </button>
        </div>

        <div
            class="climb-filter-fields"
            role="group"
            aria-label="Filter climbs"
        >
            <div>
                <label for="gym-climb-grade">Grade</label>
                <select
                    id="gym-climb-grade"
                    :value="filters.grade"
                    :disabled="busy || !filterOptions"
                    @change="applyFilters({ grade: $event.target.value })"
                >
                    <option value="">Any grade</option>
                    <option v-for="grade in grades" :key="grade" :value="grade">
                        {{ grade }}
                    </option>
                </select>
            </div>
            <div>
                <label for="gym-climb-colour">Hold colour</label>
                <select
                    id="gym-climb-colour"
                    :value="filters.colour"
                    :disabled="busy || !filterOptions"
                    @change="applyFilters({ colour: $event.target.value })"
                >
                    <option value="">Any colour</option>
                    <option
                        v-for="colour in colours"
                        :key="colour"
                        :value="colour"
                    >
                        {{ colour }}
                    </option>
                </select>
            </div>
            <button
                v-if="hasDetailFilters"
                type="button"
                :disabled="busy"
                @click="applyFilters({ grade: '', colour: '' })"
            >
                Clear filters
            </button>
        </div>

        <section
            v-if="editing"
            class="climb-editor"
            aria-labelledby="climb-edit-heading"
        >
            <h3 id="climb-edit-heading" ref="editorHeading" tabindex="-1">
                {{
                    selectedClimb
                        ? `Edit climb #${selectedClimb.id}`
                        : "Add a climb"
                }}
            </h3>
            <GymClimbForm
                :gym-id="gymId"
                :climb="selectedClimb"
                @saved="climbSaved"
                @cancel="closeEditor"
            />
        </section>

        <p
            v-if="statusForm.processing || notice"
            class="climb-state"
            role="status"
        >
            {{ statusForm.processing ? "Updating climb…" : notice }}
        </p>
        <p
            v-if="statusError || statusForm.errors.retired"
            class="climb-error"
            role="alert"
        >
            {{ statusError || statusForm.errors.retired }}
        </p>

        <ul v-if="climbs?.data.length" class="climb-list">
            <li v-for="climb in climbs.data" :key="climb.id">
                <Link
                    :href="`/climbs/${climb.id}`"
                    class="climb-details climb-link"
                    :aria-label="`View climb ${climbLabel(climb)}`"
                >
                    <span class="climb-grade" :title="climb.grade_system">{{
                        climb.grade
                    }}</span>
                    <span v-if="climb.colour" class="climb-colour">{{
                        climb.colour
                    }}</span>
                    <span class="climb-reference"
                        >{{ [canManage && climb.grade_system, `#${climb.id}`, climbLocationLabel(climb)].filter(Boolean).join(" · ") }}</span
                    >
                </Link>
                <div class="climb-row-actions">
                    <span class="climb-post-count"
                        >{{ climb.posts_count }}
                        {{ climb.posts_count === 1 ? "post" : "posts" }}</span
                    >
                    <template v-if="canManage">
                        <button
                            v-if="!climb.retired_at"
                            type="button"
                            :aria-label="`Place ${climbLabel(climb)} on layout`"
                            :disabled="busy"
                            @click="emit('place-climb', climb)"
                        >
                            Place pin
                        </button>
                        <button
                            type="button"
                            :aria-label="`Edit ${climbLabel(climb)}`"
                            :disabled="busy"
                            @click="openEditor($event, climb)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            :aria-label="`${climb.retired_at ? 'Reactivate' : 'Retire'} ${climbLabel(climb)}`"
                            :disabled="busy"
                            @click="changeClimbStatus(climb)"
                        >
                            {{ climb.retired_at ? "Reactivate" : "Retire" }}
                        </button>
                    </template>
                </div>
            </li>
        </ul>

        <div v-if="error" class="climb-load-error">
            <p class="climb-error" role="alert">{{ error }}</p>
            <button
                type="button"
                :disabled="busy"
                @click="loadClimbs(requestedPage)"
            >
                Try again
            </button>
        </div>
        <p
            v-else-if="!climbs || request.processing"
            class="climb-state"
            role="status"
        >
            Loading climbs…
        </p>
        <p v-else-if="!climbs.data.length" class="climb-state">
            {{
                hasDetailFilters
                    ? "No climbs match those filters."
                    : filters.status === "active"
                      ? "No active climbs yet."
                      : "No retired climbs yet."
            }}
        </p>

        <nav
            v-if="climbs?.last_page > 1"
            class="climb-pagination"
            aria-label="Climb pages"
        >
            <button
                type="button"
                :disabled="busy || climbs.current_page === 1"
                @click="
                    loadClimbs(climbs.current_page - 1, { focusHeading: true })
                "
            >
                Previous
            </button>
            <span aria-live="polite"
                >{{ climbs.current_page }} of {{ climbs.last_page }}</span
            >
            <button
                type="button"
                :disabled="busy || climbs.current_page === climbs.last_page"
                @click="
                    loadClimbs(climbs.current_page + 1, { focusHeading: true })
                "
            >
                Next
            </button>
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
    position: relative;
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

.climb-link::after {
    position: absolute;
    z-index: 1;
    inset: 0;
    border-radius: 4px;
    content: '';
}

.climb-link:hover::after {
    background: color-mix(in srgb, var(--route-tape) 20%, transparent);
}

.climb-link:focus-visible {
    outline: none;
}

.climb-link:focus-visible::after {
    outline: 2px solid var(--route-ink);
    outline-offset: -2px;
}

.climb-row-actions button {
    position: relative;
    z-index: 2;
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
    background: var(--plywood);
    cursor: pointer;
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
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.climb-filters button,
.climb-row-actions button,
.climb-filter-fields button,
.climb-load-error button {
    padding-inline: 8px;
}

.climb-filters button[aria-pressed="true"] {
    background: var(--plywood);
    color: var(--graphite);
}

.climb-filter-fields {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 8px 12px;
}

.climb-filter-fields > div {
    display: grid;
    min-width: 0;
    flex: 0 1 144px;
    gap: 4px;
    font-size: 14px;
    font-weight: 600;
}

.climb-filter-fields select {
    width: 100%;
    min-height: 44px;
    padding-inline: 8px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
    font-weight: 400;
}

.climb-filter-fields select:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 4px;
}

.climb-filter-fields select:disabled {
    opacity: 0.65;
}

.climb-error {
    color: var(--error-ink);
    font-size: 14px;
}
</style>
