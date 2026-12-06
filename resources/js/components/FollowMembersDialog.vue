<script setup>
import { Link, useHttp } from "@inertiajs/vue3";
import { onBeforeUnmount, onMounted, ref, useId } from "vue";

const props = defineProps({
    endpoint: { type: String, required: true },
    subjectName: { type: String, required: true },
    title: { type: String, default: "Followers" },
    emptyMessage: { type: String, default: "No followers yet." },
});
const emit = defineEmits(["close"]);
const id = useId();

const request = useHttp();
const dialog = ref(null);
const members = ref([]);
const failedPhotos = ref(new Set());
const nextPage = ref(1);
const error = ref(false);

// Load the next page of members from the API endpoint.
async function loadMembers() {
    if (!nextPage.value || request.processing) return;

    error.value = false;
    try {
        const result = await request.get(
            `${props.endpoint}?page=${nextPage.value}`,
        );
        if (!result) return;

        members.value.push(...result.data);
        nextPage.value = result.next_page_url ? result.current_page + 1 : null;
    } catch {
        if (dialog.value?.open) error.value = true;
    }
}

onMounted(() => {
    dialog.value.showModal();
    loadMembers();
});

onBeforeUnmount(() => {
    request.cancel();
    if (dialog.value.open) dialog.value.close();
});
</script>

<template>
    <dialog
        ref="dialog"
        class="follow-dialog"
        :aria-labelledby="`${id}-title`"
        :aria-describedby="`${id}-subject`"
        @click.self="dialog.close()"
        @close="emit('close')"
    >
        <div class="follow-panel">
            <header class="follow-header">
                <div>
                    <h2 :id="`${id}-title`">{{ title }}</h2>
                    <p :id="`${id}-subject`">{{ subjectName }}</p>
                </div>
                <button type="button" autofocus @click="dialog.close()">
                    Close
                </button>
            </header>

            <ul v-if="members.length" class="follow-list">
                <li v-for="person in members" :key="person.id">
                    <Link
                        :href="`/members/${person.id}`"
                        class="follow-member"
                        @click="dialog.close()"
                    >
                        <span class="follow-avatar" aria-hidden="true">
                            <img
                                v-if="
                                    person.profile_picture_url &&
                                    !failedPhotos.has(person.id)
                                "
                                :src="person.profile_picture_url"
                                alt=""
                                @error="failedPhotos.add(person.id)"
                            />
                            <span v-else>{{
                                Array.from(person.name.trim())[0]?.toUpperCase()
                            }}</span>
                        </span>
                        {{ person.name }}
                    </Link>
                </li>
            </ul>

            <div v-if="error" class="follow-state">
                <p role="alert">Could not load this list.</p>
                <button type="button" @click="loadMembers">Try again</button>
            </div>
            <p
                v-else-if="!members.length && request.processing"
                class="follow-state"
                role="status"
            >
                Loading…
            </p>
            <p v-else-if="!members.length" class="follow-state">
                {{ emptyMessage }}
            </p>
            <div v-else-if="nextPage" class="follow-state">
                <button
                    type="button"
                    :disabled="request.processing"
                    @click="loadMembers"
                >
                    {{ request.processing ? "Loading…" : "Load more" }}
                </button>
            </div>
        </div>
    </dialog>
</template>

<style scoped>
:global(html:has(.follow-dialog[open])) {
    overflow: hidden;
}

.follow-dialog {
    width: min(100% - 32px, 400px);
    max-height: calc(100dvh - 32px);
    margin: auto;
    overflow: auto;
    overscroll-behavior: contain;
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
    color: var(--graphite);
}

.follow-dialog::backdrop {
    background: rgb(18 21 16 / 62%);
}

.follow-header {
    position: sticky;
    top: 0;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 16px;
    border-bottom: 1px solid var(--rule);
    background: var(--paper);
}

.follow-header h2 {
    font-size: 20px;
    font-weight: 600;
    line-height: 1.2;
}

.follow-header p,
.follow-state p {
    color: var(--pencil);
    font-size: 14px;
    overflow-wrap: anywhere;
}

.follow-header p {
    margin-top: 4px;
}

.follow-panel button {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.follow-panel button:enabled:hover {
    background: var(--plywood);
    cursor: pointer;
}

.follow-panel button:disabled {
    opacity: 0.65;
}

.follow-list {
    padding: 8px;
}

.follow-member {
    display: flex;
    min-height: 48px;
    align-items: center;
    gap: 12px;
    padding: 4px 8px;
    border-radius: 6px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.follow-member:hover,
.follow-member:focus-visible {
    background: var(--plywood);
}

.follow-avatar {
    display: grid;
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    place-items: center;
    overflow: hidden;
    border: 1px solid var(--rule);
    border-radius: 6px;
    background: var(--plywood);
    color: var(--weathered-ink);
    font-size: 14px;
}

.follow-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.follow-state {
    padding: 12px 16px;
    color: var(--pencil);
    font-size: 14px;
}

.follow-state [role="alert"] {
    color: var(--error-ink);
}
</style>
