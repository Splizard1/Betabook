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
const section = ref(layoutClimbId.value ? "layout" : "climbs");
const postsOpened = ref(false);
const layoutOpened = ref(Boolean(layoutClimbId.value));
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

function showPosts() {
    postsOpened.value = true;
    section.value = "posts";
}

function showLayout() {
    layoutOpened.value = true;
    section.value = "layout";
}

watch(layoutClimbId, (id) => {
    if (id) showLayout();
});

async function placeClimb(climb) {
    climbToPlace.value = { ...climb };
    showLayout();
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
        class="page-width gym-page"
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
            <p v-if="gym.city || gym.postcode" class="gym-city">
                {{ [gym.city, gym.postcode].filter(Boolean).join(" · ") }}
            </p>
            <p
                v-if="gym.address && gym.address !== gym.city"
                class="gym-address"
            >
                {{ gym.address }}
            </p>
            <div class="gym-links">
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
                    class="gym-followers"
                    aria-haspopup="dialog"
                    :disabled="followRequest.processing"
                    @click="showingFollowers = true"
                >
                    {{ countFormat.format(followerCount) }}
                    {{ followerCount === 1 ? "follower" : "followers" }}
                </button>
            </div>
            <p v-if="followError" class="gym-follow-error" role="alert">
                {{ followError }}
            </p>
            <p v-if="editStatus" class="gym-status" role="status">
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
                aria-controls="gym-climbs"
                :aria-pressed="section === 'climbs'"
                @click="section = 'climbs'"
            >
                Climbs
            </button>
            <button
                type="button"
                aria-controls="gym-layout"
                :aria-pressed="section === 'layout'"
                @click="showLayout"
            >
                Layout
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
            v-show="section === 'climbs'"
            :gym-id="gym.id"
            :can-manage="canEditGym"
            @place-climb="placeClimb"
        />

        <GymLayout
            v-if="layoutOpened"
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
            <p class="leaderboard-meta">
                {{ leaderboard.month }} · Unique sends
            </p>

            <ol
                v-if="leaderboard.leaders.length"
                class="leaderboard-list"
                role="list"
            >
                <li
                    v-for="(climber, index) in leaderboard.leaders"
                    :key="climber.id"
                >
                    <span class="leaderboard-rank">{{ index + 1 }}</span>
                    <Link
                        :href="`/members/${climber.id}`"
                        class="profile-link leaderboard-name"
                        >{{ climber.name }}</Link
                    >
                    <span class="leaderboard-total">
                        {{ countFormat.format(climber.climbs_completed) }}
                        {{
                            Number(climber.climbs_completed) === 1
                                ? "send"
                                : "sends"
                        }}
                    </span>
                </li>
            </ol>
            <p v-else class="leaderboard-meta">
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
.gym-page {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.gym-layout-page {
    max-width: 1000px;
}

.gym-header {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    overflow-wrap: anywhere;
}

.gym-header h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.1;
}

.gym-heading,
.gym-actions,
.gym-links {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 12px;
}

.gym-heading {
    justify-content: space-between;
    gap: 4px 16px;
}

.gym-actions button.gym-link,
.gym-followers:enabled {
    cursor: pointer;
}

.gym-edit {
    display: grid;
    gap: 16px;
    margin-top: 16px;
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.gym-city {
    margin-top: 12px;
    color: var(--weathered-ink);
    font-weight: 600;
}

.gym-address {
    margin-top: 4px;
    color: var(--pencil);
    font-size: 14px;
    white-space: pre-line;
}

.gym-links {
    margin-top: 4px;
}

.gym-link,
.gym-followers {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.gym-link:hover {
    color: var(--graphite);
}

.gym-followers {
    padding-inline: 8px;
    border-radius: 6px;
    font-variant-numeric: tabular-nums;
}

.gym-followers:hover:enabled {
    background: var(--plywood);
}

.gym-followers:disabled {
    opacity: 0.65;
}

.gym-follow-error {
    color: var(--error-ink);
    font-size: 14px;
}

.gym-sections {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 16px;
    border-bottom: 1px solid var(--rule);
}

.gym-sections button {
    min-height: 44px;
    padding-inline: 12px;
    border-bottom: 2px solid transparent;
    color: var(--pencil);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.gym-sections button:hover,
.gym-sections button[aria-pressed="true"] {
    color: var(--route-ink);
}

.gym-sections button[aria-pressed="true"] {
    border-color: var(--route-ink);
}

.gym-edit h2 {
    justify-self: start;
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.gym-leaderboard {
    display: grid;
    justify-items: start;
    gap: 8px;
    margin-top: 16px;
    padding: clamp(16px, 4vw, 24px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.gym-leaderboard h2 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.leaderboard-meta,
.leaderboard-total {
    color: var(--pencil);
    font-size: 14px;
}

.leaderboard-list {
    width: 100%;
    margin-block: 4px;
}

.leaderboard-list li {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    min-height: 48px;
    border-top: 1px solid var(--rule);
}

.leaderboard-list li:last-child {
    border-bottom: 1px solid var(--rule);
}

.leaderboard-name {
    display: flex;
    align-items: center;
    justify-self: start;
    min-width: 0;
    min-height: 44px;
    overflow-wrap: anywhere;
}

.leaderboard-rank {
    display: grid;
    place-items: center;
    min-width: 28px;
    min-height: 28px;
    border-radius: 6px;
    background: var(--plywood);
    font-size: 14px;
    font-weight: 600;
}

.leaderboard-rank,
.leaderboard-total {
    font-variant-numeric: tabular-nums;
}

.gym-status {
    color: var(--pencil);
    font-size: 14px;
}
</style>
