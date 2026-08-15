<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { usePopover } from '../../composables/usePopover';

/**
 * A date field whose calendar belongs to the design.
 *
 * `<input type="date">` draws its own calendar from the operating system, and no
 * CSS reaches inside it — so on the P&L range, the claim deadline and the
 * job-work due date the seller got a system panel in a system font in the middle
 * of a designed screen. This draws the calendar instead.
 *
 * The VALUE CONTRACT is unchanged: in and out it is `YYYY-MM-DD`, the same
 * string the native input emitted, so every caller, query param and API payload
 * stays exactly as it was. What is shown in the box is `DD-MM-YYYY`, which is
 * what Chrome rendered here for an Indian locale.
 *
 * Typing still works — `15-08-2026`, `15/8/26` and `2026-08-15` all parse — so
 * nobody is forced through the calendar to enter a date they already know.
 *
 * Every date is handled as plain {y, m, d} numbers and any Date it does build is
 * built with Date.UTC. A local-time Date would shift a day across a timezone
 * boundary, and this app writes dates straight into a ledger.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps({
  modelValue: { type: [String, null], default: '' },
  /** Bounds, inclusive, as YYYY-MM-DD — same as the native min/max. */
  min: { type: String, default: '' },
  max: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  placeholder: { type: String, default: 'dd-mm-yyyy' },
});

const emit = defineEmits(['update:modelValue']);

const uid = useId();
const focusBox = () => document.getElementById(`${uid}-i`)?.focus();
const pop = usePopover({ gap: 4, matchWidth: false, minWidth: 268, returnFocus: focusBox });

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December'];
const WEEKDAYS = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

const pad = (n) => String(n).padStart(2, '0');
const toISO = (p) => `${p.y}-${pad(p.m)}-${pad(p.d)}`;
const display = (p) => `${pad(p.d)}-${pad(p.m)}-${p.y}`;

const fromISO = (s) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(s || ''));
  if (!m) return null;
  const p = { y: +m[1], m: +m[2], d: +m[3] };

  return p.m >= 1 && p.m <= 12 && p.d >= 1 && p.d <= daysInMonth(p.y, p.m) ? p : null;
};

function daysInMonth(y, m) {
  return new Date(Date.UTC(y, m, 0)).getUTCDate();
}

function firstWeekday(y, m) {
  return new Date(Date.UTC(y, m - 1, 1)).getUTCDay();
}

/** Shift a date by whole days, staying in UTC. */
function addDays(p, n) {
  const t = new Date(Date.UTC(p.y, p.m - 1, p.d) + n * 86400000);

  return { y: t.getUTCFullYear(), m: t.getUTCMonth() + 1, d: t.getUTCDate() };
}

function addMonths({ y, m }, n) {
  const total = y * 12 + (m - 1) + n;

  return { y: Math.floor(total / 12), m: (total % 12) + 1 };
}

const today = (() => {
  const t = new Date();

  return { y: t.getFullYear(), m: t.getMonth() + 1, d: t.getDate() };
})();

const selected = computed(() => fromISO(props.modelValue));

/**
 * Boolean(), not the bare `&&` chain. With no bounds set the chain returns `''`,
 * and Vue reads `:disabled=""` as the attribute being present — so every day in
 * the month came out disabled on the claim deadline, the job-work due date and
 * the report ranges, none of which pass min or max.
 */
const outOfRange = (p) => {
  const iso = toISO(p);

  return Boolean((props.min && iso < props.min) || (props.max && iso > props.max));
};

/* ---------------- the text box ---------------- */

const text = ref('');

watch(
  () => props.modelValue,
  (v) => {
    const p = fromISO(v);
    text.value = p ? display(p) : '';
  },
  { immediate: true },
);

/** '15-08-2026' | '15/8/26' | '2026-08-15' -> ISO, '' to clear, null if unusable. */
function parseTyped(raw) {
  const s = String(raw).trim();
  if (!s) return '';

  let m = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/.exec(s);
  if (m) return validate(+m[1], +m[2], +m[3]);

  m = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{2,4})$/.exec(s);
  if (m) {
    const y = +m[3] < 100 ? 2000 + +m[3] : +m[3];

    return validate(y, +m[2], +m[1]);
  }

  return null;
}

function validate(y, m, d) {
  if (m < 1 || m > 12 || d < 1 || d > daysInMonth(y, m)) return null;

  return toISO({ y, m, d });
}

function commitTyped() {
  const parsed = parseTyped(text.value);

  // Unusable text snaps back to the value that is actually held, the way a
  // native date input refuses to keep a half-typed date.
  if (parsed === null) {
    const p = selected.value;
    text.value = p ? display(p) : '';
    return;
  }

  if (parsed !== props.modelValue) emit('update:modelValue', parsed);
}

/* ---------------- the calendar ---------------- */

const cursor = ref({ y: today.y, m: today.m });
const focusDay = ref(null);
const dayEls = ref({});

const grid = computed(() => {
  const { y, m } = cursor.value;
  const lead = firstWeekday(y, m);
  const start = addDays({ y, m, d: 1 }, -lead);

  return Array.from({ length: 42 }, (_, i) => {
    const p = addDays(start, i);

    return {
      ...p,
      key: toISO(p),
      inMonth: p.m === m && p.y === y,
      isToday: p.y === today.y && p.m === today.m && p.d === today.d,
      isSelected: !!selected.value && toISO(p) === toISO(selected.value),
      disabled: outOfRange(p),
    };
  });
});

const heading = computed(() => `${MONTHS[cursor.value.m - 1]} ${cursor.value.y}`);

async function focusCell(p) {
  focusDay.value = p;
  if (p.y !== cursor.value.y || p.m !== cursor.value.m) cursor.value = { y: p.y, m: p.m };
  await nextTick();
  dayEls.value[toISO(p)]?.focus();
}

function openCalendar() {
  if (props.disabled) return;

  const start = selected.value || today;
  cursor.value = { y: start.y, m: start.m };
  pop.open.value = true;
  focusCell(start);
}

function pick(p) {
  if (p.disabled) return;
  emit('update:modelValue', toISO(p));
  pop.close();
  focusBox();
}

function onGridKey(e, p) {
  const jump = {
    ArrowLeft: () => addDays(p, -1),
    ArrowRight: () => addDays(p, 1),
    ArrowUp: () => addDays(p, -7),
    ArrowDown: () => addDays(p, 7),
    Home: () => ({ ...p, d: 1 }),
    End: () => ({ ...p, d: daysInMonth(p.y, p.m) }),
    PageUp: () => clampToMonth(addMonths(p, -1), p.d),
    PageDown: () => clampToMonth(addMonths(p, 1), p.d),
  }[e.key];

  if (jump) {
    e.preventDefault();
    focusCell(jump());
    return;
  }

  if (e.key === 'Enter' || e.key === ' ') {
    e.preventDefault();
    pick({ ...p, disabled: outOfRange(p) });
  }
}

/** 31 Jan + a month is 28/29 Feb, not 3 March. */
function clampToMonth({ y, m }, d) {
  return { y, m, d: Math.min(d, daysInMonth(y, m)) };
}

function step(n) {
  cursor.value = addMonths(cursor.value, n);
}

function setToday() {
  if (outOfRange(today)) return;
  pick({ ...today, disabled: false });
}

function clear() {
  emit('update:modelValue', '');
  pop.close();
  focusBox();
}

const DAY_BASE =
  'grid h-8 w-8 place-items-center rounded-md text-[12.5px] num transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-teal/50';
</script>

<template>
  <div :ref="(el) => (pop.trigger.value = el)" class="relative">
    <!-- `size` only bites where a caller turns `.field`'s w-full off — the P&L
         range is `!w-auto` — and 10 is the width of `dd-mm-yyyy`.

         min-h keeps the box at the 40px Chrome gave `input[type=date]` from its
         shadow DOM. `.field` on its own comes out at 38px, so without this every
         page holding a date would lose 2px per row and everything below it would
         move — the pixel comparison against the React build caught exactly that
         on P&L and Reports. -->
    <input
      :id="`${uid}-i`"
      size="10"
      v-bind="$attrs"
      v-model="text"
      type="text"
      inputmode="numeric"
      autocomplete="off"
      :placeholder="placeholder"
      :disabled="disabled"
      :aria-haspopup="'dialog'"
      :aria-expanded="pop.open.value"
      class="min-h-[40px] !pr-8"
      @change="commitTyped"
      @blur="commitTyped"
      @keydown.enter.prevent="commitTyped"
      @keydown.down.prevent="openCalendar"
    />

    <!-- Where Chrome drew its own calendar glyph. -->
    <button
      type="button"
      tabindex="-1"
      :disabled="disabled"
      aria-label="Choose a date"
      class="absolute right-[0.45rem] top-1/2 grid h-6 w-6 -translate-y-1/2 place-items-center rounded text-sub transition-colors hover:text-ink disabled:pointer-events-none"
      @click="pop.open.value ? pop.close() : openCalendar()"
    >
      <CalendarDays :size="14" :stroke-width="2.1" aria-hidden="true" />
    </button>

    <Teleport to="body">
      <div
        v-if="pop.open.value"
        :ref="(el) => (pop.panel.value = el)"
        role="dialog"
        aria-label="Choose a date"
        :style="pop.style.value"
        class="rise overflow-y-auto scroll-slim rounded-lg border hairline bg-card p-3 shadow-pop"
      >
        <div class="mb-2 flex items-center justify-between gap-2">
          <button
            type="button"
            aria-label="Previous month"
            class="grid h-7 w-7 place-items-center rounded-md text-sub transition-colors hover:bg-ink/[.05] hover:text-ink"
            @click="step(-1)"
          >
            <ChevronLeft :size="15" />
          </button>

          <span aria-live="polite" class="font-display text-[13px] font-semibold text-ink">{{ heading }}</span>

          <button
            type="button"
            aria-label="Next month"
            class="grid h-7 w-7 place-items-center rounded-md text-sub transition-colors hover:bg-ink/[.05] hover:text-ink"
            @click="step(1)"
          >
            <ChevronRight :size="15" />
          </button>
        </div>

        <div class="grid grid-cols-7 gap-0.5" aria-hidden="true">
          <span
            v-for="(w, i) in WEEKDAYS"
            :key="i"
            class="grid h-7 w-8 place-items-center text-[10.5px] font-semibold uppercase tracking-wide text-sub/70"
          >
            {{ w }}
          </span>
        </div>

        <div class="grid grid-cols-7 gap-0.5">
          <button
            v-for="cell in grid"
            :key="cell.key"
            :ref="(el) => (dayEls[cell.key] = el)"
            type="button"
            :tabindex="focusDay && cell.key === toISO(focusDay) ? 0 : -1"
            :disabled="cell.disabled"
            :aria-current="cell.isToday ? 'date' : undefined"
            :aria-pressed="cell.isSelected"
            :class="[
              DAY_BASE,
              cell.disabled
                ? 'cursor-not-allowed text-sub/30'
                : cell.isSelected
                  ? 'bg-teal font-semibold text-white'
                  : cell.isToday
                    ? 'text-teal-deep ring-1 ring-teal/45 hover:bg-teal-tint'
                    : cell.inMonth
                      ? 'text-ink hover:bg-ink/[.06]'
                      : 'text-sub/45 hover:bg-ink/[.04]',
            ]"
            @click="pick(cell)"
            @keydown="onGridKey($event, cell)"
          >
            {{ cell.d }}
          </button>
        </div>

        <div class="mt-2.5 flex items-center justify-between gap-2 border-t hairline pt-2.5">
          <button
            type="button"
            class="rounded-md px-2 py-1 text-[12px] font-medium text-teal-deep transition-colors hover:bg-teal-tint"
            @click="setToday"
          >
            Today
          </button>
          <button
            type="button"
            class="rounded-md px-2 py-1 text-[12px] text-sub transition-colors hover:bg-ink/[.05] hover:text-ink"
            @click="clear"
          >
            Clear
          </button>
        </div>
      </div>
    </Teleport>
  </div>
</template>
