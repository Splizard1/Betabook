<script setup>
import { useHttp } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { climbLocationLabel } from '../climbLocation.js';

const props = defineProps({
    disabled: Boolean,
    gymOnly: Boolean,
    climbRequired: Boolean,
    postcodeSearch: Boolean,
    initialGym: { type: Object, default: null },
    initialClimb: { type: Object, default: null },
});
const id = useId();
const climbId = defineModel({ type: Number, default: null });
const gymId = defineModel('gymId', { type: Number, default: null });

const gymRequest = useHttp();
const climbRequest = useHttp();
const gymResults = ref(null);
const climbResults = ref(null);
const gymError = ref('');
const climbError = ref('');
const search = ref('');
const searchMode = ref('name');
const submittedSearch = ref({ mode: 'name', query: '' });
const gym = ref(props.initialGym);
const gyms = computed(() => gymResults.value?.data ?? []);
const climbs = computed(() => climbResults.value?.data ?? []);
const pinnedClimb = computed(() => {
    const climb = props.initialClimb;
    return climb && climb.gym_id === gym.value?.id && !climbs.value.some((option) => option.id === climb.id) ? climb : null;
});
const gymLabel = (gym) => [gym.name, gym.city].filter(Boolean).join(' · ');
const distanceFormat = new Intl.NumberFormat('en-GB', { maximumFractionDigits: 1 });

function optionLabel(option) {
    const distance = option.distance_miles;
    if (distance == null) return gymLabel(option);

    const miles = distance < 0.1 ? 'Under 0.1 mi' : `${distanceFormat.format(distance)} mi`;
    return [option.name, miles, option.city].filter(Boolean).join(' · ');
}

function climbLabel(climb) {
    const label = [climb.colour, [climb.grade, climb.grade_system].filter(Boolean).join(' '), climbLocationLabel(climb)];
    if (climb.retired_at) label.push('Retired');

    return `${label.filter(Boolean).join(' · ')} (#${climb.id})`;
}

async function loadGyms(page = 1) {
    if (gymRequest.processing) return;

    gymError.value = '';
    gymRequest.clearErrors();
    // Load more results for the submitted search, even if the input has changed.
    const nearby = submittedSearch.value.mode === 'postcode';
    const params = new URLSearchParams({ page });
    if (submittedSearch.value.query) params.set(nearby ? 'postcode' : 'q', submittedSearch.value.query);

    try {
        const result = await gymRequest.get(`/api/gyms${nearby ? '/nearby' : ''}?${params}`);
        if (!result) return;

        gymResults.value = {
            ...result,
            data: page === 1 ? result.data : [...gyms.value, ...result.data],
        };
    } catch (error) {
        const messages = {
            429: 'Too many postcode searches. Try again in a minute.',
            503: 'Postcode search is temporarily unavailable. Try a name or city search.',
        };
        const postcodeError = nearby ? messages[error.response?.status] : undefined;
        gymError.value = postcodeError ?? 'Could not load gyms. Try searching again.';
    }
}

function searchGyms() {
    if (props.disabled || gymRequest.processing) return;

    const query = search.value.trim();
    if (searchMode.value === 'postcode' && !query) {
        gymRequest.setError('postcode', 'Enter a full UK postcode.');
        return;
    }

    submittedSearch.value = { mode: searchMode.value, query };
    gymResults.value = null;
    loadGyms();
}

function selectSearchMode(mode) {
    if (searchMode.value === mode) return;

    searchMode.value = mode;
    search.value = '';
    gymResults.value = null;
    gymError.value = '';
    gymRequest.clearErrors();

    if (mode === 'name') searchGyms();
}

async function loadClimbs(page = 1) {
    if (props.gymOnly || !gym.value || climbRequest.processing) return;

    climbError.value = '';
    const selectedGymId = gym.value.id;

    try {
        const result = await climbRequest.get(`/api/gyms/${selectedGymId}/climbs?status=all&page=${page}`);
        if (!result) throw new Error();

        climbResults.value = {
            ...result,
            data: page === 1 ? result.data : [...climbs.value, ...result.data],
        };
    } catch {
        climbError.value = 'Could not load climbs.';
    }
}

function selectGym(event) {
    gym.value = gyms.value.find((option) => option.id === Number(event.target.value)) ?? null;
    gymId.value = gym.value?.id ?? null;
    climbId.value = null;
    climbResults.value = null;
    climbError.value = '';
    loadClimbs();
}

function openPicker(event) {
    if (!event.target.open) return;

    if (searchMode.value === 'name' && !gymResults.value && !gymError.value) loadGyms();
    if (gym.value && !climbResults.value && !climbError.value) loadClimbs();
}

onBeforeUnmount(() => {
    gymRequest.cancel();
    climbRequest.cancel();
});
</script>

<template>
    <details class="climb-picker" :open="climbRequired || undefined" @toggle="openPicker">
        <summary>
            {{ gym ? gymLabel(gym) : gymOnly || climbRequired ? 'Choose a gym' : 'Tag a gym' }}
        </summary>
        <div class="climb-fields">
            <div v-if="postcodeSearch" class="gym-search-modes" role="group" aria-label="Find a gym by">
                <button
                    type="button"
                    :aria-pressed="searchMode === 'name'"
                    :disabled="disabled || gymRequest.processing"
                    @click="selectSearchMode('name')"
                >Name or city</button>
                <button
                    type="button"
                    :aria-pressed="searchMode === 'postcode'"
                    :disabled="disabled || gymRequest.processing"
                    @click="selectSearchMode('postcode')"
                >UK postcode</button>
            </div>
            <label :for="`${id}-gym-search`">{{ searchMode === 'postcode' ? 'UK postcode' : 'Find a gym' }}</label>
            <div class="search-row">
                <input
                    :id="`${id}-gym-search`"
                    v-model="search"
                    type="search"
                    :placeholder="searchMode === 'postcode' ? 'e.g. SA1 2AL' : 'Gym name or city'"
                    :maxlength="searchMode === 'postcode' ? 20 : 255"
                    :disabled="disabled || gymRequest.processing"
                    :aria-invalid="Boolean(gymRequest.errors.postcode)"
                    :aria-describedby="gymRequest.errors.postcode ? `${id}-postcode-error` : undefined"
                    @input="gymRequest.clearErrors('postcode')"
                    @keydown.enter.prevent="searchGyms"
                />
                <button type="button" :disabled="disabled || gymRequest.processing" @click="searchGyms">Search</button>
            </div>
            <p v-if="gymRequest.errors.postcode" :id="`${id}-postcode-error`" class="picker-error" role="alert">{{ gymRequest.errors.postcode }}</p>

            <label :for="`${id}-gym`">Gym</label>
            <select
                :id="`${id}-gym`"
                :value="gym?.id ?? ''"
                :disabled="disabled || gymRequest.processing || climbRequest.processing"
                @change="selectGym"
            >
                <option value="">{{ gym ? 'No gym' : 'Choose a gym' }}</option>
                <option v-if="gym && !gyms.some((option) => option.id === gym.id)" :value="gym.id">
                    {{ gymLabel(gym) }}
                </option>
                <option v-for="option in gyms" :key="option.id" :value="option.id">{{ optionLabel(option) }}</option>
            </select>
            <p v-if="gymRequest.processing" role="status">Loading gyms…</p>
            <p v-else-if="gymError" class="picker-error" role="alert">{{ gymError }}</p>
            <p v-else-if="gymResults && !gyms.length" role="status">
                {{ searchMode === 'postcode' ? `No gyms found within ${gymResults.radius_miles} miles.` : 'No matching gyms found.' }}
            </p>
            <button
                v-if="gymResults?.current_page < gymResults?.last_page"
                type="button"
                :disabled="disabled || gymRequest.processing"
                @click="loadGyms(gymResults.current_page + 1)"
            >Load more gyms</button>

            <template v-if="gym && !gymOnly">
                <label :for="`${id}-climb`">{{ climbRequired ? 'Climb' : 'Climb (optional)' }}</label>
                <select :id="`${id}-climb`" v-model="climbId" :disabled="disabled || climbRequest.processing">
                    <option :value="null">{{ climbId ? 'No climb' : 'Choose a climb' }}</option>
                    <option v-if="pinnedClimb" :value="pinnedClimb.id">{{ climbLabel(pinnedClimb) }}</option>
                    <option v-for="climb in climbs" :key="climb.id" :value="climb.id">{{ climbLabel(climb) }}</option>
                </select>
                <p v-if="climbRequest.processing" role="status">Loading climbs…</p>
                <p v-else-if="climbError" class="picker-error" role="alert">{{ climbError }}</p>
                <p v-else-if="climbResults && !climbs.length" role="status">No climbs listed for this gym.</p>
                <button
                    v-if="climbError || climbResults?.current_page < climbResults?.last_page"
                    type="button"
                    :disabled="disabled || climbRequest.processing"
                    @click="loadClimbs((climbResults?.current_page ?? 0) + 1)"
                >{{ climbError ? 'Try again' : 'Load more climbs' }}</button>
            </template>
        </div>
    </details>
</template>

<style scoped>
.climb-picker {
    border-block: 1px solid var(--rule);
}

.climb-picker summary {
    align-content: center;
    min-height: 44px;
    padding-block: 8px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.climb-picker :is(summary, select):focus-visible {
    outline: 2px solid var(--route-ink);
    outline-offset: 2px;
}

.climb-fields {
    display: grid;
    gap: 8px;
    padding-bottom: 12px;
    font-size: 14px;
}

.climb-fields p {
    color: var(--pencil);
}

.climb-fields .picker-error {
    color: var(--error-ink);
}

.climb-fields label {
    font-weight: 600;
}

.search-row {
    display: flex;
    gap: 8px;
}

.search-row input {
    flex: 1;
}

.search-row button {
    flex: none;
}

.gym-search-modes {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.gym-search-modes button[aria-pressed='true'] {
    background: var(--plywood);
    color: var(--graphite);
}

.climb-fields :is(input, select, button) {
    min-height: 44px;
    min-width: 0;
    padding-inline: 10px;
    border: 1px solid var(--control-border);
    border-radius: 6px;
}

.climb-fields :is(input, select) {
    width: 100%;
    background: var(--control-fill);
}

.climb-fields button {
    justify-self: start;
    color: var(--route-ink);
    font-weight: 600;
}

.climb-fields button:hover:enabled {
    background: var(--plywood);
    cursor: pointer;
}

.climb-fields :is(input, select, button):disabled {
    opacity: 0.65;
}
</style>
