<script setup>
import { Head, Link, useForm, useHttp, usePage } from "@inertiajs/vue3";
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import AppHeader from "../components/AppHeader.vue";
import ClimbLogForm from "../components/ClimbLogForm.vue";
import { climbLocationLabel } from "../climbLocation.js";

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

function climbLabel(climb) {
    return climb ? [climb.grade, climb.colour, `#${climb.id}`].filter(Boolean).join(" · ") : "Climb";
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

onMounted(() => loadEntries());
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
        <header class="log-header">
            <div>
                <h1 ref="logHeading" tabindex="-1">Climb log</h1>
                <p class="log-meta">Your private log of attempts and sends.</p>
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
            class="log-editor"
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

        <section
            id="gym-leaderboards"
            class="leaderboard-settings"
            aria-labelledby="leaderboard-settings-heading"
        >
            <h2 id="leaderboard-settings-heading">Gym leaderboards</h2>
            <p class="log-meta">
                Share your name and monthly sends at each gym. This includes
                sends you’ve already logged this month.
            </p>
            <div class="entry-actions">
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
                    class="profile-link leaderboard-verify"
                    >Verify email to join</Link
                >
            </div>
            <p
                v-if="
                    leaderboardError ||
                    leaderboardForm.errors.show_on_gym_leaderboards
                "
                class="log-error"
                role="alert"
            >
                {{
                    leaderboardError ||
                    leaderboardForm.errors.show_on_gym_leaderboards
                }}
            </p>
            <p v-if="leaderboardStatus" class="log-meta" role="status">
                {{ leaderboardStatus }}
            </p>
        </section>

        <section class="log-history" aria-labelledby="climb-history-heading">
            <h2 id="climb-history-heading">Logged climbs</h2>
            <p v-if="status" class="log-meta" role="status">{{ status }}</p>

            <ul v-if="result?.data.length" class="log-entries">
                <li
                    v-for="entry in result.data"
                    :key="entry.id"
                    class="log-entry"
                >
                    <header class="entry-heading">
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
                            class="log-meta"
                            :datetime="entry.completed_on"
                        >
                            {{
                                dateFormat.format(
                                    new Date(`${entry.completed_on}T00:00:00Z`),
                                )
                            }}
                        </time>
                        <span v-else class="log-meta">Date unknown</span>
                    </header>
                    <p class="log-meta">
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
                    <p v-if="entry.notes" class="entry-notes">
                        {{ entry.notes }}
                    </p>

                    <div
                        v-if="pendingDelete === entry.id"
                        class="delete-confirmation"
                    >
                        <p>Delete this climb from your log?</p>
                        <p v-if="deleteError" class="log-error" role="alert">
                            {{ deleteError }}
                        </p>
                        <div class="entry-actions">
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
                    <div v-else class="entry-actions">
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

            <div v-if="error" class="entry-actions">
                <p class="log-error" role="alert">{{ error }}</p>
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
                class="log-meta"
                role="status"
            >
                Loading climbs…
            </p>
            <p v-else-if="!result.data.length" class="log-meta">
                You haven’t logged any climbs yet.
            </p>

            <nav
                v-if="result?.last_page > 1"
                class="log-pagination"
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
                <span class="log-meta" aria-live="polite"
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
    </main>
</template>

<style scoped>
.climb-log {
    max-width: 720px;
    padding-block: clamp(24px, 5vw, 48px) 64px;
}

.log-header,
.entry-heading,
.entry-actions,
.log-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 16px;
}

.log-header,
.entry-heading,
.log-pagination {
    justify-content: space-between;
}

.log-header h1 {
    margin-bottom: 4px;
    font-size: clamp(1.5rem, 4vw, 2.375rem);
    font-weight: 600;
    letter-spacing: -0.045em;
    line-height: 1.1;
}

.log-editor,
.log-history,
.log-entries {
    display: grid;
    gap: 12px;
}

.log-editor,
.log-history {
    margin-top: 24px;
}

.leaderboard-settings {
    display: grid;
    gap: 4px;
    margin-top: 24px;
    padding: 16px;
    scroll-margin-top: 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.leaderboard-settings h2 {
    font-weight: 600;
}

.leaderboard-verify {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    font-size: 14px;
}

.log-editor,
.log-entry {
    padding: 16px;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.log-editor {
    padding: clamp(16px, 4vw, 24px);
}

.log-editor h2,
.log-history h2 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.log-entry {
    overflow-wrap: anywhere;
}

.entry-heading h3 {
    font-weight: 600;
}

.log-meta,
.log-error,
.delete-confirmation {
    font-size: 14px;
}

.log-meta {
    color: var(--pencil);
}

.log-error {
    color: var(--error-ink);
}

.entry-notes {
    margin-top: 8px;
    white-space: pre-wrap;
}

.delete-confirmation {
    display: grid;
    gap: 4px;
    margin-top: 8px;
    padding: 8px 12px;
    border-radius: 6px;
    background: var(--chalk);
}

.climb-log button {
    min-height: 44px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.climb-log button:hover:enabled {
    background: var(--plywood);
    cursor: pointer;
}

.entry-actions button,
.log-pagination button {
    padding-inline: 8px;
}

.climb-log .log-primary {
    padding-inline: 16px;
    background: var(--route-tape);
    color: var(--route-tape-ink);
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
