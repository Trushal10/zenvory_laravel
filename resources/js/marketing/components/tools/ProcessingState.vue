<script setup>
/**
 * Zenvory — shipping label cropper: THE PROGRESS PANEL.
 *
 * Cutting a 50-page sheet takes long enough that silence reads as a hang. This
 * panel answers the three questions a seller actually has while they wait: what
 * is happening, how far in are we, and which file is it on.
 *
 * The work itself yields to the event loop between pages (see `yieldToEventLoop`
 * in the engine), which is what lets this bar paint at all — a tight loop over
 * 50 pages would freeze the tab and show one jump from 0 to 100.
 *
 * Numerals are mono with tabular figures, like every other figure on the site,
 * so the counters do not jitter as they tick. `role="status"` announces the step
 * and the file to a screen reader; the percentage is deliberately left out of
 * the live region, because announcing every tick is unusable.
 */
import { computed } from 'vue';
import { motion, useReducedMotion } from 'motion-v';
import { Loader2 } from 'lucide-vue-next';

const props = defineProps({
  step: { type: String, default: 'reading' },
  stage: { type: String, default: '' },
  title: { type: String, default: '' },
  message: { type: String, default: '' },
  fileName: { type: String, default: '' },
  fileIndex: { type: Number, default: undefined },
  fileCount: { type: Number, default: undefined },
  pageIndex: { type: Number, default: undefined },
  pageCount: { type: Number, default: undefined },
  value: { type: Number, default: undefined },
  done: { type: Number, default: undefined },
  total: { type: Number, default: undefined },
  indeterminate: { type: Boolean, default: false },
  showTrail: { type: Boolean, default: true },
});

const emit = defineEmits(['cancel']);

const reduce = useReducedMotion();

const pad2 = (n) => String(Math.max(0, Math.round(Number(n) || 0))).padStart(2, '0');

/**
 * The pipeline, in the order it runs. `id` is what the page passes as `step`;
 * the copy is the default and can be overridden per render with `message`.
 * (Module-local rather than exported: `<script setup>` has no export slot, and
 * nothing outside this panel reads it.)
 */
const PROCESS_STEPS = Object.freeze({
  reading: { id: 'reading', title: 'Opening the file', detail: 'Reading it here in your browser.' },
  rendering: { id: 'rendering', title: 'Drawing the pages', detail: 'Rendering each page so it can be checked on screen.' },
  detecting: { id: 'detecting', title: 'Finding the labels', detail: 'Looking for the label boxes on each page.' },
  cropping: { id: 'cropping', title: 'Cutting the labels', detail: 'Cropping each label from the original file, without re-rendering it.' },
  zipping: { id: 'zipping', title: 'Packing the ZIP', detail: 'Putting every label into one download.' },
});

/** Trail order. A step not in this list still renders its own title. */
const TRAIL = ['reading', 'rendering', 'detecting', 'cropping', 'zipping'];

/**
 * Names the pipeline goes by elsewhere in the feature, mapped onto the steps
 * above. The page thinks in statuses ('loading', 'processing'); this panel
 * thinks in steps, and one of them has to translate.
 */
const STEP_ALIASES = { loading: 'reading', opening: 'reading', processing: 'cropping', packing: 'zipping' };

/** Resolve a step from whatever the caller named it. Free text is a headline, not a key. */
function resolveStep(...names) {
  for (const name of names) {
    if (typeof name !== 'string' || name === '') continue;
    const id = PROCESS_STEPS[name] ? name : STEP_ALIASES[name];
    if (id && PROCESS_STEPS[id]) return PROCESS_STEPS[id];
  }

  return null;
}

const clamp01 = (n) => Math.min(Math.max(Number(n) || 0, 0), 1);

const known = computed(() => resolveStep(props.step, props.stage));
const written = computed(() => (typeof props.step === 'string' && !resolveStep(props.step) ? props.step : ''));

const headline = computed(() => props.title || written.value || known.value?.title || 'Working on it');
const detail = computed(() => props.message || known.value?.detail || '');

/**
 * Overall progress, preferring what the caller measured and falling back to
 * counting: an explicit fraction, then units done out of a total, then files and
 * pages. Null means genuinely unknown — an indeterminate bar is more honest than
 * a made-up number.
 */
const fraction = computed(() => {
  if (Number.isFinite(props.value)) return clamp01(props.value);

  const units = Number(props.total);
  if (Number.isFinite(units) && units > 0) return clamp01((Number(props.done) || 0) / units);

  const files = Number(props.fileCount);
  if (!Number.isFinite(files) || files <= 0) return null;

  const pages = Number(props.pageCount);
  const withinFile = Number.isFinite(pages) && pages > 0 ? clamp01((Number(props.pageIndex) || 0) / pages) : 0;

  return clamp01(((Number(props.fileIndex) || 0) + withinFile) / files);
});

const unknown = computed(() => props.indeterminate || fraction.value === null);
const percent = computed(() => (unknown.value ? null : Math.round(fraction.value * 100)));

const hasFiles = computed(() => Number.isFinite(Number(props.fileCount)) && Number(props.fileCount) > 0);
const hasPages = computed(() => Number.isFinite(Number(props.pageCount)) && Number(props.pageCount) > 0);
const currentStepIndex = computed(() => (known.value ? TRAIL.indexOf(known.value.id) : -1));
</script>

<template>
  <div class="w-full rounded-xl2 border border-ink/10 bg-card p-5 shadow-hair sm:p-6">
    <div class="flex items-start gap-3.5">
      <Loader2
        :size="22"
        :stroke-width="1.75"
        aria-hidden="true"
        :class="['mt-0.5 shrink-0 text-teal-500', reduce ? '' : 'animate-spin']"
      />

      <div class="min-w-0 flex-1">
        <div role="status" aria-live="polite" class="min-w-0">
          <p class="font-display text-h3 font-semibold text-ink">{{ headline }}</p>
          <p v-if="detail" class="mt-1 text-[0.875rem] leading-relaxed text-sub">{{ detail }}</p>
          <p v-if="fileName" class="mt-2 truncate text-[0.8125rem] text-sub" :title="fileName">
            <span class="font-mono uppercase tracking-[0.14em]">File</span>
            <span class="text-ink"> {{ fileName }}</span>
          </p>
        </div>
      </div>

      <button
        type="button"
        class="shrink-0 rounded-full border border-ink/15 bg-card px-3.5 py-1.5 text-[0.8125rem] font-medium text-ink shadow-hair transition duration-200 ease-spring hover:border-ink/30 hover:shadow-lift"
        @click="emit('cancel')"
      >
        Stop
      </button>
    </div>

    <div
      role="progressbar"
      aria-label="Overall progress"
      :aria-valuemin="0"
      :aria-valuemax="100"
      :aria-busy="unknown ? true : undefined"
      :aria-valuenow="unknown ? undefined : percent"
      class="relative mt-5 h-2 w-full overflow-hidden rounded-full bg-ink/10"
    >
      <template v-if="unknown">
        <span v-if="reduce" aria-hidden="true" class="block h-full w-full bg-teal-500/35" />
        <motion.span
          v-else
          aria-hidden="true"
          class="block h-full w-2/5 rounded-full bg-teal-500"
          :initial="{ x: '-100%' }"
          :animate="{ x: '250%' }"
          :transition="{ duration: 1.4, repeat: Infinity, ease: 'linear' }"
        />
      </template>
      <span
        v-else
        aria-hidden="true"
        :class="['block h-full rounded-full bg-teal-500', reduce ? '' : 'transition-[width] duration-300 ease-spring']"
        :style="{ width: `${percent}%` }"
      />
    </div>

    <dl class="mt-4 flex flex-wrap items-baseline gap-x-6 gap-y-2 font-mono text-[0.8125rem] tabular-nums">
      <div v-if="hasFiles" class="flex items-baseline gap-2">
        <dt class="text-[11px] uppercase tracking-[0.14em] text-sub">File</dt>
        <!-- The separator is inside the span (" / "), so nothing may add another. -->
        <dd class="text-ink"
          >{{ pad2(Math.min(Number(fileIndex) + 1 || 1, Number(fileCount)))
          }}<span class="text-sub"> / {{ pad2(fileCount) }}</span></dd
        >
      </div>

      <div v-if="hasPages" class="flex items-baseline gap-2">
        <dt class="text-[11px] uppercase tracking-[0.14em] text-sub">Page</dt>
        <dd class="text-ink"
          >{{ pad2(Math.min(Number(pageIndex) + 1 || 1, Number(pageCount)))
          }}<span class="text-sub"> / {{ pad2(pageCount) }}</span></dd
        >
      </div>

      <div class="flex items-baseline gap-2">
        <dt class="text-[11px] uppercase tracking-[0.14em] text-sub">Done</dt>
        <dd class="text-ink">{{ unknown ? '—' : `${pad2(percent)}%` }}</dd>
      </div>
    </dl>

    <ol
      v-if="showTrail && currentStepIndex >= 0"
      class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-ink/10 pt-4"
    >
      <li v-for="(id, i) in TRAIL" :key="id" class="flex items-center gap-2">
        <span
          aria-hidden="true"
          :class="[
            'h-1.5 w-1.5 shrink-0 rounded-full',
            i === currentStepIndex ? 'bg-teal-500' : i < currentStepIndex ? 'bg-teal-500/45' : 'bg-ink/20',
          ]"
        />
        <span
          :class="[
            'font-mono text-[11px] uppercase leading-none tracking-[0.14em]',
            i === currentStepIndex ? 'text-ink' : 'text-sub',
          ]"
        >
          {{ PROCESS_STEPS[id].title }}
        </span>
        <span v-if="i === currentStepIndex" class="sr-only">— current step</span>
      </li>
    </ol>
  </div>
</template>
