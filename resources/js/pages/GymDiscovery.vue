<script setup>
import { Head, Link, useHttp } from "@inertiajs/vue3";
import { onBeforeUnmount, onMounted, ref } from "vue";
import AppHeader from "../components/AppHeader.vue";

const request = useHttp();
const mode = ref("name");
const search = ref("");
const applied = ref({ mode: "name", query: "" });
const result = ref(null);
const error = ref("");
const distanceFormat = new Intl.NumberFormat("en-GB", {
    maximumFractionDigits: 1,
});

// Select the search mode (name/city or postcode) and reset the search state.
function selectMode(value) {
    if (mode.value === value) return;

    mode.value = value;
    search.value = "";
    error.value = "";
    request.clearErrors();
}

// Load gyms from the API, applying the given filter and page number.
async function loadGyms(filter, page = 1) {
    if (request.processing) return;

    error.value = "";
    request.clearErrors();
    const nearby = filter.mode === "postcode";
    const params = new URLSearchParams({ page });
    if (filter.query) params.set(nearby ? "postcode" : "q", filter.query);

    try {
        const gyms = await request.get(
            `/api/gyms${nearby ? "/nearby" : ""}?${params}`,
        );
        if (!gyms) return;

        result.value = gyms;
        applied.value = filter;
    } catch (exception) {
        const messages = {
            429: "Too many postcode searches. Try again in a minute.",
            503: "Postcode search is temporarily unavailable. Try a name or city search.",
        };
        error.value =
            messages[exception.response?.status] ??
            "Could not load gyms. Try again.";
    }
}

function submitSearch() {
    const query = search.value.trim();
    loadGyms({
        mode: mode.value,
        query: mode.value === "postcode" ? query.toUpperCase() : query,
    });
}

function clearSearch() {
    selectMode("name");
    search.value = "";
    submitSearch();
}

function distanceLabel(distance) {
    return distance < 0.1
        ? "Under 0.1 mi"
        : `${distanceFormat.format(distance)} mi`;
}

onMounted(() => loadGyms(applied.value));
onBeforeUnmount(() => request.cancel());
</script>

<template>
    <Head title="Gyms" />
    <AppHeader />

    <main class="page-width gym-discovery max-w-[720px] page-spacing">
        <section class="gym-search" aria-labelledby="gym-discovery-title">
            <div class="gym-search-heading">
                <h1 id="gym-discovery-title">Find a climbing gym</h1>
                <Link href="/gyms/requests" class="results-action">Request a gym</Link>
            </div>

            <div class="search-modes flex flex-wrap gap-y-1 gap-x-2 mt-4" role="group" aria-label="Search by">
                <button
                    type="button"
                    :aria-pressed="mode === 'name'"
                    :disabled="request.processing"
                    @click="selectMode('name')"
                >
                    Name or city
                </button>
                <button
                    type="button"
                    :aria-pressed="mode === 'postcode'"
                    :disabled="request.processing"
                    @click="selectMode('postcode')"
                >
                    UK postcode
                </button>
            </div>

            <form class="mt-3" @submit.prevent="submitSearch">
                <label for="gym-search" class="sr-only">{{
                    mode === "postcode" ? "UK postcode" : "Gym name or city"
                }}</label>
                <div class="search-fields flex flex-wrap gap-2">
                    <input
                        id="gym-search"
                        v-model="search"
                        type="search"
                        :placeholder="
                            mode === 'postcode'
                                ? 'e.g. SA1 2AL'
                                : 'Gym name or city'
                        "
                        :maxlength="mode === 'postcode' ? 20 : 255"
                        :required="mode === 'postcode'"
                        :readonly="request.processing"
                        :aria-invalid="Boolean(request.errors.postcode)"
                        :aria-describedby="
                            request.errors.postcode
                                ? 'gym-search-error'
                                : undefined
                        "
                        @input="request.clearErrors()"
                    />
                    <button type="submit" :disabled="request.processing">
                        {{ mode === "postcode" ? "Find nearby" : "Search" }}
                    </button>
                </div>
                <p
                    v-if="request.errors.postcode || error"
                    id="gym-search-error"
                    class="mt-2 text-error-ink text-[14px]"
                    role="alert"
                >
                    {{ request.errors.postcode || error }}
                </p>
            </form>
        </section>

        <section class="grid gap-3 mt-6" aria-labelledby="gym-results-title">
            <header class="results-header flex flex-wrap items-center justify-between gap-y-2 gap-x-4">
                <div>
                    <h2 id="gym-results-title">
                        {{
                            applied.mode === "postcode"
                                ? "Closest gyms"
                                : applied.query
                                  ? "Search results"
                                  : "All gyms"
                        }}
                    </h2>
                    <p v-if="applied.mode === 'postcode'" class="results-note">
                        Within {{ result.radius_miles }} miles of
                        {{ applied.query }}, measured in a straight line.
                    </p>
                </div>
                <button
                    v-if="applied.query"
                    type="button"
                    class="results-action"
                    :disabled="request.processing"
                    @click="clearSearch"
                >
                    Clear search
                </button>
            </header>

            <p v-if="request.processing" class="results-note" role="status">
                {{ result ? "Updating gyms…" : "Loading gyms…" }}
            </p>
            <ul v-if="result?.data.length" class="grid gap-2">
                <li v-for="gym in result.data" :key="gym.id">
                    <Link :href="`/gyms/${gym.id}`" class="gym-result">
                        <span>
                            <strong>{{ gym.name }}</strong>
                            <span class="result-detail">{{
                                [gym.city, gym.postcode]
                                    .filter(Boolean)
                                    .join(" · ")
                            }}</span>
                        </span>
                        <span class="result-meta tabular-nums">
                            <strong v-if="gym.distance_miles != null">{{
                                distanceLabel(gym.distance_miles)
                            }}</strong>
                            <span class="result-detail"
                                >{{ gym.active_climbs_count }}
                                {{
                                    gym.active_climbs_count === 1
                                        ? "active climb"
                                        : "active climbs"
                                }}</span
                            >
                        </span>
                    </Link>
                </li>
            </ul>
            <template v-else-if="result && !request.processing">
                <p v-if="applied.mode === 'postcode'" class="results-note">
                    No listed gyms with a postcode within
                    {{ result.radius_miles }} miles.
                </p>
                <p v-else class="results-note">
                    {{
                        applied.query
                            ? "No gyms match that name or city."
                            : "No gyms are listed yet."
                    }}
                </p>
            </template>
            <button
                v-else-if="error && !request.processing"
                type="button"
                class="results-action"
                @click="loadGyms(applied)"
            >
                Try again
            </button>

            <nav
                v-if="result?.last_page > 1"
                class="results-pagination flex flex-wrap items-center justify-between gap-y-2 gap-x-4"
                aria-label="Gym result pages"
            >
                <button
                    type="button"
                    class="results-action"
                    :disabled="request.processing || result.current_page === 1"
                    @click="loadGyms(applied, result.current_page - 1)"
                >
                    Previous
                </button>
                <span>{{ result.current_page }} of {{ result.last_page }}</span>
                <button
                    type="button"
                    class="results-action"
                    :disabled="
                        request.processing ||
                        result.current_page === result.last_page
                    "
                    @click="loadGyms(applied, result.current_page + 1)"
                >
                    Next
                </button>
            </nav>
        </section>
    </main>
</template>

<style scoped>
@reference "../../css/app.css";

.gym-search {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.gym-search h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold tracking-[-0.045em] leading-[1.1] text-balance;
}

.gym-search-heading {
    @apply flex flex-wrap items-center justify-between gap-y-1 gap-x-4;
}

.gym-search-heading a {
    @apply inline-flex items-center;
}

.search-modes button {
    @apply min-h-11 px-3 rounded-md text-pencil text-[14px] font-semibold;
}

.search-modes button[aria-pressed="true"] {
    @apply bg-plywood text-graphite;
}

.search-fields input {
    flex: 1 1 160px;
    @apply min-w-0 min-h-11 px-3 form-control;
}

.search-fields button {
    @apply min-h-11 px-4 rounded-md bg-route-tape text-route-tape-ink text-[14px] font-semibold;
}

.gym-discovery button:enabled {
    cursor: pointer;
}

.gym-discovery button:disabled {
    opacity: 0.65;
}

.search-modes button:hover:enabled {
    color: var(--route-ink);
}

.search-fields button:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.results-header h2 {
    @apply text-[22px] font-semibold tracking-[-0.035em];
}

.results-note,
.results-pagination span,
.result-detail {
    @apply text-pencil text-[14px];
}

.results-action {
    @apply justify-self-start min-h-11 text-route-ink text-[14px] font-semibold;
}

.results-action:hover:not(:disabled) {
    color: var(--graphite);
}

.gym-result {
    @apply flex flex-wrap items-center justify-between gap-y-2 gap-x-4 py-3 px-4 border border-rule;
    @apply rounded-xl bg-paper wrap-anywhere;
}

.gym-result:hover {
    background: color-mix(in srgb, var(--paper) 88%, var(--route-tape));
}

.gym-result > span {
    @apply grid gap-0.5;
}

.gym-result strong {
    font-weight: 600;
}

.result-meta strong {
    color: var(--route-ink);
}
</style>
