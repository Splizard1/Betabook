<script setup>
import { Head, Link, useHttp, usePage } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import AppHeader from "../components/AppHeader.vue";
import FollowMembersDialog from "../components/FollowMembersDialog.vue";
import GymClimbs from "../components/GymClimbs.vue";
import GymDetailsForm from "../components/GymDetailsForm.vue";
import GymLayout from "../components/GymLayout.vue";
import PostList from "../components/PostList.vue";

const props = defineProps({
    gym: { type: Object, required: true },
    canEditGym: Boolean,
    leaderboard: { type: Object, required: true },
});

const page = usePage();
const layoutClimbId = computed(() => {
    const url = new URL(page.url, "http://localhost");
    const id = Number(url.searchParams.get("climb"));
    return Number.isSafeInteger(id) && id > 0 ? id : null;
});
const section = ref("layout");
const climbsOpened = ref(false);
const postsOpened = ref(false);
const climbToPlace = ref(null);
const gym = ref(props.gym);
const viewer = computed(() => page.props.auth?.user);
const followRequest = useHttp();
const followedByMe = ref(props.gym.followed_by_me);
const followerCount = ref(props.gym.followers_count);
const followError = ref("");
const showingFollowers = ref(false);
const countFormat = new Intl.NumberFormat("en-GB");
const editing = ref(false);
const editButton = ref(null);
const editHeading = ref(null);
const editStatus = ref("");
const website = computed(() =>
    /^https?:\/\//i.test(gym.value.website) ? gym.value.website : null,
);
const mapsUrl = computed(() => {
    const { name, address, city, postcode } = gym.value;
    const query = [name, address, city, postcode].filter(Boolean).join(", ");
    const params = new URLSearchParams({ api: "1", query });
    return `https://www.google.com/maps/search/?${params}`;
});

async function toggleFollow() {
    if (!viewer.value?.emailVerified || followRequest.processing) return;

    followError.value = "";
    const endpoint = `/api/gyms/${gym.value.id}/follow`;

    try {
        const result = followedByMe.value
            ? await followRequest.delete(endpoint)
            : await followRequest.post(endpoint);
        if (!result) return;

        followedByMe.value = result.following;
        followerCount.value = result.followers_count;
    } catch (exception) {
        const messages = {
            401: "Sign in again to change which gyms you follow.",
            409: "Verify your email to follow or unfollow gyms.",
            419: "Your session expired. Refresh the page and try again.",
        };
        followError.value =
            messages[exception.response?.status] ??
            "Could not update your gym follow. Try again.";
    }
}

function showClimbs() {
    climbsOpened.value = true;
    section.value = "climbs";
}

function showPosts() {
    postsOpened.value = true;
    section.value = "posts";
}

watch(layoutClimbId, (id) => {
    if (id) section.value = "layout";
});

async function placeClimb(climb) {
    climbToPlace.value = { ...climb };
    section.value = "layout";
    await nextTick();
    document.getElementById("gym-layout-heading")?.focus();
}

async function openEditor() {
    editStatus.value = "";
    editing.value = true;
    await nextTick();
    editHeading.value?.focus();
}

async function closeEditor() {
    editing.value = false;
    await nextTick();
    editButton.value?.focus({ preventScroll: true });
}

function gymSaved(updatedGym) {
    gym.value = updatedGym;
    editStatus.value = "Gym details saved.";
    closeEditor();
}

onBeforeUnmount(() => followRequest.cancel());
</script>

<template>
    <Head :title="gym.name" />
    <AppHeader />

    <main
        class="page-width max-w-[720px] page-spacing"
        :class="{ 'gym-layout-page': section === 'layout' }"
    >
        <header class="gym-header">
            <div class="gym-heading">
                <h1>{{ gym.name }}</h1>
                <div class="gym-actions">
                    <button
                        v-if="canEditGym && !editing"
                        ref="editButton"
                        type="button"
                        class="gym-link"
                        @click="openEditor"
                    >
                        Edit gym details
                    </button>
                    <Link v-if="!viewer" href="/login" class="gym-link"
                        >Sign in to follow</Link
                    >
                    <Link
                        v-else-if="!viewer.emailVerified"
                        href="/verify-email"
                        class="gym-link"
                        >Verify email to follow</Link
                    >
                    <button
                        v-else
                        type="button"
                        class="follow-button"
                        :class="{ 'is-following': followedByMe }"
                        :aria-label="
                            followedByMe
                                ? `Following ${gym.name}. Unfollow`
                                : `Follow ${gym.name}`
                        "
                        :disabled="followRequest.processing"
                        @click="toggleFollow"
                    >
                        {{ followedByMe ? "Following" : "Follow" }}
                    </button>
                </div>
            </div>
            <p
                v-if="gym.city || gym.postcode"
                class="mt-3 text-weathered-ink font-semibold"
            >
                {{ [gym.city, gym.postcode].filter(Boolean).join(" · ") }}
            </p>
            <p
                v-if="gym.address && gym.address !== gym.city"
                class="gym-address"
            >
                {{ gym.address }}
            </p>
            <div class="gym-links mt-1">
                <a :href="mapsUrl" class="gym-link">Open in Google Maps</a>
                <a
                    v-if="website"
                    :href="website"
                    class="gym-link"
                    target="_blank"
                    rel="noopener noreferrer"
                    >Gym website</a
                >
                <button
                    type="button"
                    class="gym-followers px-2 rounded-md tabular-nums"
                    aria-haspopup="dialog"
                    :disabled="followRequest.processing"
                    @click="showingFollowers = true"
                >
                    {{ countFormat.format(followerCount) }}
                    {{ followerCount === 1 ? "follower" : "followers" }}
                </button>
            </div>
            <p
                v-if="followError"
                class="text-error-ink text-[14px]"
                role="alert"
            >
                {{ followError }}
            </p>
            <p v-if="editStatus" class="text-pencil text-[14px]" role="status">
                {{ editStatus }}
            </p>
        </header>

        <FollowMembersDialog
            v-if="showingFollowers"
            :endpoint="`/api/gyms/${gym.id}/followers`"
            :subject-name="gym.name"
            @close="showingFollowers = false"
        />

        <section
            v-if="editing"
            class="gym-edit"
            aria-labelledby="gym-edit-heading"
        >
            <h2 id="gym-edit-heading" ref="editHeading" tabindex="-1">
                Edit gym details
            </h2>
            <GymDetailsForm
                :gym="gym"
                @saved="gymSaved"
                @cancel="closeEditor"
            />
        </section>

        <div class="gym-sections" role="group" aria-label="Gym sections">
            <button
                type="button"
                aria-controls="gym-layout"
                :aria-pressed="section === 'layout'"
                @click="section = 'layout'"
            >
                Layout
            </button>
            <button
                type="button"
                aria-controls="gym-climbs"
                :aria-pressed="section === 'climbs'"
                @click="showClimbs"
            >
                Climbs
            </button>

            <button
                type="button"
                aria-controls="gym-posts"
                :aria-pressed="section === 'posts'"
                @click="showPosts"
            >
                Posts
            </button>
            <button
                type="button"
                aria-controls="gym-leaderboard"
                :aria-pressed="section === 'leaderboard'"
                @click="section = 'leaderboard'"
            >
                Top climbers
            </button>
        </div>

        <GymClimbs
            v-if="climbsOpened"
            v-show="section === 'climbs'"
            :gym-id="gym.id"
            :can-manage="canEditGym"
            @place-climb="placeClimb"
            @climb-added="postsOpened = false"
        />

        <GymLayout
            v-show="section === 'layout'"
            :gym-id="gym.id"
            :active="section === 'layout'"
            :can-manage="canEditGym"
            :climb-to-place="climbToPlace"
            :highlighted-climb-id="layoutClimbId"
        />

        <div v-show="section === 'posts'" id="gym-posts">
            <PostList
                v-if="postsOpened"
                :endpoint="`/api/gyms/${gym.id}/posts`"
                empty-message="No posts tagged to this gym yet."
            />
        </div>

        <section
            v-show="section === 'leaderboard'"
            id="gym-leaderboard"
            class="gym-leaderboard"
            aria-labelledby="gym-leaderboard-heading"
        >
            <h2 id="gym-leaderboard-heading">Top climbers this month</h2>
            <p class="text-pencil text-[14px]">
                {{ leaderboard.month }} · Unique sends
            </p>

            <ol
                v-if="leaderboard.leaders.length"
                class="leaderboard-list w-full my-1"
                role="list"
            >
                <li
                    v-for="(climber, index) in leaderboard.leaders"
                    :key="climber.id"
                >
                    <span
                        class="grid place-items-center min-w-7 min-h-7 rounded-md bg-plywood text-[14px] font-semibold tabular-nums"
                        >{{ index + 1 }}</span
                    >
                    <Link
                        :href="`/members/${climber.id}`"
                        class="profile-link flex items-center justify-self-start min-w-0 min-h-11 wrap-anywhere"
                        >{{ climber.name }}</Link
                    >
                    <span class="text-pencil text-[14px] tabular-nums">
                        {{ countFormat.format(climber.climbs_completed) }}
                        {{
                            Number(climber.climbs_completed) === 1
                                ? "send"
                                : "sends"
                        }}
                    </span>
                </li>
            </ol>
            <p v-else class="text-pencil text-[14px]">
                No climbers have shared a send here this month.
            </p>

            <Link
                v-if="viewer"
                href="/climb-log#gym-leaderboards"
                class="gym-link"
                >Leaderboard settings</Link
            >
        </section>
    </main>
</template>

<style scoped>
@reference "../../css/app.css";

.gym-layout-page {
    max-width: 1000px;
}

.gym-header {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper wrap-anywhere;
}

.gym-header h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold tracking-[-0.045em] leading-[1.1];
}

.gym-heading,
.gym-actions,
.gym-links {
    @apply flex flex-wrap items-center gap-y-1 gap-x-3;
}

.gym-heading {
    @apply justify-between gap-y-1 gap-x-4;
}

.gym-actions button.gym-link,
.gym-followers:enabled {
    cursor: pointer;
}

.gym-edit {
    @apply grid gap-4 mt-4;
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.gym-address {
    @apply mt-1 text-pencil text-[14px];
    white-space: pre-line;
}

.gym-link,
.gym-followers {
    @apply inline-flex min-h-11 items-center text-route-ink text-[14px] font-semibold;
}

.gym-link:hover {
    color: var(--graphite);
}

.gym-followers:hover:enabled {
    background: var(--plywood);
}

.gym-followers:disabled {
    opacity: 0.65;
}

.gym-sections {
    @apply flex flex-wrap gap-2 mt-4 border-b border-b-rule;
}

.gym-sections button {
    @apply min-h-11 px-3;
    border-bottom: 2px solid transparent;
    @apply text-pencil text-[14px] font-semibold cursor-pointer;
}

.gym-sections button:hover,
.gym-sections button[aria-pressed="true"] {
    color: var(--route-ink);
}

.gym-sections button[aria-pressed="true"] {
    border-color: var(--route-ink);
}

.gym-edit h2 {
    @apply justify-self-start text-[22px] font-semibold tracking-[-0.035em];
}

.gym-leaderboard {
    @apply grid justify-items-start gap-2 mt-4;
    padding: clamp(16px, 4vw, 24px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.gym-leaderboard h2 {
    @apply text-[22px] font-semibold tracking-[-0.035em];
}

.leaderboard-list li {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    @apply items-center gap-3 min-h-12 border-t border-t-rule;
}

.leaderboard-list li:last-child {
    border-bottom: 1px solid var(--rule);
}
</style>
