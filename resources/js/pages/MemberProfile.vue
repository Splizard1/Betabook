<script setup>
import { Head, Link, useHttp, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import AppHeader from '../components/AppHeader.vue';
import MemberPosts from '../components/MemberPosts.vue';
import ProfileDetailsEditor from '../components/ProfileDetailsEditor.vue';
import ProfileIdentity from '../components/ProfileIdentity.vue';

const props = defineProps({
    memberId: { type: String, required: true },
});

const request = useHttp();
const page = usePage();
const profile = ref(null);
const failure = ref(null);
const editingProfile = ref(false);
const editProfileButton = ref(null);
const profileStatus = ref('');
const retry = ref(0);
const countFormat = new Intl.NumberFormat('en-GB');
const dateFormat = new Intl.DateTimeFormat('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });

const isOwnProfile = computed(() => profile.value && page.props.auth?.user
    && String(profile.value.id) === String(page.props.auth.user.id));

function editProfile() {
    profileStatus.value = '';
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
    profileStatus.value = 'Profile updated.';
    closeEditor();
}

watch([() => props.memberId, retry], async ([memberId], _, onCleanup) => {
    let active = true;
    onCleanup(() => {
        active = false;
        request.cancel();
    });

    profile.value = null;
    failure.value = null;
    editingProfile.value = false;
    profileStatus.value = '';

    try {
        const member = await request.get(`/api/users/${memberId}`);
        if (active) profile.value = member;
    } catch (error) {
        if (active) failure.value = error.response?.status === 404 ? 'missing' : 'unavailable';
    }
}, { immediate: true });
</script>

<template>
    <Head :title="profile?.name ?? 'Member profile'" />
    <AppHeader />

    <main class="page-width profile-page">
        <article v-if="profile" class="profile-card" aria-labelledby="member-name">
            <div class="profile-header">
                <ProfileIdentity
                    :key="profile.id"
                    :name="profile.name"
                    :photo-url="profile.profile_picture_url"
                    :editable="Boolean(isOwnProfile)"
                    @photo-saved="profile.profile_picture_url = $event"
                />
                <button
                    v-if="isOwnProfile && !editingProfile"
                    ref="editProfileButton"
                    type="button"
                    class="profile-action"
                    @click="editProfile"
                >Edit profile</button>
            </div>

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
            <p v-if="profileStatus" class="profile-update-status" role="status">{{ profileStatus }}</p>

            <dl v-if="!editingProfile && (profile.climbing_grade || profile.climbing_since || profile.main_gym)" class="profile-facts">
                <div v-if="profile.climbing_grade">
                    <dt>Climbing grade</dt>
                    <dd><span class="profile-grade">{{ profile.climbing_grade }}</span></dd>
                </div>
                <div v-if="profile.climbing_since">
                    <dt>Climbing since</dt>
                    <dd><time :datetime="profile.climbing_since.slice(0, 7)">{{ dateFormat.format(new Date(profile.climbing_since)) }}</time></dd>
                </div>
                <div v-if="profile.main_gym">
                    <dt>Climbs at</dt>
                    <dd>{{ [profile.main_gym.name, profile.main_gym.city].filter(Boolean).join(' · ') }}</dd>
                </div>
            </dl>

            <dl class="profile-counts">
                <div>
                    <dt>Posts</dt>
                    <dd>{{ countFormat.format(profile.posts_count) }}</dd>
                </div>
                <div>
                    <dt>Followers</dt>
                    <dd>{{ countFormat.format(profile.followers_count) }}</dd>
                </div>
                <div>
                    <dt>Following</dt>
                    <dd>{{ countFormat.format(profile.following_count) }}</dd>
                </div>
            </dl>
        </article>

        <section v-else class="profile-card profile-state" aria-labelledby="profile-state-title">
            <h1 id="profile-state-title">Member profile</h1>
            <template v-if="failure === 'missing'">
                <p role="status">This member profile is unavailable.</p>
                <Link href="/" class="profile-action">Back to feed</Link>
            </template>
            <template v-else-if="failure">
                <p role="alert">Could not load this profile.</p>
                <button type="button" class="profile-action" @click="retry++">Try again</button>
            </template>
            <p v-else role="status">Loading profile…</p>
        </section>

        <MemberPosts v-if="profile" :key="profile.id" :member="profile" @post-count="profile.posts_count = $event" />
    </main>
</template>

<style scoped>
.profile-page {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.profile-card {
    display: grid;
    gap: 20px;
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.profile-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 8px 16px;
}

.profile-update-status {
    color: var(--pencil);
    font-size: 14px;
}

.profile-state h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.1;
    overflow-wrap: anywhere;
}

.profile-bio {
    max-width: 60ch;
    color: var(--weathered-ink);
    line-height: 1.55;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.profile-facts {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 24px;
    font-size: 14px;
}

.profile-facts div {
    min-width: 0;
}

.profile-card dt {
    color: var(--pencil);
    font-size: 13px;
}

.profile-facts dd {
    margin-top: 4px;
    overflow-wrap: anywhere;
}

.profile-grade {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-weight: 600;
}

.profile-counts {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    padding-top: 16px;
    border-top: 1px solid var(--rule);
}

.profile-counts div {
    display: flex;
    flex-direction: column-reverse;
    gap: 2px;
}

.profile-counts dd {
    font-size: 18px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.profile-state {
    justify-items: start;
    gap: 12px;
}

.profile-state p {
    color: var(--pencil);
}

.profile-action {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 4px;
    cursor: pointer;
}
</style>
