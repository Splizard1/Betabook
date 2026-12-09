<script setup>
import { Head, Link, router, useHttp, usePage, useRemember } from "@inertiajs/vue3";
import { computed, nextTick, ref, watch } from "vue";
import AppHeader from "../components/AppHeader.vue";
import FollowMembersDialog from "../components/FollowMembersDialog.vue";
import MemberCommentList from "../components/MemberCommentList.vue";
import PostList from "../components/PostList.vue";
import ProfileDetailsEditor from "../components/ProfileDetailsEditor.vue";
import ProfileIdentity from "../components/ProfileIdentity.vue";

const props = defineProps({
    memberId: { type: String, required: true },
});

const request = useHttp();
const followRequest = useHttp();
const page = usePage();
const profile = ref(null);
const failure = ref(null);
const editingProfile = ref(false);
const editProfileButton = ref(null);
const profileStatus = ref("");
const followError = ref("");
const followList = ref(null);
const retry = ref(0);
const activity = useRemember({ tab: "posts", commentsOpened: false }, "MemberProfile:activity");
const countFormat = new Intl.NumberFormat("en-GB");
const dateFormat = new Intl.DateTimeFormat("en-GB", {
    month: "long",
    year: "numeric",
    timeZone: "UTC",
});

const viewer = computed(() => page.props.auth?.user);
const isOwnProfile = computed(
    () =>
        profile.value &&
        viewer.value &&
        String(profile.value.id) === String(viewer.value.id),
);

async function toggleFollow() {
    if (
        !profile.value ||
        !viewer.value?.emailVerified ||
        isOwnProfile.value ||
        followRequest.processing
    )
        return;

    const member = profile.value;
    const url = `/api/users/${member.id}/follow`;
    followError.value = "";

    try {
        const result = member.followed_by_me
            ? await followRequest.delete(url)
            : await followRequest.post(url);
        // A request can finish after the viewer has opened another profile.
        if (!result || profile.value !== member) return;

        member.followed_by_me = result.following;
        member.followers_count = result.followers_count;
        member.following_count = result.following_count;
    } catch (error) {
        if (profile.value !== member) return;

        const messages = {
            401: "Sign in again to change who you follow.",
            403: "Verify your email to change who you follow.",
            419: "Your session has expired. Refresh the page and try again.",
        };
        followError.value =
            messages[error.response?.status] ??
            "Could not update who you follow. Try again.";
    }
}

function editProfile() {
    profileStatus.value = "";
    editingProfile.value = true;
}

async function closeEditor() {
    editingProfile.value = false;
    await nextTick();
    editProfileButton.value?.focus({ preventScroll: true });
}

function profileSaved({ bio, climbing_grade, climbing_since, main_gym }) {
    profile.value.bio = bio;
    profile.value.climbing_grade = climbing_grade;
    profile.value.climbing_since = climbing_since;
    profile.value.main_gym = main_gym;
    const gymId = main_gym?.id ?? null;
    if (isOwnProfile.value && viewer.value.mainGymId !== gymId) {
        router.replaceProp("auth.user.mainGymId", gymId);
    }
    profileStatus.value = "Profile updated.";
    closeEditor();
}

function profilePhotoSaved(photoUrl) {
    if (!isOwnProfile.value) return;

    profile.value.profile_picture_url = photoUrl;
    router.replaceProp("auth.user.profilePictureUrl", photoUrl);
}

function showComments() {
    activity.value.commentsOpened = true;
    activity.value.tab = "comments";
}

watch(
    [() => props.memberId, retry],
    async ([memberId], _, onCleanup) => {
        let active = true;
        onCleanup(() => {
            active = false;
            request.cancel();
            followRequest.cancel();
        });

        profile.value = null;
        failure.value = null;
        editingProfile.value = false;
        profileStatus.value = "";
        followError.value = "";
        followList.value = null;

        try {
            const member = await request.get(`/api/users/${memberId}`);
            if (active) profile.value = member;
        } catch (error) {
            if (active)
                failure.value =
                    error.response?.status === 404 ? "missing" : "unavailable";
        }
    },
    { immediate: true },
);
</script>

<template>
    <Head :title="profile?.name ?? 'Member profile'" />
    <AppHeader />

    <main class="page-width max-w-[720px] page-spacing">
        <article
            v-if="profile"
            class="profile-card"
            aria-labelledby="member-name"
        >
            <div class="profile-header flex flex-wrap items-start justify-between gap-y-2 gap-x-4">
                <ProfileIdentity
                    :key="profile.id"
                    :name="profile.name"
                    :photo-url="profile.profile_picture_url"
                    :editable="Boolean(isOwnProfile)"
                    @photo-saved="profilePhotoSaved"
                />
                <div
                    v-if="isOwnProfile && !editingProfile"
                    class="flex flex-wrap gap-y-0 gap-x-4"
                >
                    <button
                        ref="editProfileButton"
                        type="button"
                        class="profile-action"
                        @click="editProfile"
                    >
                        Edit profile
                    </button>
                </div>
                <template v-else-if="!isOwnProfile">
                    <Link v-if="!viewer" href="/login" class="profile-action"
                        >Sign in to follow</Link
                    >
                    <Link
                        v-else-if="!viewer.emailVerified"
                        href="/verify-email"
                        class="profile-action"
                        >Verify email to follow</Link
                    >
                    <button
                        v-else
                        type="button"
                        class="follow-button"
                        :class="{ 'is-following': profile.followed_by_me }"
                        :aria-label="
                            profile.followed_by_me
                                ? `Following ${profile.name}. Unfollow`
                                : `Follow ${profile.name}`
                        "
                        :disabled="followRequest.processing"
                        @click="toggleFollow"
                    >
                        {{ profile.followed_by_me ? "Following" : "Follow" }}
                    </button>
                </template>
            </div>
            <p v-if="followError" class="text-error-ink text-[14px]" role="alert">
                {{ followError }}
            </p>

            <ProfileDetailsEditor
                v-if="isOwnProfile && editingProfile"
                :bio="profile.bio"
                :climbing-grade="profile.climbing_grade"
                :climbing-since="profile.climbing_since"
                :main-gym="profile.main_gym"
                @cancel="closeEditor"
                @saved="profileSaved"
            />
            <p v-else-if="profile.bio" class="profile-bio">{{ profile.bio }}</p>
            <p v-if="profileStatus" class="text-pencil text-[14px]" role="status">
                {{ profileStatus }}
            </p>

            <dl
                v-if="
                    !editingProfile &&
                    (profile.climbing_grade ||
                        profile.climbing_since ||
                        profile.main_gym)
                "
                class="profile-facts flex flex-wrap gap-y-3 gap-x-6 text-[14px]"
            >
                <div v-if="profile.climbing_grade">
                    <dt>Climbing grade</dt>
                    <dd>
                        <span class="inline-block py-0.5 px-2 rounded-sm bg-route-tape text-route-tape-ink font-semibold">{{
                            profile.climbing_grade
                        }}</span>
                    </dd>
                </div>
                <div v-if="profile.climbing_since">
                    <dt>Climbing since</dt>
                    <dd>
                        <time :datetime="profile.climbing_since.slice(0, 7)">{{
                            dateFormat.format(new Date(profile.climbing_since))
                        }}</time>
                    </dd>
                </div>
                <div v-if="profile.main_gym">
                    <dt>Climbs at</dt>
                    <dd>
                        <Link
                            :href="`/gyms/${profile.main_gym.id}`"
                            class="profile-link"
                        >
                            {{
                                [profile.main_gym.name, profile.main_gym.city]
                                    .filter(Boolean)
                                    .join(" · ")
                            }}
                        </Link>
                    </dd>
                </div>
            </dl>

            <ul class="grid grid-cols-3 gap-2 pt-3 border-t border-t-rule">
                <li class="profile-count">
                    <strong>{{
                        countFormat.format(profile.posts_count)
                    }}</strong>
                    <span>Posts</span>
                </li>
                <li>
                    <button
                        type="button"
                        class="profile-count"
                        aria-haspopup="dialog"
                        @click="followList = 'followers'"
                    >
                        <strong>{{
                            countFormat.format(profile.followers_count)
                        }}</strong>
                        <span>Followers</span>
                    </button>
                </li>
                <li>
                    <button
                        type="button"
                        class="profile-count"
                        aria-haspopup="dialog"
                        @click="followList = 'following'"
                    >
                        <strong>{{
                            countFormat.format(profile.following_count)
                        }}</strong>
                        <span>Following</span>
                    </button>
                </li>
            </ul>

            <FollowMembersDialog
                v-if="followList"
                :endpoint="`/api/users/${profile.id}/${followList}`"
                :subject-name="profile.name"
                :title="followList === 'following' ? 'Following' : 'Followers'"
                :empty-message="
                    followList === 'following'
                        ? 'This member isn’t following anyone yet.'
                        : undefined
                "
                @close="followList = null"
            />
        </article>

        <section
            v-else
            class="profile-card profile-state"
            aria-labelledby="profile-state-title"
        >
            <h1 id="profile-state-title">Member profile</h1>
            <template v-if="failure === 'missing'">
                <p role="status">This member profile is unavailable.</p>
                <Link href="/" class="profile-action">Back to feed</Link>
            </template>
            <template v-else-if="failure">
                <p role="alert">Could not load this profile.</p>
                <button type="button" class="profile-action" @click="retry++">
                    Try again
                </button>
            </template>
            <p v-else role="status">Loading profile…</p>
        </section>

        <div v-if="profile" class="mt-7">
            <div class="profile-tabs flex flex-wrap gap-2 border-b border-b-rule" role="group" aria-label="Profile activity">
                <button
                    type="button"
                    aria-controls="profile-posts"
                    :aria-pressed="activity.tab === 'posts'"
                    @click="activity.tab = 'posts'"
                >
                    Posts
                </button>
                <button
                    type="button"
                    aria-controls="profile-comments"
                    :aria-pressed="activity.tab === 'comments'"
                    @click="showComments"
                >
                    Comments
                </button>
            </div>
            <div v-show="activity.tab === 'posts'" id="profile-posts">
                <PostList
                    :key="profile.id"
                    :endpoint="`/api/users/${profile.id}/posts`"
                    :author-photo-url="profile.profile_picture_url"
                    @post-count="profile.posts_count = $event"
                />
            </div>
            <div v-show="activity.tab === 'comments'" id="profile-comments">
                <MemberCommentList
                    v-if="activity.commentsOpened"
                    :key="profile.id"
                    :member-id="profile.id"
                    :active="activity.tab === 'comments'"
                />
            </div>
        </div>
    </main>
</template>

<style scoped>
@reference "../../css/app.css";

.profile-card {
    @apply grid gap-5;
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.profile-state h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold tracking-[-0.045em] leading-[1.1] wrap-anywhere;
}

.profile-bio {
    max-width: 60ch;
    @apply text-weathered-ink leading-[1.55] wrap-anywhere whitespace-pre-wrap;
}

.profile-facts div {
    min-width: 0;
}

.profile-card dt {
    @apply text-pencil text-[13px];
}

.profile-facts dd {
    @apply mt-1 wrap-anywhere;
}

.profile-count {
    @apply flex min-h-11 w-full flex-col items-start justify-center gap-0.5 py-1 px-2 rounded-md text-start;
}

.profile-count strong {
    @apply text-[18px] font-semibold tabular-nums wrap-anywhere;
}

.profile-count span {
    @apply text-pencil text-[13px];
}

button.profile-count {
    cursor: pointer;
}

button.profile-count span {
    @apply text-route-ink font-semibold;
}

button.profile-count:hover,
button.profile-count:focus-visible {
    background: var(--plywood);
}

.profile-state {
    @apply justify-items-start gap-3;
}

.profile-state p {
    color: var(--pencil);
}

.profile-action {
    @apply inline-flex items-center min-h-11 text-route-ink text-[14px] font-semibold cursor-pointer;
}

.profile-action:hover {
    color: var(--graphite);
}

.profile-tabs button {
    @apply min-h-11 cursor-pointer border-b-2 border-transparent px-3 text-[14px] font-semibold text-pencil;
}

.profile-tabs button:hover,
.profile-tabs button[aria-pressed="true"] {
    @apply text-route-ink;
}

.profile-tabs button[aria-pressed="true"] {
    @apply border-b-route-ink;
}

#profile-posts :deep(.post-list-section) {
    @apply mt-3;
}
</style>
