<script setup>
import { Head, Link, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppHeader from '../components/AppHeader.vue';

const props = defineProps({
    memberId: { type: String, required: true },
});

const request = useHttp();
const profile = ref(null);
const failure = ref(null);
const avatarFailed = ref(false);
const retry = ref(0);
const countFormat = new Intl.NumberFormat('en-GB');
const dateFormat = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'UTC' });

const initials = computed(() => (profile.value?.name ?? '').trim().split(/\s+/u).slice(0, 2)
    .map((word) => Array.from(word)[0] ?? '').join('').toUpperCase());

watch([() => props.memberId, retry], async ([memberId], _, onCleanup) => {
    let active = true;
    onCleanup(() => {
        active = false;
        request.cancel();
    });

    profile.value = null;
    failure.value = null;
    avatarFailed.value = false;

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
            <header class="profile-identity">
                <div class="profile-avatar" aria-hidden="true">
                    <img
                        v-if="profile.profile_picture_url && !avatarFailed"
                        :src="profile.profile_picture_url"
                        alt=""
                        @error="avatarFailed = true"
                    />
                    <span v-else>{{ initials }}</span>
                </div>
                <h1 id="member-name">{{ profile.name }}</h1>
            </header>

            <p v-if="profile.bio" class="profile-bio">{{ profile.bio }}</p>

            <dl v-if="profile.climbing_grade || profile.climbing_since" class="profile-facts">
                <div v-if="profile.climbing_grade">
                    <dt>Climbing grade</dt>
                    <dd><span class="profile-grade">{{ profile.climbing_grade }}</span></dd>
                </div>
                <div v-if="profile.climbing_since">
                    <dt>Climbing since</dt>
                    <dd><time :datetime="profile.climbing_since">{{ dateFormat.format(new Date(profile.climbing_since)) }}</time></dd>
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

.profile-identity {
    display: flex;
    align-items: center;
    gap: 16px;
}

.profile-card h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.1;
    overflow-wrap: anywhere;
}

.profile-avatar {
    display: grid;
    flex: 0 0 clamp(64px, 12vw, 88px);
    aspect-ratio: 1;
    place-items: center;
    overflow: hidden;
    border-radius: 12px;
    background: var(--plywood);
    color: var(--weathered-ink);
    font-size: 24px;
    font-weight: 600;
}

.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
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
