<script setup>
// This component manages the gym layout, including walls and climb pins. It allows users with management permissions to draw walls, place climb pins, and save changes to the gym layout.

import { Link, useHttp } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import AuthField from "./AuthField.vue";
import { climbHoldColour, climbLabel, climbPinArea } from "../climbLocation.js";

const props = defineProps({
    gymId: { type: Number, required: true },
    active: Boolean,
    canManage: Boolean,
    climbToPlace: { type: Object, default: null },
    highlightedClimbId: { type: Number, default: null },
});

const loader = useHttp();
const request = useHttp();
const endpoint = `/api/gyms/${props.gymId}/layout`;
const layout = ref(null);
const levelId = ref(1);
const addingLevel = ref(false);
const levelName = ref("");
const draft = ref(null);
const editingLabels = ref(false);
const labelIndex = ref(null);
const movingLabel = ref(false);
const labelInput = ref(null);
const draftRevision = ref(0);
const start = ref(null);
const point = ref({ x: 50, y: 50 });
const selected = ref(null);
const gridButton = ref(null);
const viewport = ref(null);
const zoom = ref(1);
const error = ref("");
const notice = ref("");
const busy = computed(() => loader.processing || request.processing);
const levels = computed(() => layout.value?.levels ?? []);
const level = computed(() =>
    levels.value.find((floor) => floor.id === levelId.value),
);
const walls = computed(() => draft.value?.walls ?? level.value?.walls ?? []);
const labels = computed(() => draft.value?.labels ?? level.value?.labels ?? []);
const selectedLabel = computed(() => draft.value?.labels[labelIndex.value]);
const allPins = computed(() => layout.value?.pins ?? []);
const pins = computed(() =>
    allPins.value.filter(
        (pin) => (pin.layout_position.level_id ?? 1) === levelId.value,
    ),
);
const selectedPin = computed(() =>
    allPins.value.find((pin) => pin.id === selected.value?.id),
);
const highlightedPin = computed(() =>
    allPins.value.find((pin) => pin.id === props.highlightedClimbId),
);
const placing = computed(() => props.canManage && Boolean(selected.value));
const editing = computed(() => props.canManage && draft.value !== null && !placing.value);
const drawing = computed(() => editing.value && !editingLabels.value);
const labeling = computed(() => editing.value && editingLabels.value);
const usingGrid = computed(() => placing.value || drawing.value || labeling.value);
const gridDisabled = computed(() =>
    busy.value ||
    (drawing.value && !start.value && walls.value.length >= 100) ||
    (labeling.value && !movingLabel.value && labels.value.length >= 100),
);
const previewPoint = computed(() => usingGrid.value && !gridDisabled.value ? point.value : null);
const previewWall = computed(() =>
    drawing.value && start.value
        ? segment(start.value, point.value)
        : null,
);

function pinLabel(pin) {
    return [climbLabel(pin), climbPinArea(pin)].filter(Boolean).join(" · ");
}

function positionStyle({ x, y }) {
    return { left: `${x}%`, top: `${y}%` };
}

function pinStyle(pin) {
    return { ...positionStyle(pin.layout_position), "--hold-colour": climbHoldColour(pin) };
}

function segment(from, to) {
    return { x1: from.x, y1: from.y, x2: to.x, y2: to.y };
}

function labelStyle({ x, y }) {
    // The anchor shifts near the edges so the text box fits inside the grid.
    return { ...positionStyle({ x, y }), transform: `translate(-${x}%, -${y}%)` };
}

function wallStyle({ x1, y1, x2, y2 }) {
    const dx = x2 - x1;
    // The plane is 4:3, so vertical distances scale against its width.
    const dy = (y2 - y1) * 0.75;

    return {
        ...positionStyle({ x: x1, y: y1 }),
        width: `${Math.hypot(dx, dy)}%`,
        transform: `translateY(-50%) rotate(${Math.atan2(dy, dx)}rad)`,
    };
}

async function focusGrid() {
    await nextTick();
    gridButton.value?.focus({ preventScroll: true });
}

async function showHighlightedPin() {
    if (!highlightedPin.value) return;

    selectLevel(highlightedPin.value.layout_position.level_id ?? 1);
    await nextTick();
    viewport.value?.querySelector(".highlighted-pin")?.scrollIntoView({ block: "nearest" });
}

async function loadLayout() {
    if (busy.value) return;

    error.value = "";
    try {
        const result = await loader.get(endpoint);
        if (result) {
            const firstLoad = layout.value === null;
            layout.value = result;
            if (placing.value) {
                if (firstLoad) showSavedPin();
                focusGrid();
            } else if (firstLoad) {
                showHighlightedPin();
            }
        }
    } catch {
        error.value = "Could not load the gym layout. Try again.";
    }
}

function selectLevel(id) {
    if (draft.value || busy.value || levelId.value === id) return;

    levelId.value = id;
    point.value = { x: 50, y: 50 };
    changeZoom(1);
    notice.value = "";
    error.value = "";
}

function cancelAddLevel() {
    addingLevel.value = false;
    levelName.value = "";
    request.clearErrors("name");
}

async function addLevel() {
    if (busy.value) return;

    error.value = "";
    request.clearErrors("name");
    try {
        const saved = await request
            .transform(() => ({ name: levelName.value.trim() }))
            .post(`${endpoint}/levels`);
        if (!saved) return;

        layout.value = { ...layout.value, ...saved };
        cancelAddLevel();
        selectLevel(saved.level_id);
        notice.value = `${level.value.name} added.`;
    } catch {
        error.value = "Could not add the level. Try again.";
    }
}

function editLayout(labelsOnly = false) {
    draft.value = {
        walls: [...walls.value],
        labels: labels.value.map((label) => ({ ...label })),
    };
    editingLabels.value = labelsOnly;
    finishLabel();
    cancelAddLevel();
    draftRevision.value = layout.value.revision;
    start.value = null;
    notice.value = "";
    error.value = "";
    focusGrid();
}

function undoWall() {
    if (start.value) {
        start.value = null;
    } else {
        draft.value.walls.pop();
    }
}

function cancelLayout() {
    finishLabel();
    draft.value = null;
    start.value = null;
    loadLayout();
}

function finishLabel() {
    if (selectedLabel.value && !selectedLabel.value.text.trim()) {
        draft.value.labels.splice(labelIndex.value, 1);
    }

    labelIndex.value = null;
    movingLabel.value = false;
}

async function editLabel(index) {
    labelIndex.value = index;
    movingLabel.value = false;
    await nextTick();
    labelInput.value?.focus();
}

function clearLabel() {
    draft.value.labels.splice(labelIndex.value, 1);
    labelIndex.value = null;
    movingLabel.value = false;
    focusGrid();
}

function moveLabel() {
    movingLabel.value = true;
    point.value = { x: selectedLabel.value.x, y: selectedLabel.value.y };
    focusGrid();
}

function placeLabel() {
    if (movingLabel.value) {
        Object.assign(selectedLabel.value, point.value);
        editLabel(labelIndex.value);
        return;
    }

    finishLabel();
    draft.value.labels.push({ ...point.value, text: "" });
    editLabel(draft.value.labels.length - 1);
}

async function saveLayout() {
    if (busy.value || start.value) return;

    finishLabel();
    error.value = "";
    notice.value = "";
    try {
        const saved = await request
            .transform(() => ({
                revision: draftRevision.value,
                level_id: levelId.value,
                walls: draft.value.walls,
                labels: draft.value.labels
                    .map((label) => ({ ...label, text: label.text.trim() }))
                    .filter((label) => label.text),
            }))
            .put(endpoint);
        if (!saved) {
            error.value = Object.values(request.errors)[0] ?? "Check the layout and try saving again.";
            return;
        }

        layout.value = { ...layout.value, ...saved };
        draft.value = null;
        notice.value = editingLabels.value ? "Labels saved." : "Walls saved.";
    } catch (exception) {
        error.value =
            exception.response?.status === 409
                ? "Another editor updated the layout. Cancel this draft to load their changes."
                : "Could not save the layout. Try again.";
    }
}

function showSavedPin() {
    const position = selectedPin.value?.layout_position;
    if (!position) return;

    const pinLevel = position.level_id ?? 1;
    selectLevel(pinLevel);
    if (levelId.value === pinLevel) point.value = position;
}

function selectClimb(climb) {
    if (!props.canManage) return;

    selected.value = climb;
    point.value = { x: 50, y: 50 };
    start.value = null;
    error.value = "";
    notice.value = "";
    showSavedPin();
    if (props.active) focusGrid();
}

async function savePin(position) {
    if (!placing.value || busy.value) return;

    const climb = selected.value;
    error.value = "";
    notice.value = "";
    const location = position === null
        ? null
        : { ...position, level_id: levelId.value };
    try {
        const saved = await request
            .transform(() => ({ position: location }))
            .patch(`${endpoint}/climbs/${climb.id}`);
        if (!saved) {
            error.value = "Choose a point inside the layout.";
            return;
        }

        const otherPins = allPins.value.filter((pin) => pin.id !== saved.id);
        layout.value.pins = saved.layout_position
            ? [...otherPins, saved].sort((a, b) => a.id - b.id)
            : otherPins;
        if (selected.value === climb) selected.value = null;
        notice.value = position ? "Climb pin saved." : "Climb pin removed.";
    } catch (exception) {
        error.value =
            exception.response?.status === 404
                ? "This climb is no longer active at this gym."
                : "Could not update the pin. Try again.";
    }
}

async function changeZoom(factor) {
    if (factor === zoom.value || !viewport.value) return;

    const view = viewport.value;
    const x = (view.scrollLeft + view.clientWidth / 2) / view.scrollWidth;
    const y = (view.scrollTop + view.clientHeight / 2) / view.scrollHeight;
    zoom.value = factor;
    await nextTick();
    view.scrollLeft = x * view.scrollWidth - view.clientWidth / 2;
    view.scrollTop = y * view.scrollHeight - view.clientHeight / 2;
}

function gridCoordinate(value) {
    const inset = placing.value ? 5 : labeling.value ? 0 : 1;
    return Math.min(100 - inset, Math.max(inset, Math.round(value)));
}

function updatePointer(event) {
    const box = event.currentTarget.getBoundingClientRect();
    point.value = {
        x: gridCoordinate(((event.clientX - box.left) / box.width) * 100),
        y: gridCoordinate(((event.clientY - box.top) / box.height) * 100),
    };
}

const directions = {
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
};

function movePoint(event) {
    if (event.key === "Escape") {
        start.value = null;
        return;
    }

    const direction = directions[event.key];
    if (!direction) return;

    event.preventDefault();
    const step = event.shiftKey ? 5 : 1;
    point.value = {
        x: gridCoordinate(point.value.x + direction[0] * step),
        y: gridCoordinate(point.value.y + direction[1] * step),
    };

    if (zoom.value === 1 || !viewport.value) return;

    const view = viewport.value;
    const x = (point.value.x / 100) * view.scrollWidth;
    const y = (point.value.y / 100) * view.scrollHeight;
    view.scrollLeft = Math.min(
        x - 12,
        Math.max(view.scrollLeft, x + 12 - view.clientWidth),
    );
    view.scrollTop = Math.min(
        y - 12,
        Math.max(view.scrollTop, y + 12 - view.clientHeight),
    );
}

function placePoint(event) {
    if (!usingGrid.value || gridDisabled.value) return;

    if (event.detail > 0) updatePointer(event);
    if (placing.value) {
        savePin(point.value);
        return;
    }

    if (labeling.value) {
        placeLabel();
        return;
    }

    if (!start.value) {
        start.value = point.value;
        return;
    }

    if (start.value.x === point.value.x && start.value.y === point.value.y)
        return;
    draft.value.walls.push(segment(start.value, point.value));
    start.value = null;
}

watch(
    () => props.active,
    (active) => {
        if (active) loadLayout();
    },
    { immediate: true },
);

watch(
    () => props.climbToPlace,
    (climb) => {
        if (climb) selectClimb(climb);
    },
    { immediate: true },
);

watch(() => props.highlightedClimbId, showHighlightedPin);

onBeforeUnmount(() => {
    loader.cancel();
    request.cancel();
});
</script>

<template>
    <section
        id="gym-layout"
        class="gym-layout"
        aria-labelledby="gym-layout-heading"
    >
        <header class="layout-header">
            <h2 id="gym-layout-heading" tabindex="-1">Gym layout</h2>
            <div v-if="canManage && layout && !draft && !placing" class="layout-actions">
                <button type="button" :disabled="busy" @click="editLayout(true)">
                    {{ labels.length ? "Edit labels" : "Add labels" }}
                </button>
                <button type="button" class="layout-primary" :disabled="busy" @click="editLayout()">
                    {{ walls.length ? "Edit walls" : "Draw walls" }}
                </button>
            </div>
        </header>

        <p v-if="error" class="layout-error" role="alert">{{ error }}</p>
        <p v-if="notice" class="layout-copy" role="status">{{ notice }}</p>
        <p v-if="layout && highlightedClimbId && !highlightedPin" class="layout-copy">
            This climb no longer has a pin on this layout.
        </p>

        <template v-if="layout">
            <div
                v-if="levels.length > 1 || canManage"
                class="layout-actions layout-levels border-b border-b-rule pb-1"
                role="group"
                aria-label="Gym levels"
            >
                <button
                    v-for="floor in levels"
                    :key="floor.id"
                    type="button"
                    :aria-pressed="levelId === floor.id"
                    aria-controls="gym-level-plan"
                    :disabled="busy || Boolean(draft)"
                    @click="selectLevel(floor.id)"
                >
                    {{ floor.name }}
                </button>
                <button
                    v-if="canManage && !addingLevel"
                    type="button"
                    :disabled="busy || Boolean(draft)"
                    @click="addingLevel = true"
                >
                    Add level
                </button>
            </div>

            <form v-if="addingLevel" class="layout-tools level-form" @submit.prevent="addLevel">
                <AuthField
                    v-model="levelName"
                    name="gym-level-name"
                    label="Level name"
                    placeholder="e.g. Upstairs"
                    maxlength="60"
                    :readonly="busy"
                    :error="request.errors.name"
                    @input="request.clearErrors('name')"
                />
                <div class="layout-actions">
                    <button type="button" :disabled="busy" @click="cancelAddLevel">Cancel</button>
                    <button type="submit" class="layout-primary" :disabled="busy || !levelName.trim()">Save level</button>
                </div>
            </form>

            <div v-if="placing" class="layout-tools">
                <p class="layout-copy">
                    Place pin for <strong>{{ climbLabel(selected) }}</strong>
                    on {{ level.name }}.
                </p>
                <div class="layout-actions">
                    <button
                        v-if="selectedPin"
                        type="button"
                        :disabled="busy"
                        @click="savePin(null)"
                    >
                        Remove pin
                    </button>
                    <button
                        type="button"
                        :disabled="busy"
                        @click="selected = null"
                    >
                        Cancel placement
                    </button>
                </div>
            </div>

            <div v-if="drawing || labeling" class="layout-tools">
                <div class="layout-actions">
                    <button
                        v-if="drawing"
                        type="button"
                        :disabled="busy || (!walls.length && !start)"
                        @click="undoWall"
                    >
                        {{ start ? "Undo point" : "Undo last wall" }}
                    </button>
                    <button v-if="labeling && selectedLabel && !movingLabel" type="button" :disabled="busy" @click="moveLabel">
                        Move label
                    </button>
                    <button v-if="labeling && selectedLabel" type="button" :disabled="busy" @click="clearLabel">
                        Remove label
                    </button>
                    <button type="button" :disabled="busy" @click="cancelLayout">
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="layout-primary"
                        :disabled="busy || Boolean(start)"
                        @click="saveLayout"
                    >
                        {{ labeling ? "Save labels" : "Save walls" }}
                    </button>
                </div>
            </div>

            <p v-if="usingGrid" id="layout-grid-help" class="layout-copy">
                {{
                    placing
                        ? "Select a spot on the grid for this climb."
                        : labeling
                          ? movingLabel
                            ? "Select a new spot for the label."
                            : "Select a spot to add a label, or select a label to edit it."
                          : start
                            ? "Select the other end of the wall."
                            : "Select two points on the grid to draw a wall."
                }}
                <span v-if="drawing && walls.length >= 100">This level has reached the wall limit.</span>
                <span v-if="labeling && labels.length >= 100">This level has reached the label limit.</span>
                Use arrow keys and Enter to place a point with the keyboard.
            </p>

            <div v-if="canManage || walls.length || labels.length || pins.length" id="gym-level-plan">
                <div
                    class="layout-actions layout-zoom mb-2"
                    role="group"
                    aria-label="Layout zoom"
                >
                    <button
                        type="button"
                        :aria-pressed="zoom === 1"
                        @click="changeZoom(1)"
                    >
                        Fit
                    </button>
                    <button
                        type="button"
                        :aria-pressed="zoom === 2"
                        @click="changeZoom(2)"
                    >
                        2×
                    </button>
                </div>
                <div
                    ref="viewport"
                    class="layout-viewport"
                    :class="{ 'layout-zoomed': zoom > 1 }"
                >
                    <div
                        class="layout-plane"
                        :style="{ width: `${zoom * 100}%` }"
                    >
                        <span
                            v-for="(wall, index) in walls"
                            :key="index"
                            class="wall"
                            :style="wallStyle(wall)"
                            aria-hidden="true"
                        ></span>
                        <template v-for="(label, index) in labels" :key="`label-${index}`">
                            <template v-if="label.text.trim() && (!labeling || index !== labelIndex || movingLabel)">
                                <button
                                    v-if="labeling"
                                    type="button"
                                    class="map-label editable-label"
                                    :style="labelStyle(label)"
                                    :title="label.text"
                                    :aria-label="`Edit label ${label.text}`"
                                    :disabled="busy || movingLabel"
                                    @click="editLabel(index)"
                                >{{ label.text }}</button>
                                <span
                                    v-else
                                    class="map-label"
                                    :style="labelStyle(label)"
                                    :title="label.text"
                                >{{ label.text }}</span>
                            </template>
                        </template>
                        <span
                            v-if="previewWall"
                            class="wall preview-wall"
                            :style="wallStyle(previewWall)"
                            aria-hidden="true"
                        ></span>
                        <template v-for="pin in pins" :key="pin.id">
                            <span
                                v-if="usingGrid"
                                class="pin"
                                :style="pinStyle(pin)"
                                aria-hidden="true"
                            >
                                <span class="pin-grade">
                                    <span>{{ pin.grade }}</span>
                                </span>
                            </span>
                            <Link
                                v-else
                                :href="`/climbs/${pin.id}`"
                                class="pin"
                                :class="{ 'highlighted-pin': pin.id === highlightedClimbId }"
                                :style="pinStyle(pin)"
                                :aria-label="`Open climb ${pinLabel(pin)}`"
                                :title="climbLabel(pin)"
                            >
                                <span class="pin-grade">
                                    <span>{{ pin.grade }}</span>
                                </span>
                            </Link>
                        </template>
                        <span
                            v-if="previewPoint"
                            class="grid-point"
                            :style="positionStyle(previewPoint)"
                            aria-hidden="true"
                        ></span>
                        <button
                            v-if="usingGrid"
                            ref="gridButton"
                            type="button"
                            class="layout-target"
                            :aria-label="
                                placing ? 'Place climb pin' : labeling ? 'Place label' : 'Place wall point'
                            "
                            aria-describedby="layout-grid-help"
                            :disabled="gridDisabled"
                            @pointermove="updatePointer"
                            @keydown="movePoint"
                            @click="placePoint"
                        ></button>
                        <input
                            v-if="labeling && selectedLabel && !movingLabel"
                            ref="labelInput"
                            v-model="selectedLabel.text"
                            class="map-label-input z-3 w-[164px] min-h-11 px-2 text-[16px]"
                            :style="labelStyle(selectedLabel)"
                            type="text"
                            maxlength="60"
                            aria-label="Label text"
                            placeholder="e.g. Overhang"
                            :readonly="busy"
                            @keydown.enter.prevent="finishLabel(); focusGrid()"
                        />
                        <p
                            v-if="!usingGrid && !walls.length && !labels.length && !pins.length"
                            class="layout-copy py-2 px-3 rounded-md bg-paper"
                        >
                            Draw walls to start your layout.
                        </p>
                    </div>
                </div>
            </div>
            <p v-else id="gym-level-plan" class="layout-copy">
                {{ levels.length > 1 ? "There’s no layout for this level yet." : "This gym hasn’t published a layout yet." }}
            </p>

            <p
                v-if="canManage && !usingGrid && !pins.length"
                class="layout-copy"
            >
                Use <strong>Place pin</strong> on a climb in the Climbs tab to
                mark its location.
            </p>

            <ul
                v-if="pins.length"
                class="pinned-climbs"
                aria-label="Pinned climbs"
            >
                <li v-for="pin in pins" :key="pin.id">
                    <Link :href="`/climbs/${pin.id}`" class="profile-link" :aria-label="pinLabel(pin)">{{
                        climbLabel(pin)
                    }}</Link>
                    <button
                        v-if="canManage"
                        type="button"
                        :aria-label="`Move pin for ${pinLabel(pin)}`"
                        :disabled="busy"
                        @click="selectClimb(pin)"
                    >
                        Move pin
                    </button>
                </li>
            </ul>
        </template>
        <button v-else-if="error" type="button" @click="loadLayout">
            Try again
        </button>
        <p v-else class="layout-copy" role="status">Loading layout…</p>
    </section>
</template>

<style scoped>
@reference "../../css/app.css";

.gym-layout {
    @apply grid gap-3 mt-4;
    padding: clamp(16px, 4vw, 24px);
    border: 1px solid var(--rule);
    @apply rounded-xl bg-paper;
}

.layout-header,
.layout-tools,
.layout-actions,
.pinned-climbs li {
    @apply flex flex-wrap items-center gap-y-1 gap-x-2;
}

.layout-header,
.layout-tools,
.pinned-climbs li {
    justify-content: space-between;
}

.layout-header h2 {
    @apply text-[22px] font-semibold tracking-[-0.035em];
}

.layout-copy,
.layout-error {
    @apply text-pencil text-[14px] text-pretty;
}

.layout-levels button {
    overflow-wrap: anywhere;
}

.level-form {
    @apply [align-items:end] justify-start gap-y-2 gap-x-3;
}

.layout-error {
    color: var(--error-ink);
}

.gym-layout button:not(.layout-target, .map-label) {
    @apply min-h-11 px-3 rounded-md text-route-ink text-[14px] font-semibold;
}

.gym-layout button:not(.layout-target, .map-label):enabled:hover {
    @apply bg-plywood cursor-pointer;
}

.gym-layout button.layout-primary {
    @apply bg-route-tape text-route-tape-ink;
}

.gym-layout button:disabled {
    opacity: 0.65;
}

.layout-zoom button[aria-pressed="true"],
.layout-levels button[aria-pressed="true"] {
    @apply bg-plywood text-graphite;
}

.layout-viewport {
    @apply aspect-4/3 overflow-hidden border border-control-border;
    border-radius: 8px;
}

.layout-viewport.layout-zoomed {
    overflow: auto;
}

.layout-plane {
    @apply relative grid;
    isolation: isolate;
    @apply place-items-center aspect-4/3 bg-chalk;
    background-image:
        linear-gradient(to right, var(--rule) 1px, transparent 1px),
        linear-gradient(to bottom, var(--rule) 1px, transparent 1px),
        linear-gradient(
            to right,
            color-mix(in srgb, var(--rule) 55%, transparent) 1px,
            transparent 1px
        ),
        linear-gradient(
            to bottom,
            color-mix(in srgb, var(--rule) 55%, transparent) 1px,
            transparent 1px
        );
    background-size:
        10% 10%,
        10% 10%,
        2% 2%,
        2% 2%;
}

.wall,
.pin,
.grid-point,
.map-label,
.map-label-input {
    position: absolute;
}

.map-label,
.map-label-input {
    max-width: min(180px, 85%);
    border: 1px solid var(--control-border);
    @apply rounded-sm bg-paper text-graphite;
}

.map-label {
    @apply overflow-hidden py-0.5 px-1.5 text-[12px] font-semibold text-ellipsis whitespace-nowrap;
}

.editable-label {
    @apply z-2 cursor-pointer;
}

.editable-label:hover:enabled {
    @apply border-route-ink bg-plywood;
}

.wall {
    height: 5px;
    border-radius: 2px;
    background: var(--weathered-ink);
    transform-origin: left center;
}

.preview-wall {
    @apply bg-route-ink opacity-60;
}

.layout-target {
    position: absolute;
    inset: 0;
    @apply w-full rounded-lg;
    cursor: crosshair;
}

.layout-target:focus-visible {
    outline-offset: -3px;
}

.grid-point,
.pin {
    transform: translate(-50%, -50%);
}

.grid-point {
    @apply size-2.5;
    border: 2px solid var(--paper);
    @apply rounded-[50%] bg-route-ink;
}

.pin {
    @apply grid min-w-11 min-h-11 place-items-center rounded-[50%];
}

.pin-grade {
    @apply flex w-max min-w-8 max-w-14 aspect-square items-center justify-center px-1 border border-route-ink;
    @apply rounded-[50%] bg-route-tape text-route-tape-ink text-[12px] font-semibold;
    box-shadow: inset 0 0 0 3px var(--hold-colour, transparent);
}

.pin-grade > span {
    @apply overflow-hidden text-ellipsis whitespace-nowrap;
}

a.pin:hover .pin-grade {
    @apply bg-paper text-route-ink;
}

.highlighted-pin {
    z-index: 1;
}

.highlighted-pin .pin-grade {
    outline: 2px solid var(--route-ink);
    outline-offset: 3px;
}

.pinned-climbs li {
    @apply min-h-11 border-b border-b-rule;
}

.pinned-climbs a {
    @apply inline-flex items-center min-h-11 wrap-anywhere;
}
</style>
