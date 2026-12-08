<script setup>
import { Head, Link, usePage } from "@inertiajs/vue3";
import { computed, nextTick, ref } from "vue";
import { climbLayoutHref, climbLocationLabel } from "../climbLocation.js";
import AppHeader from "../components/AppHeader.vue";
import ClimbLogForm from "../components/ClimbLogForm.vue";
import PostComposer from "../components/PostComposer.vue";
import PostList from "../components/PostList.vue";

const props = defineProps({
    climb: { type: Object, required: true },
    today: { type: String, required: true },
});
const page = usePage();
const user = computed(() => page.props.auth?.user);
const title = computed(() =>
    [props.climb.grade, props.climb.colour].filter(Boolean).join(" · "),
);
const layoutHref = computed(() => climbLayoutHref(props.climb));
const activeForm = ref(null);
const savedAction = ref(null);
const savedMessages = {
    log: "Climb logged.",
    beta: "Beta posted.",
    "beta-and-log": "Beta posted and climb logged.",
};
const postListVersion = ref(0);
const logButton = ref(null);
const postButton = ref(null);
const logHeading = ref(null);

// Open the log or beta form, and focus the heading.
async function openForm(action) {
    savedAction.value = null;
    activeForm.value = action;
    if (action === "log") {
        await nextTick();
        logHeading.value?.focus();
    }
}

async function closeForm() {
    const trigger = activeForm.value === "log" ? logButton : postButton;
    activeForm.value = null;
    await nextTick();
    trigger.value?.focus({ preventScroll: true });
}

function logSaved() {
    savedAction.value = "log";
    closeForm();
}

function betaPublished(_post, logged) {
    savedAction.value = logged ? "beta-and-log" : "beta";
    postListVersion.value++;
    closeForm();
}
</script>

<template>
    <Head :title="`${title} at ${climb.gym.name}`" />
    <AppHeader />

    <main class="page-width climb-page">
        <Link :href="`/gyms/${climb.gym.id}`" class="climb-back"
            >Back to {{ climb.gym.name }}</Link
        >

        <header class="climb-header">
            <h1>{{ title }}</h1>
            <p class="climb-meta">
                {{
                    [
                        climb.grade_system,
                        `Climb #${climb.id}`,
                        climbLocationLabel(climb),
                        climb.retired_at && "Retired",
                    ]
                        .filter(Boolean)
                        .join(" · ")
                }}
            </p>

            <div class="climb-actions">
                <Link v-if="layoutHref" :href="layoutHref" class="climb-action-link">
                    View on layout
                </Link>
                <template v-if="user">
                    <button
                        ref="logButton"
                        type="button"
                        class="climb-primary"
                        :disabled="activeForm !== null"
                        @click="openForm('log')"
                    >
                        Log climb
                    </button>
                    <button
                        v-if="user.emailVerified"
                        ref="postButton"
                        type="button"
                        :disabled="activeForm !== null"
                        @click="openForm('beta')"
                    >
                        Post beta
                    </button>
                    <Link v-else href="/verify-email" class="climb-action-link"
                        >Verify email to post beta</Link
                    >
                </template>
                <Link v-else href="/login" class="climb-action-link"
                    >Sign in to log this climb or post beta</Link
                >
            </div>
        </header>

        <p v-if="savedAction" class="climb-status" role="status">
            {{ savedMessages[savedAction] }}
            <Link
                v-if="savedAction !== 'beta'"
                href="/climb-log"
                class="profile-link"
                >View your climb log</Link
            >
        </p>

        <section
            v-if="activeForm === 'log'"
            class="climb-log-panel"
            aria-labelledby="climb-log-heading"
        >
            <h2 id="climb-log-heading" ref="logHeading" tabindex="-1">
                Log this climb
            </h2>
            <p class="climb-meta">Only you can see this entry.</p>
            <ClimbLogForm
                :fixed-climb="climb"
                :today="today"
                @saved="logSaved"
                @cancel="closeForm"
            />
        </section>

        <section
            v-if="activeForm === 'beta'"
            class="climb-beta-panel"
            aria-labelledby="climb-beta-heading"
        >
            <h2 id="climb-beta-heading">Post beta</h2>
            <PostComposer
                :open="true"
                :fixed-climb="climb"
                :today="today"
                @saved="betaPublished"
                @cancel="closeForm"
            />
        </section>

        <PostList
            :key="postListVersion"
            :endpoint="`/api/climbs/${climb.id}/posts`"
            title="Beta posts"
            empty-message="No beta posts yet."
        />
    </main>
</template>

<style scoped>
.climb-page {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.climb-back {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    margin-bottom: 8px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.climb-header,
.climb-log-panel {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    overflow-wrap: anywhere;
}

.climb-header h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    line-height: 1.1;
    letter-spacing: -0.045em;
}

.climb-header .climb-meta {
    margin-top: 8px;
}

.climb-meta,
.climb-status {
    color: var(--pencil);
    font-size: 14px;
}

.climb-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 12px;
    margin-top: 16px;
}

.climb-actions :is(button, a) {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.climb-actions button {
    border: 1px solid var(--rule);
}

.climb-actions button:enabled:hover {
    background: var(--plywood);
    cursor: pointer;
}

.climb-actions button:disabled {
    opacity: 0.65;
}

.climb-actions .climb-primary {
    border-color: transparent;
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.climb-actions .climb-primary:enabled:hover {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.climb-actions .climb-action-link {
    padding-inline: 0;
}

.climb-back:hover,
.climb-actions .climb-action-link:hover {
    color: var(--graphite);
}

.climb-status,
.climb-log-panel,
.climb-beta-panel {
    margin-top: 16px;
}

.climb-log-panel,
.climb-beta-panel {
    display: grid;
    gap: 12px;
}

.climb-page h2 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}
</style>
