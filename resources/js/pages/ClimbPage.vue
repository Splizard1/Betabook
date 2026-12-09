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

    <main class="page-width climb-page max-w-[720px] page-spacing">
        <Link :href="`/gyms/${climb.gym.id}`" class="climb-back"
            >Back to {{ climb.gym.name }}</Link
        >

        <header class="climb-header">
            <h1>{{ title }}</h1>
            <p class="climb-meta text-pencil text-[14px]">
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

        <p v-if="savedAction" class="text-pencil text-[14px] mt-4" role="status">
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
            class="climb-log-panel mt-4 grid gap-3"
            aria-labelledby="climb-log-heading"
        >
            <h2 id="climb-log-heading" ref="logHeading" tabindex="-1">
                Log this climb
            </h2>
            <p class="climb-meta text-pencil text-[14px]">Only you can see this entry.</p>
            <ClimbLogForm
                :fixed-climb="climb"
                :today="today"
                @saved="logSaved"
                @cancel="closeForm"
            />
        </section>

        <section
            v-if="activeForm === 'beta'"
            class="mt-4 grid gap-3"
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
@reference "../../css/app.css";

.climb-back {
    @apply inline-flex min-h-11 items-center mb-2 text-route-ink text-[14px] font-semibold wrap-anywhere;
}

.climb-header,
.climb-log-panel {
    padding: clamp(20px, 4vw, 32px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper wrap-anywhere;
}

.climb-header h1 {
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold leading-[1.1] tracking-[-0.045em];
}

.climb-header .climb-meta {
    margin-top: 8px;
}

.climb-actions {
    @apply flex flex-wrap gap-y-2 gap-x-3 mt-4;
}

.climb-actions :is(button, a) {
    @apply inline-flex min-h-11 items-center px-3 rounded-md text-route-ink text-[14px] font-semibold;
}

.climb-actions button {
    border: 1px solid var(--rule);
}

.climb-actions button:enabled:hover {
    @apply bg-plywood cursor-pointer;
}

.climb-actions button:disabled {
    opacity: 0.65;
}

.climb-actions .climb-primary {
    @apply border-transparent bg-route-tape text-route-tape-ink;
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

.climb-page h2 {
    @apply text-[22px] font-semibold tracking-[-0.035em];
}
</style>
