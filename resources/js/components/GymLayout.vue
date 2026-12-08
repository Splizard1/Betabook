<script setup>
// This component manages the gym layout, including walls and climb pins. It allows users with management permissions to draw walls, place climb pins, and save changes to the gym layout.

import { Link, useHttp } from "@inertiajs/vue3";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import AuthField from "./AuthField.vue";

const props = defineProps({
    gymId: { type: Number, required: true },
    active: Boolean,
    canManage: Boolean,
    climbToPlace: { type: Object, default: null },
});

const loader = useHttp();
const request = useHttp();
const endpoint = `/api/gyms/${props.gymId}/layout`;
const layout = ref(null);
const levelId = ref(1);
const addingLevel = ref(false);
const levelName = ref("");
const wallDraft = ref(null);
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
const walls = computed(() => wallDraft.value ?? level.value?.walls ?? []);
const allPins = computed(() => layout.value?.pins ?? []);
const pins = computed(() =>
    allPins.value.filter(
        (pin) => (pin.layout_position.level_id ?? 1) === levelId.value,
    ),
);
const selectedPin = computed(() =>
    allPins.value.find((pin) => pin.id === selected.value?.id),
);
const placing = computed(() => props.canManage && Boolean(selected.value));
const drawing = computed(
    () => props.canManage && wallDraft.value !== null && !placing.value,
);
const usingGrid = computed(() => placing.value || drawing.value);
const previewPoint = computed(() => (usingGrid.value ? point.value : null));
const previewWall = computed(() =>
    drawing.value && start.value ? segment(start.value, point.value) : null,
);

function climbLabel(climb) {
    return [climb.grade, climb.colour, `#${climb.id}`]
        .filter(Boolean)
        .join(" · ");
}

function positionStyle({ x, y }) {
    return { left: `${x}%`, top: `${y}%` };
}

function segment(from, to) {
    return { x1: from.x, y1: from.y, x2: to.x, y2: to.y };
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
            }
        }
    } catch {
        error.value = "Could not load the gym layout. Try again.";
    }
}

function selectLevel(id) {
    if (wallDraft.value || busy.value || levelId.value === id) return;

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

function drawWalls() {
    wallDraft.value = [...walls.value];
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
        wallDraft.value.pop();
    }
}

function cancelWalls() {
    wallDraft.value = null;
    start.value = null;
    loadLayout();
}

async function saveWalls() {
    if (busy.value || start.value) return;

    error.value = "";
    notice.value = "";
    try {
        const saved = await request
            .transform(() => ({
                revision: draftRevision.value,
                level_id: levelId.value,
                walls: wallDraft.value,
            }))
            .put(endpoint);
        if (!saved) {
            error.value = "Check the walls and try saving again.";
            return;
        }

        layout.value = { ...layout.value, ...saved };
        wallDraft.value = null;
        notice.value = "Walls saved.";
    } catch (exception) {
        error.value =
            exception.response?.status === 409
                ? "Another editor updated the walls. Cancel this draft to load their changes."
                : "Could not save the walls. Try again.";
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
    const inset = placing.value ? 5 : 1;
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
    if (!usingGrid.value || busy.value) return;

    if (event.detail > 0) updatePointer(event);
    if (placing.value) {
        savePin(point.value);
        return;
    }

    if (!start.value) {
        if (wallDraft.value.length < 100) start.value = point.value;
        return;
    }

    if (start.value.x === point.value.x && start.value.y === point.value.y)
        return;
    wallDraft.value.push(segment(start.value, point.value));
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
            <button
                v-if="canManage && layout && !wallDraft && !placing"
                type="button"
                class="layout-primary"
                :disabled="busy"
                @click="drawWalls"
            >
                {{ walls.length ? "Edit walls" : "Draw walls" }}
            </button>
        </header>

        <p v-if="error" class="layout-error" role="alert">{{ error }}</p>
        <p v-if="notice" class="layout-copy" role="status">{{ notice }}</p>

        <template v-if="layout">
            <div
                v-if="levels.length > 1 || canManage"
                class="layout-actions layout-levels"
                role="group"
                aria-label="Gym levels"
            >
                <button
                    v-for="floor in levels"
                    :key="floor.id"
                    type="button"
                    :aria-pressed="levelId === floor.id"
                    aria-controls="gym-level-plan"
                    :disabled="busy || Boolean(wallDraft)"
                    @click="selectLevel(floor.id)"
                >
                    {{ floor.name }}
                </button>
                <button
                    v-if="canManage && !addingLevel"
                    type="button"
                    :disabled="busy || Boolean(wallDraft)"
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

            <div v-if="drawing" class="layout-tools">
                <div class="layout-actions">
                    <button
                        type="button"
                        :disabled="busy || (!walls.length && !start)"
                        @click="undoWall"
                    >
                        {{ start ? "Undo point" : "Undo last wall" }}
                    </button>
                    <button type="button" :disabled="busy" @click="cancelWalls">
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="layout-primary"
                        :disabled="busy || Boolean(start)"
                        @click="saveWalls"
                    >
                        Save walls
                    </button>
                </div>
            </div>

            <p v-if="usingGrid" id="layout-grid-help" class="layout-copy">
                {{
                    placing
                        ? "Select a spot on the grid for this climb."
                        : start
                          ? "Select the other end of the wall."
                          : walls.length === 100
                            ? "This plan has reached 100 wall segments."
                            : "Select two points on the grid to draw a wall."
                }}
                Use arrow keys and Enter to place a point with the keyboard.
            </p>

            <div v-if="canManage || walls.length || pins.length" id="gym-level-plan">
                <div
                    class="layout-actions layout-zoom"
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
                <div ref="viewport" class="layout-viewport">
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
                                :style="positionStyle(pin.layout_position)"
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
                                :style="positionStyle(pin.layout_position)"
                                :aria-label="`Open climb ${climbLabel(pin)}`"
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
                                placing ? 'Place climb pin' : 'Place wall point'
                            "
                            aria-describedby="layout-grid-help"
                            :disabled="
                                busy ||
                                (drawing && !start && walls.length === 100)
                            "
                            @pointermove="updatePointer"
                            @keydown="movePoint"
                            @click="placePoint"
                        ></button>
                        <p
                            v-if="!usingGrid && !walls.length && !pins.length"
                            class="layout-empty layout-copy"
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
                    <Link :href="`/climbs/${pin.id}`" class="profile-link">{{
                        climbLabel(pin)
                    }}</Link>
                    <button
                        v-if="canManage"
                        type="button"
                        :aria-label="`Move pin for ${climbLabel(pin)}`"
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
.gym-layout {
    display: grid;
    gap: 12px;
    margin-top: 16px;
    padding: clamp(16px, 4vw, 24px);
    border: 1px solid var(--rule);
    border-radius: 12px;
    background: var(--paper);
}

.layout-header,
.layout-tools,
.layout-actions,
.pinned-climbs li {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 8px;
}

.layout-header,
.layout-tools,
.pinned-climbs li {
    justify-content: space-between;
}

.layout-header h2 {
    font-size: 22px;
    font-weight: 600;
    letter-spacing: -0.035em;
}

.layout-copy,
.layout-error {
    color: var(--pencil);
    font-size: 14px;
    text-wrap: pretty;
}

.layout-levels {
    border-bottom: 1px solid var(--rule);
    padding-bottom: 4px;
}

.layout-levels button {
    overflow-wrap: anywhere;
}

.level-form {
    align-items: end;
    justify-content: flex-start;
    gap: 8px 12px;
}

.layout-error {
    color: var(--error-ink);
}

.gym-layout button:not(.layout-target) {
    min-height: 44px;
    padding-inline: 12px;
    border-radius: 6px;
    color: var(--route-ink);
    font-size: 14px;
    font-weight: 600;
}

.gym-layout button:not(.layout-target):enabled:hover {
    background: var(--plywood);
    cursor: pointer;
}

.gym-layout button.layout-primary {
    background: var(--route-tape);
    color: var(--route-tape-ink);
}

.gym-layout button:disabled {
    opacity: 0.65;
}

.layout-zoom {
    margin-bottom: 8px;
}

.layout-zoom button[aria-pressed="true"],
.layout-levels button[aria-pressed="true"] {
    background: var(--plywood);
    color: var(--graphite);
}

.layout-viewport {
    aspect-ratio: 4 / 3;
    overflow: auto;
    border: 1px solid var(--control-border);
    border-radius: 8px;
}

.layout-plane {
    position: relative;
    display: grid;
    isolation: isolate;
    place-items: center;
    aspect-ratio: 4 / 3;
    background-color: var(--chalk);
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

.layout-empty {
    padding: 8px 12px;
    border-radius: 6px;
    background: var(--paper);
}

.wall,
.pin,
.grid-point {
    position: absolute;
}

.wall {
    height: 5px;
    border-radius: 2px;
    background: var(--weathered-ink);
    transform-origin: left center;
}

.preview-wall {
    background: var(--route-ink);
    opacity: 0.6;
}

.layout-target {
    position: absolute;
    inset: 0;
    width: 100%;
    border-radius: 8px;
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
    width: 10px;
    height: 10px;
    border: 2px solid var(--paper);
    border-radius: 50%;
    background: var(--route-ink);
}

.pin {
    display: grid;
    min-width: 44px;
    min-height: 44px;
    place-items: center;
    border-radius: 50%;
}

.pin-grade {
    display: flex;
    width: max-content;
    min-width: 32px;
    max-width: 56px;
    aspect-ratio: 1;
    align-items: center;
    justify-content: center;
    padding-inline: 4px;
    border: 1px solid var(--route-ink);
    border-radius: 50%;
    background: var(--route-tape);
    color: var(--route-tape-ink);
    font-size: 12px;
    font-weight: 600;
}

.pin-grade > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

a.pin:hover .pin-grade {
    background: var(--paper);
    color: var(--route-ink);
}

.pinned-climbs li {
    min-height: 44px;
    border-bottom: 1px solid var(--rule);
}

.pinned-climbs a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    overflow-wrap: anywhere;
}
</style>
