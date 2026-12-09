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

            <ul v-if="members.length" class="p-2">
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
@reference "../../css/app.css";

:global(html:has(.follow-dialog[open])) {
    overflow: hidden;
}

.follow-dialog {
    width: min(100% - 32px, 400px);
    max-height: calc(100dvh - 32px);
    @apply m-auto overflow-auto overscroll-contain border border-rule;
    @apply rounded-xl bg-paper text-graphite;
}

.follow-dialog::backdrop {
    background: rgb(18 21 16 / 62%);
}

.follow-header {
    @apply sticky top-0 flex items-start justify-between gap-3 py-3 px-4 border-b border-b-rule bg-paper;
}

.follow-header h2 {
    @apply text-[20px] font-semibold leading-[1.2];
}

.follow-header p,
.follow-state p {
    @apply text-pencil text-[14px] wrap-anywhere;
}

.follow-header p {
    margin-top: 4px;
}

.follow-panel button {
    @apply min-h-11 px-3 rounded-md text-route-ink text-[14px] font-semibold;
}

.follow-panel button:enabled:hover {
    @apply bg-plywood cursor-pointer;
}

.follow-panel button:disabled {
    opacity: 0.65;
}

.follow-member {
    @apply flex min-h-12 items-center gap-3 py-1 px-2 rounded-md font-semibold wrap-anywhere;
}

.follow-member:hover,
.follow-member:focus-visible {
    background: var(--plywood);
}

.follow-avatar {
    @apply grid size-9;
    flex: 0 0 36px;
    @apply place-items-center overflow-hidden border border-rule;
    @apply rounded-md bg-plywood text-weathered-ink text-[14px];
}

.follow-avatar img {
    @apply size-full object-cover;
}

.follow-state {
    @apply py-3 px-4 text-pencil text-[14px];
}

.follow-state [role="alert"] {
    color: var(--error-ink);
}
</style>
