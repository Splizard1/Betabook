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

    <main class="page-width gym-discovery">
        <section class="gym-search" aria-labelledby="gym-discovery-title">
            <div class="gym-search-heading">
                <h1 id="gym-discovery-title">Find a climbing gym</h1>
                <Link href="/gyms/requests" class="results-action">Request a gym</Link>
            </div>

            <div class="search-modes" role="group" aria-label="Search by">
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

            <form class="search-form" @submit.prevent="submitSearch">
                <label for="gym-search" class="sr-only">{{
                    mode === "postcode" ? "UK postcode" : "Gym name or city"
                }}</label>
                <div class="search-fields">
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
                    class="search-error"
                    role="alert"
                >
                    {{ request.errors.postcode || error }}
                </p>
            </form>
        </section>

        <section class="gym-results" aria-labelledby="gym-results-title">
            <header class="results-header">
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
            <ul v-if="result?.data.length" class="gym-results-list">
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
                        <span class="result-meta">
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
                class="results-pagination"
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
.gym-discovery {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.gym-search {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.gym-search h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.1;
    text-wrap: balance;
}

.gym-search-heading {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 4px 16px;
}

.gym-search-heading a {
    display: inline-flex;
    align-items: center;
}

.search-modes {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 8px;
    margin-top: 16px;
}

.search-modes button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--pencil);
    font-size: 14px;
    font-weight: 600;
}

.search-modes button[aria-pressed="true"] {
    background: var(--plywood);
    color: var(--graphite);
}

.search-form {
    margin-top: 12px;
}

.search-fields {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.search-fields input {
    flex: 1 1 160px;
    min-width: 0;
    min-height: 44px;
    padding-inline: 12px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
    background: var(--control-fill);
}

.search-fields button {
    min-height: 44px;
    padding-inline: 16px;
    border-radius: 6px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-size: 14px;
    font-weight: 600;
}

.gym-discovery button:enabled {
    cursor: pointer;
}

.gym-discovery button:disabled {
    opacity: 0.65;
}

.search-modes button:hover:enabled,
.results-action:hover:enabled {
    color: var(--route-ink);
}

.search-fields button:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.search-error {
    margin-top: 8px;
    color: var(--error-ink);
    font-size: 14px;
}

.gym-results {
    display: grid;
    gap: 12px;
    margin-top: 24px;
}

.results-header,
.results-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
}

.results-header h2 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.results-note,
.results-pagination span,
.result-detail {
    color: var(--pencil);
    font-size: 14px;
}

.results-credit {
    text-decoration: underline;
    text-underline-offset: 3px;
}

.results-action {
    justify-self: start;
    min-height: 44px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 3px;
}

.gym-results-list {
    display: grid;
    gap: 8px;
}

.gym-result {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
    padding: 12px 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    overflow-wrap: anywhere;
}

.gym-result:hover {
    background: color-mix(in srgb, var(--paper) 88%, var(--route-tape));
}

.gym-result > span {
    display: grid;
    gap: 2px;
}

.gym-result strong {
    font-weight: 600;
}

.result-meta {
    font-variant-numeric: tabular-nums;
}

.result-meta strong {
    color: var(--route-ink);
}
</style>
