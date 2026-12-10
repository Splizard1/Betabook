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
import { climbLabel, climbLocationLabel } from "../climbLocation.js";

const props = defineProps({
    gymId: { type: Number, required: true },
    canManage: Boolean,
});
const emit = defineEmits(["place-climb", "climb-added"]);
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
const relativeDays = new Intl.RelativeTimeFormat("en-GB");
const millisecondsPerDay = 86_400_000;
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
    notice.value = adding ? "Climb added. Announcement posted." : "Climb updated.";

    if (adding) {
        Object.assign(filters, { status: "active", grade: "", colour: "" });
        emit("climb-added");
    }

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

function climbDescription(climb) {
    return [climbLabel(climb), climbLocationLabel(climb)].filter(Boolean).join(" · ");
}

function climbAge(createdAt) {
    const timestamp = Date.parse(createdAt);
    if (!Number.isFinite(timestamp)) return "";

    const days = Math.floor((Date.now() - timestamp) / millisecondsPerDay);
    return days > 0 ? relativeDays.format(-days, "day") : "Added today";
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
                        ? `Edit ${climbLabel(selectedClimb)}`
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
            class="text-error-ink text-[14px]"
            role="alert"
        >
            {{ statusError || statusForm.errors.retired }}
        </p>

        <ul v-if="climbs?.data.length" class="climb-list">
            <li v-for="climb in climbs.data" :key="climb.id">
                <Link
                    :href="`/climbs/${climb.id}`"
                    class="climb-link flex min-w-0 flex-wrap items-center gap-y-1 gap-x-2 wrap-anywhere"
                    :aria-label="`View climb ${climbDescription(climb)}`"
                    :aria-describedby="climb.created_at ? `climb-age-${climb.id}` : undefined"
                >
                    <span class="py-0.5 px-2 rounded-sm bg-route-tape text-route-tape-ink font-semibold">{{
                        climb.grade
                    }}</span>
                    <span v-if="climb.colour" class="climb-colour">{{
                        climb.colour
                    }}</span>
                    <span v-if="climbLocationLabel(climb) || climb.created_at" class="climb-location">
                        {{ climbLocationLabel(climb) }}
                        <span v-if="climbLocationLabel(climb) && climb.created_at" aria-hidden="true"> · </span>
                        <time v-if="climb.created_at" :id="`climb-age-${climb.id}`" :datetime="climb.created_at">
                            {{ climbAge(climb.created_at) }}
                        </time>
                    </span>
                </Link>
                <div class="climb-row-actions">
                    <span class="climb-post-count whitespace-nowrap tabular-nums"
                        >{{ climb.posts_count }}
                        {{ climb.posts_count === 1 ? "post" : "posts" }}</span
                    >
                    <template v-if="canManage">
                        <button
                            v-if="!climb.retired_at"
                            type="button"
                            :aria-label="`Place pin for ${climbDescription(climb)}`"
                            :disabled="busy"
                            @click="emit('place-climb', climb)"
                        >
                            Place pin
                        </button>
                        <button
                            type="button"
                            :aria-label="`Edit ${climbDescription(climb)}`"
                            :disabled="busy"
                            @click="openEditor($event, climb)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            :aria-label="`${climb.retired_at ? 'Reactivate' : 'Retire'} ${climbDescription(climb)}`"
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
            <p class="text-error-ink text-[14px]" role="alert">{{ error }}</p>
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
@reference "../../css/app.css";

.gym-climbs {
    @apply grid gap-3 mt-7;
}

.climb-heading,
.climb-filters,
.climb-list li,
.climb-row-actions,
.climb-pagination {
    @apply flex flex-wrap items-center gap-y-1 gap-x-3;
}

.climb-heading,
.climb-list li,
.climb-pagination {
    justify-content: space-between;
}

.climb-heading h2 {
    @apply text-[22px] font-semibold tracking-[-0.035em];
}

.climb-editor {
    @apply grid gap-3 p-4 border border-rule;
    @apply rounded-xl bg-paper;
}

.climb-editor h3 {
    @apply text-[18px] font-semibold;
}

.climb-list {
    @apply px-4 border border-rule;
    @apply rounded-xl bg-paper;
}

.climb-list li {
    @apply relative min-h-12 py-1.5 text-[14px];
}

.climb-list li + li {
    border-top: 1px solid var(--rule);
}

.climb-link::after {
    @apply absolute z-1;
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
    @apply relative z-2;
}

.climb-colour {
    color: var(--weathered-ink);
    text-transform: capitalize;
}

.climb-location,
.climb-post-count,
.climb-state,
.climb-pagination span {
    @apply text-pencil text-[14px];
}

.gym-climbs button {
    @apply min-h-11 rounded-md text-route-ink text-[14px] font-semibold;
}

.gym-climbs button:enabled:hover {
    @apply bg-plywood cursor-pointer;
}

.gym-climbs button:disabled {
    opacity: 0.65;
}

.gym-climbs .add-climb {
    @apply px-4 bg-route-tape text-route-tape-ink;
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
    @apply bg-plywood text-graphite;
}

.climb-filter-fields {
    @apply flex flex-wrap [align-items:end] gap-y-2 gap-x-3;
}

.climb-filter-fields > div {
    @apply grid min-w-0;
    flex: 0 1 144px;
    @apply gap-1 text-[14px] font-semibold;
}

.climb-filter-fields select {
    @apply w-full min-h-11 px-2 form-control font-normal;
}

.climb-filter-fields select:focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 4px;
}

.climb-filter-fields select:disabled {
    opacity: 0.65;
}
</style>
