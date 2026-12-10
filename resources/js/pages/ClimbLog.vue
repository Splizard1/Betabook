<script setup>
import { Head, Link, useForm, useHttp, usePage } from "@inertiajs/vue3";
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import AppHeader from "../components/AppHeader.vue";
import ClimbLogForm from "../components/ClimbLogForm.vue";
import { climbLabel, climbLocationLabel } from "../climbLocation.js";

const props = defineProps({
    today: { type: String, required: true },
    showOnGymLeaderboards: Boolean,
});

const page = usePage();
const request = useHttp();
const deleteRequest = useHttp();
const leaderboardForm = useForm({ show_on_gym_leaderboards: false });
const result = ref(null);
const currentEntry = ref(null);
const editing = ref(false);
const pendingDelete = ref(null);
const error = ref("");
const deleteError = ref("");
const status = ref("");
const leaderboardError = ref("");
const leaderboardStatus = ref("");
const logHeading = ref(null);
const editorHeading = ref(null);
const dateFormat = new Intl.DateTimeFormat("en-GB", {
    dateStyle: "medium",
    timeZone: "UTC",
});
let requestedPage = 1;
let editorTrigger;
let active = true;

async function loadEntries(page = 1) {
    if (!active || request.processing) return;

    requestedPage = page;
    error.value = "";
    try {
        const entries = await request.get(`/api/ascents?page=${page}`);
        if (!active || !entries) return;

        if (page > entries.last_page) {
            await loadEntries(entries.last_page);
            return;
        }

        result.value = entries;
    } catch (exception) {
        if (!active) return;

        if (exception.response?.status === 401) {
            result.value = null;
            error.value = "Sign in again to view your climb log.";
        } else {
            error.value = "Could not load your climb log. Try again.";
        }
    }
}

async function openEditor(event, entry = null) {
    editorTrigger = event.currentTarget;
    currentEntry.value = entry;
    status.value = "";
    editing.value = true;
    await nextTick();
    editorHeading.value?.focus();
}

async function closeEditor() {
    editing.value = false;
    currentEntry.value = null;
    await nextTick();
    const target = editorTrigger?.isConnected
        ? editorTrigger
        : logHeading.value;
    target?.focus({ preventScroll: true });
    editorTrigger = null;
}

async function entrySaved() {
    const updating = currentEntry.value !== null;
    status.value = updating ? "Climb log updated." : "Climb logged.";
    await closeEditor();
    await loadEntries(updating ? result.value?.current_page : 1);
}

function confirmDelete(entry) {
    pendingDelete.value = entry.id;
    deleteError.value = "";
    status.value = "";
}

async function deleteEntry(entry) {
    if (pendingDelete.value !== entry.id || deleteRequest.processing) return;

    deleteError.value = "";
    try {
        await deleteRequest.delete(`/api/ascents/${entry.id}`);
        if (!active) return;

        result.value.data = result.value.data.filter(
            (item) => item.id !== entry.id,
        );
        pendingDelete.value = null;
        status.value = "Log entry deleted.";
        logHeading.value?.focus({ preventScroll: true });
        await loadEntries(result.value.current_page);
    } catch (exception) {
        if (!active) return;

        deleteError.value =
            exception.response?.status === 401
                ? "Sign in again to delete this entry."
                : "Could not delete this entry. Try again.";
    }
}

function showLeaderboardError() {
    leaderboardError.value = "Could not update leaderboard sharing. Try again.";
    return false;
}

function toggleLeaderboardSharing() {
    if (leaderboardForm.processing) return;

    leaderboardError.value = "";
    leaderboardStatus.value = "";
    leaderboardForm.clearErrors();
    leaderboardForm.show_on_gym_leaderboards = !props.showOnGymLeaderboards;
    leaderboardForm.patch("/climb-log/leaderboard", {
        preserveScroll: true,
        onSuccess: ({ props: saved }) => {
            if (typeof saved.showOnGymLeaderboards !== "boolean") return;

            leaderboardStatus.value = saved.showOnGymLeaderboards
                ? "Leaderboard sharing enabled."
                : "Leaderboard sharing turned off.";
        },
        onHttpException: showLeaderboardError,
        onNetworkError: showLeaderboardError,
    });
}

onMounted(async () => {
    await loadEntries();

    if (active && window.location.hash === "#gym-leaderboards") {
        await nextTick();
        document.getElementById("gym-leaderboards")?.scrollIntoView();
    }
});
onBeforeUnmount(() => {
    active = false;
    request.cancel();
    deleteRequest.cancel();
});
</script>

<template>
    <Head title="Climb log" />
    <AppHeader />

    <main class="page-width climb-log">
        <header class="log-header flex flex-wrap items-center gap-y-2 gap-x-4 justify-between">
            <div>
                <h1 ref="logHeading" tabindex="-1">Climb log</h1>
                <p class="text-[14px] text-pencil">Your private log of attempts and sends.</p>
            </div>
            <button
                v-if="!editing"
                type="button"
                class="log-primary"
                :disabled="request.processing || pendingDelete !== null"
                @click="openEditor($event)"
            >
                Log a climb
            </button>
        </header>

        <section
            v-if="editing"
            class="log-editor grid gap-3 mt-6"
            aria-labelledby="climb-editor-heading"
        >
            <h2 id="climb-editor-heading" ref="editorHeading" tabindex="-1">
                {{ currentEntry ? "Edit log entry" : "Log a climb" }}
            </h2>
            <ClimbLogForm
                :entry="currentEntry"
                :today="today"
                @saved="entrySaved"
                @cancel="closeEditor"
            />
        </section>

        <section class="log-history grid gap-3 mt-6" aria-labelledby="climb-history-heading">
            <h2 id="climb-history-heading">Logged climbs</h2>
            <p v-if="status" class="text-[14px] text-pencil" role="status">{{ status }}</p>

            <ul v-if="result?.data.length" class="grid gap-3">
                <li
                    v-for="entry in result.data"
                    :key="entry.id"
                    class="log-entry wrap-anywhere"
                >
                    <header class="entry-heading flex flex-wrap items-center gap-y-2 gap-x-4 justify-between">
                        <h3>
                            <Link
                                v-if="entry.climb?.id"
                                :href="`/climbs/${entry.climb.id}`"
                                class="profile-link"
                                >{{ climbLabel(entry.climb) }}</Link
                            >
                            <template v-else>{{
                                climbLabel(entry.climb)
                            }}</template>
                        </h3>
                        <time
                            v-if="entry.completed_on"
                            class="text-[14px] text-pencil"
                            :datetime="entry.completed_on"
                        >
                            {{
                                dateFormat.format(
                                    new Date(`${entry.completed_on}T00:00:00Z`),
                                )
                            }}
                        </time>
                        <span v-else class="text-[14px] text-pencil">Date unknown</span>
                    </header>
                    <p class="text-[14px] text-pencil">
                        {{
                            [
                                entry.climb?.gym?.name,
                                climbLocationLabel(entry.climb),
                                entry.sent === false ? "Attempted" : "Sent",
                                entry.climb?.retired_at && "Retired",
                                entry.attempts != null &&
                                    `${entry.attempts} ${entry.attempts === 1 ? "attempt" : "attempts"}`,
                            ]
                                .filter(Boolean)
                                .join(" · ")
                        }}
                    </p>
                    <p v-if="entry.notes" class="mt-2 whitespace-pre-wrap">
                        {{ entry.notes }}
                    </p>

                    <div
                        v-if="pendingDelete === entry.id"
                        class="text-[14px] grid gap-1 mt-2 py-2 px-3 rounded-md bg-chalk"
                    >
                        <p>Delete this climb from your log?</p>
                        <p v-if="deleteError" class="log-error text-[14px] text-error-ink" role="alert">
                            {{ deleteError }}
                        </p>
                        <div class="entry-actions flex flex-wrap items-center gap-y-2 gap-x-4">
                            <button
                                type="button"
                                :disabled="deleteRequest.processing"
                                @click="deleteEntry(entry)"
                            >
                                {{
                                    deleteRequest.processing
                                        ? "Deleting…"
                                        : "Delete entry"
                                }}
                            </button>
                            <button
                                type="button"
                                :disabled="deleteRequest.processing"
                                @click="pendingDelete = null"
                            >
                                Cancel
                            </button>
                        </div>
                    </div>
                    <div v-else class="entry-actions flex flex-wrap items-center gap-y-2 gap-x-4">
                        <button
                            type="button"
                            :disabled="
                                editing ||
                                request.processing ||
                                pendingDelete !== null
                            "
                            @click="openEditor($event, entry)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            :disabled="
                                editing ||
                                request.processing ||
                                pendingDelete !== null
                            "
                            @click="confirmDelete(entry)"
                        >
                            Delete
                        </button>
                    </div>
                </li>
            </ul>

            <div v-if="error" class="entry-actions flex flex-wrap items-center gap-y-2 gap-x-4">
                <p class="log-error text-[14px] text-error-ink" role="alert">{{ error }}</p>
                <button
                    type="button"
                    :disabled="editing || pendingDelete !== null"
                    @click="loadEntries(requestedPage)"
                >
                    Try again
                </button>
            </div>
            <p
                v-else-if="!result || request.processing"
                class="text-[14px] text-pencil"
                role="status"
            >
                Loading climbs…
            </p>
            <p v-else-if="!result.data.length" class="text-[14px] text-pencil">
                You haven’t logged any climbs yet.
            </p>

            <nav
                v-if="result?.last_page > 1"
                class="log-pagination flex flex-wrap items-center gap-y-2 gap-x-4 justify-between"
                aria-label="Climb log pages"
            >
                <button
                    type="button"
                    :disabled="
                        editing ||
                        request.processing ||
                        pendingDelete !== null ||
                        result.current_page === 1
                    "
                    @click="loadEntries(result.current_page - 1)"
                >
                    Newer
                </button>
                <span class="text-[14px] text-pencil" aria-live="polite"
                    >{{ result.current_page }} of {{ result.last_page }}</span
                >
                <button
                    type="button"
                    :disabled="
                        editing ||
                        request.processing ||
                        pendingDelete !== null ||
                        result.current_page === result.last_page
                    "
                    @click="loadEntries(result.current_page + 1)"
                >
                    Older
                </button>
            </nav>
        </section>

        <section
            id="gym-leaderboards"
            class="leaderboard-settings"
            aria-labelledby="leaderboard-settings-heading"
        >
            <h2 id="leaderboard-settings-heading">Gym leaderboards</h2>
            <p class="text-[14px] text-pencil">
                Share your name and monthly sends at each gym. This includes
                sends you’ve already logged this month.
            </p>
            <div class="entry-actions flex flex-wrap items-center gap-y-2 gap-x-4">
                <button
                    v-if="
                        showOnGymLeaderboards ||
                        page.props.auth?.user?.emailVerified
                    "
                    type="button"
                    :disabled="leaderboardForm.processing"
                    @click="toggleLeaderboardSharing"
                >
                    {{
                        leaderboardForm.processing
                            ? "Saving…"
                            : showOnGymLeaderboards
                              ? "Leave gym leaderboards"
                              : "Join gym leaderboards"
                    }}
                </button>
                <Link
                    v-else
                    href="/verify-email"
                    class="profile-link inline-flex min-h-11 items-center text-[14px]"
                    >Verify email to join</Link
                >
            </div>
            <p
                v-if="
                    leaderboardError ||
                    leaderboardForm.errors.show_on_gym_leaderboards
                "
                class="log-error text-[14px] text-error-ink"
                role="alert"
            >
                {{
                    leaderboardError ||
                    leaderboardForm.errors.show_on_gym_leaderboards
                }}
            </p>
            <p v-if="leaderboardStatus" class="text-[14px] text-pencil" role="status">
                {{ leaderboardStatus }}
            </p>
        </section>
    </main>
</template>

<style scoped>
@reference "../../css/app.css";

.climb-log {
    @apply max-w-[720px] page-spacing;
}

.log-header h1 {
    margin-bottom: 4px;
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    @apply font-semibold tracking-[-0.045em] leading-[1.1];
}

.leaderboard-settings {
    @apply grid gap-1 mt-6 p-4;
    scroll-margin-top: 16px;
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.leaderboard-settings h2 {
    font-weight: 600;
}

.log-editor,
.log-entry {
    @apply p-4 border border-rule;
    @apply rounded-xl bg-paper;
}

.log-editor {
    padding: clamp(16px, 4vw, 24px);
}

.log-editor h2,
.log-history h2 {
    @apply text-[22px] font-semibold tracking-[-0.035em];
}

.entry-heading h3 {
    font-weight: 600;
}

.climb-log button {
    @apply min-h-11 rounded-md text-route-ink text-[14px] font-semibold;
}

.climb-log button:hover:enabled {
    @apply bg-plywood cursor-pointer;
}

.entry-actions button,
.log-pagination button {
    padding-inline: 8px;
}

.climb-log .log-primary {
    @apply px-4 bg-route-tape text-route-tape-ink;
}

.climb-log .log-primary:hover:enabled {
    background: color-mix(
        in srgb,
        var(--route-tape) 90%,
        var(--route-tape-ink)
    );
}

.climb-log button:disabled {
    opacity: 0.65;
}
</style>
