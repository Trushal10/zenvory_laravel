<script setup>
/**
 * Zenvory — shipping label cropper: THE BOX EDITOR.
 *
 * Detection is a first guess, never an answer, so this is the component the
 * seller actually judges the tool by: the page on screen with the crop boxes
 * over it, every one of them draggable, resizable, deletable and drawable by
 * hand.
 *
 * KEEPING THE BOXES ON THE IMAGE
 * ------------------------------
 * The one bug that would sink this is a box drifting off its label when the
 * window resizes, the sidebar opens or the phone rotates. Three rules prevent
 * it, and they are worth stating plainly because every shortcut here breaks
 * something:
 *
 *   1. A box is stored ONLY as `{x, y, w, h}` in 0..1 page fractions — the same
 *      contract `detect.js`, `templates.js` and `crop.js` speak. No pixel value
 *      is ever held in state, so there is nothing to go stale.
 *   2. A box is POSITIONED in per-cent of the stage (`left: 43.2100%`). The
 *      stage is the exact box the page image is painted into, so the browser
 *      re-registers every box during a resize, in the same layout pass, with no
 *      JavaScript involved and therefore no frame where they disagree.
 *   3. A pointer position is converted through a FRESH `getBoundingClientRect()`
 *      on every single move rather than one cached at gesture start. Caching is
 *      the classic drift bug: the page scrolls a few pixels mid-drag and every
 *      later move is off by that much.
 *
 * The stage itself is sized in JavaScript from the measured frame width and the
 * page's aspect ratio — a ResizeObserver feeds it — because CSS `aspect-ratio`
 * plus a `max-height` silently stops preserving the ratio once the height
 * constraint binds, and a stage that is not the image's shape puts every box in
 * the wrong place.
 *
 * INPUT
 * -----
 * Pointer events throughout, so mouse, pen and touch take one code path. Boxes
 * and handles set `touch-action: none` so a drag on them never scrolls the page;
 * the page itself keeps normal touch scrolling, and drawing a new box by touch
 * is behind an explicit Draw toggle — a finger dragged across a preview means
 * "scroll" far more often than it means "draw a rectangle".
 *
 * Nothing here is mouse-only: every box is a real `<button>`, so Tab walks
 * through them, arrows move, Shift and arrows resize, Delete removes, and the
 * toolbar covers adding and deleting without a pointer at all.
 *
 * This component is CONTROLLED: it renders `rects` and emits `change` with a new
 * array. It never keeps its own copy of the geometry, because two copies of the
 * truth is the other way this kind of editor goes wrong.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { useReducedMotion } from 'motion-v';
import { Loader2, Plus, SquareDashedMousePointer, Trash2 } from 'lucide-vue-next';
import { clampRectToPage, sortReadingOrder } from '../../lib/labels/detect';

const props = defineProps({
  page: { type: Object, default: null },
  rects: { type: Array, default: () => [] },
  pageLabel: { type: String, default: '' },
  minSize: { type: Number, default: 0.03 },
  maxHeight: { type: Number, default: 620 },
  disabled: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
});

const emit = defineEmits(['change', 'select']);

const uid = useId();
const hintId = `${uid}-hint`;
const reduce = useReducedMotion();

const frameRef = ref(null);
const stageRef = ref(null);
const canvasRef = ref(null);
const boxRefs = ref([]);

const frameWidth = ref(0);
const selected = ref(null);
const draft = ref(null);
const drawMode = ref(false);
const gesturing = ref(false);

let gesture = null;
let focusAfterRender = null;

const pad2 = (n) => String(Math.max(0, Math.round(Number(n) || 0))).padStart(2, '0');

/** A page fraction as a CSS per-cent. Four decimals is well under a pixel. */
const pc = (n) => `${(Number(n) * 100).toFixed(4)}%`;

const percent = (n) => Math.round(Number(n) * 100);

/** Fallback shape when nothing has been rendered yet: A4 portrait. */
const FALLBACK_RATIO = 210 / 297;

/** Size of a box added from the toolbar, as a fraction of the page. */
const NEW_BOX = { w: 0.34, h: 0.24 };

/**
 * The eight resize grips. `x` and `y` are where the grip sits on the box, as a
 * fraction of it, so they position in per-cent like everything else.
 */
const HANDLES = [
  { id: 'nw', x: 0, y: 0, cursor: 'nwse-resize' },
  { id: 'n', x: 0.5, y: 0, cursor: 'ns-resize' },
  { id: 'ne', x: 1, y: 0, cursor: 'nesw-resize' },
  { id: 'e', x: 1, y: 0.5, cursor: 'ew-resize' },
  { id: 'se', x: 1, y: 1, cursor: 'nwse-resize' },
  { id: 's', x: 0.5, y: 1, cursor: 'ns-resize' },
  { id: 'sw', x: 0, y: 1, cursor: 'nesw-resize' },
  { id: 'w', x: 0, y: 0.5, cursor: 'ew-resize' },
];

/** Arrow keys, as a direction. */
const ARROWS = {
  ArrowLeft: { x: -1, y: 0 },
  ArrowRight: { x: 1, y: 0 },
  ArrowUp: { x: 0, y: -1 },
  ArrowDown: { x: 0, y: 1 },
};

const hold = (n, low, high) => Math.min(Math.max(n, low), high);

/**
 * Slide a box without changing its size. Deliberately not `clampRectToPage`,
 * which would shrink a box pushed against an edge — dragging a label off the
 * page must stop it at the edge, not quietly resize it.
 */
function moveRect(rect, dx, dy) {
  const w = Math.min(rect.w, 1);
  const h = Math.min(rect.h, 1);

  return { ...rect, x: hold(rect.x + dx, 0, 1 - w), y: hold(rect.y + dy, 0, 1 - h), w, h };
}

/**
 * Drag one edge or corner. Each moving edge is held inside the page AND kept a
 * minimum away from the edge opposite it, so a box can be made small but never
 * inverted or collapsed to nothing.
 */
function resizeRect(rect, handle, dx, dy, min) {
  const floor = hold(min, 0.002, 0.9);

  let left = rect.x;
  let top = rect.y;
  let right = rect.x + rect.w;
  let bottom = rect.y + rect.h;

  if (handle.includes('w')) left = hold(left + dx, 0, right - floor);
  if (handle.includes('e')) right = hold(right + dx, left + floor, 1);
  if (handle.includes('n')) top = hold(top + dy, 0, bottom - floor);
  if (handle.includes('s')) bottom = hold(bottom + dy, top + floor, 1);

  return { ...rect, x: left, y: top, w: right - left, h: bottom - top };
}

/* ---------------------------------------------------------------- *
 * Stage geometry
 * ---------------------------------------------------------------- */

const locked = computed(() => props.disabled || props.busy);
const count = computed(() => props.rects.length);

const preview = computed(() => {
  const surface = props.page?.canvas || null;
  if (!surface) return null;

  return {
    canvas: surface,
    width: Number(props.page?.width) || Number(surface.width) || 0,
    height: Number(props.page?.height) || Number(surface.height) || 0,
  };
});

const ratio = computed(() =>
  preview.value && preview.value.width > 0 && preview.value.height > 0
    ? preview.value.width / preview.value.height
    : FALLBACK_RATIO,
);

const stageWidth = computed(() =>
  Math.max(1, Math.round(Math.min(frameWidth.value, props.maxHeight * ratio.value))),
);
const stageHeight = computed(() => Math.max(1, Math.round(stageWidth.value / ratio.value)));
const measured = computed(() => frameWidth.value > 0);

let observer = null;
let onResize = null;

// Only the width is read: the frame's height follows the stage, and reading it
// back would be a loop.
onMounted(() => {
  const frame = frameRef.value;
  if (!frame) return;

  const read = (width) => {
    if (Math.abs(frameWidth.value - width) >= 0.5) frameWidth.value = width;
  };

  read(frame.getBoundingClientRect().width);

  if (typeof ResizeObserver === 'undefined') {
    onResize = () => read(frame.getBoundingClientRect().width);
    window.addEventListener('resize', onResize);
    return;
  }

  observer = new ResizeObserver((entries) => {
    for (const entry of entries) read(entry.contentRect.width);
  });
  observer.observe(frame);
});

onBeforeUnmount(() => {
  observer?.disconnect();
  if (onResize) window.removeEventListener('resize', onResize);

  // Give the preview's backing store back rather than waiting for the
  // collector. A few of these at A4 is tens of megabytes.
  const canvas = canvasRef.value;
  if (canvas) {
    canvas.width = 0;
    canvas.height = 0;
  }
});

/* ---------------------------------------------------------------- *
 * Painting the page
 * ---------------------------------------------------------------- */

watch(
  [preview, stageWidth, stageHeight, measured],
  () => {
    const canvas = canvasRef.value;
    const source = preview.value?.canvas;
    if (!canvas || !source || !measured.value) return;

    const sourceWidth = Number(source.width) || 0;
    const sourceHeight = Number(source.height) || 0;
    // A canvas the engine has already released reads back 0 x 0; drawing it
    // throws, so leave the white stage as it is.
    if (sourceWidth <= 0 || sourceHeight <= 0) return;

    // Capped at 2: past that the memory cost of a full-page bitmap outruns any
    // visible gain, and mobile Safari starts refusing the allocation.
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.round(stageWidth.value * dpr));
    canvas.height = Math.max(1, Math.round(stageHeight.value * dpr));

    const ctx = canvas.getContext('2d', { alpha: false });
    if (!ctx) return;

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';

    try {
      ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
    } catch {
      // The source went away between the check and the draw. The white stage
      // stands in until the parent hands over a fresh render.
    }
  },
  { flush: 'post' },
);

/* ---------------------------------------------------------------- *
 * Selection
 * ---------------------------------------------------------------- */

watch(count, (n) => {
  if (selected.value != null && selected.value >= n) selected.value = null;
});

watch(selected, (index) => emit('select', index));

/* ---------------------------------------------------------------- *
 * Writing back
 * ---------------------------------------------------------------- */

/**
 * End of an edit: sort into reading order, keep the selection on the box the
 * seller was working with, and renumber.
 *
 * Focus is restored by index AFTER the commit, because committing re-sorts the
 * array and the box the seller is nudging can change position in it. Without
 * this, one arrow key press across a row boundary would drop focus.
 */
function commit(next, keep, options = {}) {
  const ordered = sortReadingOrder(next);
  const index = keep ? ordered.indexOf(keep) : -1;

  selected.value = index >= 0 ? index : null;
  if (options.focus && index >= 0) focusAfterRender = index;

  emit('change', ordered);
  flushFocus();
}

async function flushFocus() {
  if (focusAfterRender == null) return;
  const index = focusAfterRender;
  focusAfterRender = null;
  await nextTick();
  boxRefs.value[index]?.focus({ preventScroll: true });
}

function removeBox(index, options = {}) {
  if (index == null || !props.rects[index]) return;

  const ordered = sortReadingOrder(props.rects.filter((_, i) => i !== index));
  const next = ordered.length === 0 ? null : Math.min(index, ordered.length - 1);

  selected.value = next;
  if (options.focus && next != null) focusAfterRender = next;

  emit('change', ordered);
  flushFocus();
}

function addBox() {
  // Step each new box down and across so a run of them is not one stack.
  const drift = Math.min(props.rects.length * 0.04, 0.4);
  const rect = clampRectToPage(
    { x: 0.06 + drift, y: 0.06 + drift, w: NEW_BOX.w, h: NEW_BOX.h },
    props.minSize,
  );

  commit([...props.rects, rect], rect, { focus: true });
}

/* ---------------------------------------------------------------- *
 * Pointer
 * ---------------------------------------------------------------- */

/** Client coordinates to page fractions, measured fresh every time. */
function pointerToPage(event) {
  const stage = stageRef.value;
  if (!stage) return { x: 0, y: 0 };

  const box = stage.getBoundingClientRect();
  if (box.width <= 0 || box.height <= 0) return { x: 0, y: 0 };

  return { x: (event.clientX - box.left) / box.width, y: (event.clientY - box.top) / box.height };
}

function startGesture(event, spec) {
  if (locked.value || event.button !== 0) return;

  event.preventDefault();
  event.stopPropagation();

  gesture = {
    ...spec,
    pointerId: event.pointerId,
    origin: pointerToPage(event),
    // The array is captured here and edited from this copy, so a re-render part
    // way through a drag cannot make the gesture jump.
    rects: props.rects.slice(),
    live: null,
    draft: null,
  };

  try {
    stageRef.value?.setPointerCapture(event.pointerId);
  } catch {
    // Capture is an optimisation; the window listeners below do the work.
  }

  gesturing.value = true;
}

function onMove(event) {
  if (!gesture || event.pointerId !== gesture.pointerId) return;

  const point = pointerToPage(event);
  const dx = point.x - gesture.origin.x;
  const dy = point.y - gesture.origin.y;

  if (gesture.type === 'draw') {
    const rect = clampRectToPage({ x: gesture.origin.x, y: gesture.origin.y, w: dx, h: dy }, 0);
    gesture.draft = rect;
    draft.value = rect;
    return;
  }

  const base = gesture.rects[gesture.index];
  if (!base) return;

  const next =
    gesture.type === 'resize'
      ? resizeRect(base, gesture.handle, dx, dy, props.minSize)
      : moveRect(base, dx, dy);

  const list = gesture.rects.slice();
  list[gesture.index] = next;
  gesture.live = next;

  // Mid-gesture update: array order is left alone so numbers hold still.
  emit('change', list);
}

function onEnd(event) {
  if (!gesture) return;
  if (event?.pointerId != null && event.pointerId !== gesture.pointerId) return;

  try {
    stageRef.value?.releasePointerCapture(gesture.pointerId);
  } catch {
    // Already released, or never captured.
  }

  const finished = gesture;
  gesture = null;
  gesturing.value = false;

  if (finished.type === 'draw') {
    draft.value = null;
    const drawn = finished.draft;
    // A box smaller than the minimum is a stray click or a slip, not a label.
    // Dropping it silently is kinder than leaving a speck behind.
    if (drawn && drawn.w >= props.minSize && drawn.h >= props.minSize) {
      commit([...finished.rects, drawn], drawn);
    }
    return;
  }

  const live = finished.live;
  if (!live) return; // pressed and released without moving: a plain select

  const list = finished.rects.slice();
  list[finished.index] = live;
  commit(list, live);
}

watch(gesturing, (on) => {
  if (on) {
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onEnd);
    window.addEventListener('pointercancel', onEnd);
  } else {
    window.removeEventListener('pointermove', onMove);
    window.removeEventListener('pointerup', onEnd);
    window.removeEventListener('pointercancel', onEnd);
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('pointermove', onMove);
  window.removeEventListener('pointerup', onEnd);
  window.removeEventListener('pointercancel', onEnd);
});

function onStagePointerDown(event) {
  if (locked.value || event.button !== 0) return;
  // A finger dragged across the preview means "scroll the page" far more often
  // than "draw a box", so touch drawing waits for the Draw toggle. Mouse and pen
  // have a hover state and a cursor, so they can draw straight away.
  if (event.pointerType === 'touch' && !drawMode.value) return;

  selected.value = null;
  startGesture(event, { type: 'draw' });
}

function onBoxPointerDown(event, index) {
  if (locked.value) return;
  selected.value = index;
  startGesture(event, { type: 'move', index });
  // startGesture calls preventDefault, which is what stops a drag selecting text
  // — but it also stops the button taking focus, so focus is set here.
  boxRefs.value[index]?.focus({ preventScroll: true });
}

/* ---------------------------------------------------------------- *
 * Keyboard
 * ---------------------------------------------------------------- */

function onBoxKeyDown(event, index) {
  if (locked.value) return;

  const rect = props.rects[index];
  if (!rect) return;

  if (event.key === 'Delete' || event.key === 'Backspace') {
    event.preventDefault();
    removeBox(index, { focus: true });
    return;
  }

  if (event.key === 'Escape') {
    event.preventDefault();
    event.currentTarget.blur();
    selected.value = null;
    return;
  }

  const direction = ARROWS[event.key];
  if (!direction) return;

  // Arrow keys scroll the page by default, which would fight every nudge.
  event.preventDefault();

  // Steps are in preview pixels, so a nudge moves what the eye expects at any
  // zoom: Alt for one pixel, Ctrl or Cmd for a jump, plain for a nudge.
  let steps = 3;
  if (event.altKey) steps = 1;
  else if (event.ctrlKey || event.metaKey) steps = 20;

  const dx = (direction.x * steps) / Math.max(stageWidth.value, 1);
  const dy = (direction.y * steps) / Math.max(stageHeight.value, 1);

  const next = event.shiftKey ? resizeRect(rect, 'se', dx, dy, props.minSize) : moveRect(rect, dx, dy);

  const list = props.rects.slice();
  list[index] = next;
  commit(list, next, { focus: true });
}

const selectedRect = computed(() => (selected.value != null ? props.rects[selected.value] : null));

const setBoxRef = (el, index) => {
  boxRefs.value[index] = el;
};

const boxLabel = (rect, index) =>
  `Crop box ${index + 1} of ${count.value}. ${percent(rect.w)} per cent wide, ${percent(rect.h)} per cent tall, ` +
  `${percent(rect.x)} per cent from the left, ${percent(rect.y)} per cent from the top.`;

const TOOL_BTN =
  'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-[0.8125rem] font-medium transition duration-200 ease-spring';
</script>

<template>
  <div class="w-full">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
      <!-- One space after the count (the JSX wrote it as an explicit {' '}), and
           none before the page label, whose own " · " is the separator. -->
      <p class="font-mono text-[11px] uppercase leading-none tracking-[0.18em] text-sub">
        <span class="tabular-nums text-ink">{{ pad2(count) }}</span>
        {{ count === 1 ? 'box' : 'boxes'
        }}<span v-if="pageLabel" class="text-sub"> · {{ pageLabel }}</span>
      </p>

      <div class="flex flex-wrap items-center gap-2">
        <slot name="actions" />

        <button
          type="button"
          :disabled="locked"
          :class="[
            TOOL_BTN,
            'border-ink/15 bg-card text-ink hover:border-ink/30 hover:shadow-lift',
            locked ? 'cursor-not-allowed opacity-50 hover:border-ink/15 hover:shadow-none' : '',
          ]"
          @click="addBox"
        >
          <Plus :size="16" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
          Add box
        </button>

        <button
          type="button"
          :disabled="locked"
          :aria-pressed="drawMode"
          :class="[
            TOOL_BTN,
            drawMode
              ? 'border-teal-500 bg-teal-50 text-teal-700'
              : 'border-ink/15 bg-card text-ink hover:border-ink/30 hover:shadow-lift',
            locked ? 'cursor-not-allowed opacity-50 hover:border-ink/15 hover:shadow-none' : '',
          ]"
          @click="drawMode = !drawMode"
        >
          <SquareDashedMousePointer :size="16" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
          Draw
        </button>

        <button
          type="button"
          :disabled="locked || selected == null"
          :class="[
            TOOL_BTN,
            'border-ink/15 bg-card text-ink hover:border-ink/30 hover:shadow-lift',
            locked || selected == null ? 'cursor-not-allowed opacity-50 hover:border-ink/15 hover:shadow-none' : '',
          ]"
          @click="removeBox(selected, { focus: true })"
        >
          <Trash2 :size="16" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
          Delete
        </button>
      </div>
    </div>

    <!-- The padding sits on the outer box and the measured frame carries none, so
         getBoundingClientRect() and ResizeObserver's content box agree —
         measuring a padded element gives a stage a few pixels too wide until the
         observer's first callback corrects it. -->
    <div class="mt-3 rounded-xl2 border border-ink/10 bg-ink/[0.035] p-3 sm:p-4">
      <div ref="frameRef" class="flex w-full justify-center">
        <div
          ref="stageRef"
          role="group"
          aria-label="Crop boxes on the page preview"
          :aria-describedby="hintId"
          :style="{
            width: `${stageWidth}px`,
            height: `${stageHeight}px`,
            // Drawing needs the pointer stream; scrolling needs it back. The
            // toggle is the only honest way to have both on one surface.
            touchAction: drawMode && !locked ? 'none' : 'auto',
          }"
          :class="[
            'relative select-none rounded-lg bg-white shadow-hair',
            drawMode && !locked ? 'cursor-crosshair' : '',
          ]"
          @pointerdown="onStagePointerDown"
        >
          <canvas ref="canvasRef" aria-hidden="true" class="block h-full w-full rounded-lg" />

          <button
            v-for="(rect, index) in rects"
            :key="index"
            :ref="(el) => setBoxRef(el, index)"
            type="button"
            :disabled="locked"
            :aria-label="boxLabel(rect, index)"
            :aria-pressed="index === selected"
            :style="{
              left: pc(rect.x),
              top: pc(rect.y),
              width: pc(rect.w),
              height: pc(rect.h),
              touchAction: 'none',
            }"
            :class="[
              'absolute block rounded-[3px] border-2 transition-colors duration-150',
              locked ? 'cursor-default' : 'cursor-move',
              index === selected
                ? 'border-teal-500 bg-teal-500/10'
                : 'border-teal-500/60 bg-teal-500/[0.06] hover:border-teal-500 hover:bg-teal-500/10',
            ]"
            @pointerdown="onBoxPointerDown($event, index)"
            @keydown="onBoxKeyDown($event, index)"
            @focus="selected = index"
          >
            <span
              aria-hidden="true"
              :class="[
                'pointer-events-none absolute left-0 top-0 m-1 inline-flex h-5 min-w-[1.375rem]',
                'items-center justify-center rounded-full px-1.5 font-mono text-[10px]',
                'leading-none tabular-nums text-white',
                index === selected ? 'bg-teal-500' : 'bg-teal-500/75',
              ]"
            >
              {{ pad2(index + 1) }}
            </span>
          </button>

          <div
            v-if="selectedRect && !locked"
            aria-hidden="true"
            class="pointer-events-none absolute"
            :style="{
              left: pc(selectedRect.x),
              top: pc(selectedRect.y),
              width: pc(selectedRect.w),
              height: pc(selectedRect.h),
            }"
          >
            <!-- 24px of grab area around a 10px grip: small enough to see the
                 corner it belongs to, big enough for a fingertip. -->
            <span
              v-for="handle in HANDLES"
              :key="handle.id"
              :style="{ left: pc(handle.x), top: pc(handle.y), cursor: handle.cursor, touchAction: 'none' }"
              class="pointer-events-auto absolute -ml-3 -mt-3 flex h-6 w-6 items-center justify-center"
              @pointerdown="startGesture($event, { type: 'resize', index: selected, handle: handle.id })"
            >
              <span class="h-2.5 w-2.5 rounded-[2px] border border-teal-700 bg-white shadow-hair" />
            </span>
          </div>

          <div
            v-if="draft"
            aria-hidden="true"
            class="pointer-events-none absolute rounded-[3px] border-2 border-dashed border-teal-500 bg-teal-500/10"
            :style="{ left: pc(draft.x), top: pc(draft.y), width: pc(draft.w), height: pc(draft.h) }"
          />

          <div v-if="count === 0 && !busy" class="pointer-events-none absolute inset-0 flex items-center justify-center p-4">
            <p
              class="max-w-[30ch] rounded-xl2 border border-ink/10 bg-paper/95 px-4 py-3 text-center text-[0.8125rem] leading-relaxed text-sub shadow-hair"
            >
              No boxes on this page. Drag across the page to draw one, or press Add box.
            </p>
          </div>

          <div v-if="busy" class="absolute inset-0 flex items-center justify-center rounded-lg bg-paper/70">
            <Loader2
              :size="24"
              :stroke-width="1.75"
              aria-hidden="true"
              :class="['text-teal-500', reduce ? '' : 'animate-spin']"
            />
          </div>
        </div>
      </div>
    </div>

    <p role="status" aria-live="polite" class="sr-only">
      {{ count }} crop {{ count === 1 ? 'box' : 'boxes' }} on this page.
    </p>

    <p :id="hintId" class="mt-3 max-w-[70ch] text-[0.8125rem] leading-relaxed text-sub">
      Drag a box to move it, or a corner to resize it. Drag across empty paper to draw a new one — on a phone, turn Draw
      on first. With the keyboard: Tab to a box, arrow keys move it, Shift and arrow keys resize it, Delete removes it.
      Hold Alt for single-pixel steps, Ctrl for larger ones.
    </p>
  </div>
</template>
