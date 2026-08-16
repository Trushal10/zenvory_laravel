<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { motion, useInView, useReducedMotion } from 'motion-v';
import { CONTENT } from '../../lib/content';
import { inr } from '../../lib/money';
import LeakFigure from './LeakFigure.vue';

/* ------------------------------------------------------------------ *
 * THE LEAK METER
 * A waterfall of one month of a seller's money: what came in, what the
 * marketplace and the godown took out, what Zenvory clawed back, and
 * what is actually kept. Every bar position is derived from the numbers
 * in CONTENT.leak — nothing here is a hardcoded pixel.
 * ------------------------------------------------------------------ */

defineProps({
  // extra classes for the wrapper, as the React version's `className`
});

/* Motion budget — the SETTLE. Whole sequence lands inside ~1.6s. */
const LEAD_MS = 120; // beat before the first bar drops
const STEP_MS = 110; // gap between consecutive bars
const BAR_MS = 700; // one bar growing into place
const FIG_OFFSET = 110; // figure starts just after its bar starts
const LEADER_OFFSET = 430; // dotted bridge draws as the bar finishes
const EASE = [0.22, 1, 0.36, 1]; // matches ease-spring

/* Marks wear the mid steps (separation between roles); text wears the light
 * steps (contrast on ink). Checked for CVD separation, the normal-vision floor
 * and 3:1 contrast against the #0F1917 ground. */
const BAR_FILL = {
  gross: 'fill-teal-400',
  out: 'fill-loss-500',
  in: 'fill-gold-500',
  net: 'fill-teal-300',
};
const BAR_DOT = {
  gross: 'bg-teal-400',
  out: 'bg-loss-500',
  in: 'bg-gold-500',
  net: 'bg-teal-300',
};
const SVG_TEXT = {
  gross: 'fill-teal-200',
  out: 'fill-loss-300',
  in: 'fill-gold-300',
  net: 'fill-teal-100',
};
const HTML_TEXT = {
  gross: 'text-teal-200',
  out: 'text-loss-300',
  in: 'text-gold-300',
  net: 'text-teal-100',
};

const SIGN = { gross: '', out: '−', in: '+', net: '' };

const pad2 = (n) => String(n).padStart(2, '0');
const clamp = (n, lo, hi) => Math.max(lo, Math.min(hi, n));

const wrapRef = ref(null);
const chartRef = ref(null);
const reduce = useReducedMotion();
const inView = useInView(chartRef, { once: true, amount: 0.35 });
const uid = useId();

const width = ref(typeof window === 'undefined' ? 720 : clamp(window.innerWidth - 48, 288, 880));

let observer = null;

onMounted(() => {
  const node = wrapRef.value;
  if (!node || typeof ResizeObserver === 'undefined') return;

  observer = new ResizeObserver((entries) => {
    const next = entries[0]?.contentRect?.width;
    if (next) width.value = next;
  });
  observer.observe(node);
  width.value = node.getBoundingClientRect().width || width.value;
});

onBeforeUnmount(() => observer?.disconnect());

/* ---------------------------- geometry ---------------------------- */

/** Turn CONTENT.leak into a running waterfall. Totals stand on the baseline;
 *  steps float on whatever the running balance is. */
const bars = computed(() => {
  const leak = CONTENT.leak;
  const source = Array.isArray(leak?.rows) ? leak.rows : [];
  const steps = source.filter((row) => row && row.kind !== 'net');
  if (!steps.length) return [];

  const out = [];
  let running = 0;

  steps.forEach((row) => {
    const magnitude = Math.abs(Number(row.value) || 0);
    const isGross = row.kind === 'gross';
    const from = isGross ? 0 : running;
    const to = isGross ? magnitude : from + (row.kind === 'out' ? -magnitude : magnitude);
    running = to;
    out.push({ key: `${row.kind}-${row.label}`, label: row.label, kind: row.kind, magnitude, from, to });
  });

  /* The net may live in leak.net, or as a kind:'net' row, or be implied by the
   * running balance. All three land on the same figure. */
  const declared = leak?.net ?? source.find((row) => row?.kind === 'net');
  const netValue = declared ? Math.abs(Number(declared.value) || 0) : Math.abs(running);

  out.push({
    key: 'net',
    label: declared?.label ?? 'Net profit',
    kind: 'net',
    magnitude: netValue,
    from: 0,
    to: netValue,
  });

  return out;
});

const compact = computed(() => width.value < 560);

/** Lay the bars out inside a viewBox whose width tracks the measured container,
 *  so one user unit is one CSS pixel and no label is ever scaled below 11px. */
const geo = computed(() => {
  const list = bars.value;
  const vbW = clamp(Math.round(width.value), 288, 880);
  const isCompact = compact.value;

  const padX = isCompact ? 6 : 12;
  const plotTop = isCompact ? 14 : 34;
  const plotH = isCompact ? 176 : 236;
  const plotBottom = plotTop + plotH;
  const indexBaseline = plotBottom + (isCompact ? 24 : 26);
  const labelBaseline = plotBottom + 46;
  const vbH = isCompact ? indexBaseline + 16 : labelBaseline + 32;

  const plotW = vbW - padX * 2;
  const slot = plotW / list.length;
  const barW = Math.min(isCompact ? 34 : 54, slot * 0.56);

  const hi = Math.max(0, ...list.map((bar) => Math.max(bar.from, bar.to)));
  const lo = Math.min(0, ...list.map((bar) => Math.min(bar.from, bar.to)));
  const span = hi - lo || 1;
  const y = (value) => plotBottom - ((value - lo) / span) * plotH;

  /* A future row worth a few hundred rupees would otherwise render as a
   * hairline. Inert for the canonical figures. */
  const MIN_H = 4;

  const placed = list.map((bar, i) => {
    const yFrom = y(bar.from);
    const yTo = y(bar.to);
    const top = Math.min(yFrom, yTo);
    const bottom = Math.max(yFrom, yTo);
    const h = Math.max(bottom - top, MIN_H);
    const growsDown = bar.kind === 'out';

    return {
      ...bar,
      i,
      x: padX + slot * i + (slot - barW) / 2,
      w: barW,
      y: growsDown ? top : bottom - h,
      h,
      growsDown,
      slotCentre: padX + slot * i + slot / 2,
      /* Totals stand on the baseline: rounded cap, square foot. Floating steps
       * get a soft radius all round. */
      capped: bar.kind === 'gross' || bar.kind === 'net',
    };
  });

  const leaders = placed.slice(0, -1).map((bar, i) => ({
    key: `${bar.key}-leader`,
    y: y(bar.to),
    x1: bar.x + bar.w,
    x2: placed[i + 1].x,
    i,
  }));

  return { vbW, vbH, plotTop, plotBottom, indexBaseline, labelBaseline, barW, placed, leaders, y };
});

/* bars() already returns [] when CONTENT.leak has no rows, but the template
   then reads geo.placed[0].x for the baseline and netBar for the story — both
   of which throw on an empty chart and take the whole hero down with them.
   Nothing renders unless there is something to render. */
const ready = computed(() => geo.value.placed.length > 0);

/** Rounded cap, square foot for totals; soft rectangle for floating steps.
 *  Radius shrinks with the bar so short bars never turn into pills. */
function barPath({ x, y, w, h, capped }) {
  const r = capped ? Math.min(4, w / 2, h / 2) : Math.min(3, w / 2, h / 3);
  if (r <= 0.5) return `M${x} ${y}h${w}v${h}h${-w}Z`;

  if (capped) {
    return `M${x} ${y + r}a${r} ${r} 0 0 1 ${r} ${-r}h${w - r * 2}a${r} ${r} 0 0 1 ${r} ${r}v${h - r}h${-w}Z`;
  }

  return (
    `M${x} ${y + r}a${r} ${r} 0 0 1 ${r} ${-r}h${w - r * 2}a${r} ${r} 0 0 1 ${r} ${r}` +
    `v${h - r * 2}a${r} ${r} 0 0 1 ${-r} ${r}h${-(w - r * 2)}a${r} ${r} 0 0 1 ${-r} ${-r}Z`
  );
}

/** Two lines maximum, never truncated — overflow folds into line two. */
function wrapLabel(label, maxChars) {
  const words = String(label).split(/\s+/).filter(Boolean);
  const lines = [];
  let line = '';

  words.forEach((word) => {
    const next = line ? `${line} ${word}` : word;
    if (line && next.length > maxChars) {
      lines.push(line);
      line = word;
    } else {
      line = next;
    }
  });

  if (line) lines.push(line);
  if (lines.length > 2) {
    lines[1] = lines.slice(1).join(' ');
    lines.length = 2;
  }

  return lines;
}

const titleId = computed(() => `${uid}-title`);
const descId = computed(() => `${uid}-desc`);
const play = computed(() => (reduce.value ? true : inView.value));

const netBar = computed(() => geo.value.placed[geo.value.placed.length - 1]);

const story = computed(() => {
  const grossBar = bars.value[0];
  const recovered = bars.value.find((bar) => bar.kind === 'in');

  return (
    `Of ${inr(grossBar.magnitude)} in gross sales, ${inr(netBar.value.magnitude)} is actually kept ` +
    'after marketplace fees, product cost and packaging' +
    (recovered ? `, with ${inr(recovered.magnitude)} recovered through claims` : '') +
    '.'
  );
});

/* Motion helpers. Under reduced motion the first paint IS the finished chart:
 * no initial state, no transition, figures at final values. */
const settle = (i) =>
  reduce.value
    ? { initial: false, animate: { scaleY: 1, opacity: 1 }, transition: { duration: 0 } }
    : {
        initial: { scaleY: 0, opacity: 0 },
        animate: play.value ? { scaleY: 1, opacity: 1 } : { scaleY: 0, opacity: 0 },
        transition: { duration: BAR_MS / 1000, delay: (LEAD_MS + i * STEP_MS) / 1000, ease: EASE },
      };

const fade = (delayMs) =>
  reduce.value
    ? { initial: false, animate: { opacity: 1 }, transition: { duration: 0 } }
    : {
        initial: { opacity: 0 },
        animate: play.value ? { opacity: 1 } : { opacity: 0 },
        transition: { duration: 0.42, delay: delayMs / 1000, ease: EASE },
      };

const figureDelay = (i) => (reduce.value ? 0 : LEAD_MS + i * STEP_MS + FIG_OFFSET);

const amountY = (bar) => (bar.growsDown ? bar.y + bar.h + 19 : bar.y - (bar.kind === 'net' ? 13 : 11));

const LEGEND = [
  { kind: 'out', text: 'Money out' },
  { kind: 'in', text: 'Recovered by Zenvory' },
  { kind: 'net', text: 'Kept' },
];
</script>

<template>
  <div ref="wrapRef" class="w-full">
    <div v-if="ready" class="rounded-xl3 bg-inkSoft/70 p-4 ring-1 ring-teal-300/10 sm:p-6">
      <svg
        ref="chartRef"
        :viewBox="`0 0 ${geo.vbW} ${geo.vbH}`"
        preserveAspectRatio="xMidYMid meet"
        class="block h-auto w-full"
        role="img"
        :aria-labelledby="`${titleId} ${descId}`"
      >
        <title :id="titleId">Where one month of sales actually goes</title>
        <desc :id="descId">{{ story }}</desc>

        <!-- Baseline — solid hairline, one step off the ground -->
        <line
          :x1="geo.placed[0].x - 8"
          :y1="geo.plotBottom"
          :x2="netBar.x + geo.barW + 8"
          :y2="geo.plotBottom"
          class="stroke-teal-200/20"
          stroke-width="1"
          aria-hidden="true"
        />

        <!-- Dotted bridge between consecutive bars -->
        <motion.line
          v-for="leader in geo.leaders"
          :key="leader.key"
          :x1="leader.x1"
          :y1="leader.y"
          :x2="leader.x2"
          :y2="leader.y"
          class="stroke-teal-200/35"
          stroke-width="1"
          stroke-dasharray="2 4"
          stroke-linecap="round"
          aria-hidden="true"
          v-bind="fade(LEAD_MS + leader.i * STEP_MS + LEADER_OFFSET)"
        />

        <!-- Bars — out-steps grow downward from the running line, the rest grow
             up. transform-box keeps the origin on the bar. -->
        <motion.g
          v-for="bar in geo.placed"
          :key="bar.key"
          :class="`[transform-box:fill-box] ${bar.growsDown ? 'origin-top' : 'origin-bottom'}`"
          aria-hidden="true"
          v-bind="settle(bar.i)"
        >
          <path :d="barPath(bar)" :class="BAR_FILL[bar.kind]" />
          <rect
            v-if="bar.kind === 'net'"
            :x="bar.x"
            :y="bar.y"
            :width="bar.w"
            height="3"
            rx="1.5"
            class="fill-teal-100"
          />
        </motion.g>

        <!-- Mono index under every column — the ledger rail, laid flat -->
        <motion.text
          v-for="bar in geo.placed"
          :key="`${bar.key}-index`"
          :x="bar.slotCentre"
          :y="geo.indexBaseline"
          text-anchor="middle"
          class="fill-teal-200/45 font-mono text-[11px] tabular-nums"
          aria-hidden="true"
          v-bind="fade(LEAD_MS + bar.i * STEP_MS + FIG_OFFSET)"
        >
          {{ pad2(bar.i + 1) }}
        </motion.text>

        <!-- Wide only: amounts ride the bar ends, names sit under the rule.
             Each column owns its own vertical lane, so nothing collides. -->
        <motion.g
          v-for="bar in compact ? [] : geo.placed"
          :key="`${bar.key}-label`"
          aria-hidden="true"
          v-bind="fade(LEAD_MS + bar.i * STEP_MS + FIG_OFFSET)"
        >
          <LeakFigure
            as="text"
            :target="bar.magnitude"
            :sign="SIGN[bar.kind]"
            :active="play"
            :instant="reduce"
            :delay="figureDelay(bar.i)"
            :x="bar.slotCentre"
            :y="amountY(bar)"
            text-anchor="middle"
            :class="`${SVG_TEXT[bar.kind]} font-mono tabular-nums ${
              bar.kind === 'net' ? 'text-[18px] font-semibold' : 'text-[14px]'
            }`"
          />
          <text
            v-for="(line, li) in wrapLabel(bar.label, 13)"
            :key="line"
            :x="bar.slotCentre"
            :y="geo.labelBaseline + li * 15"
            text-anchor="middle"
            :class="`${bar.kind === 'net' ? 'fill-teal-100/90' : 'fill-teal-50/55'} text-[12.5px]`"
          >
            {{ line }}
          </text>
        </motion.g>
      </svg>

      <!-- Narrow: the figures move out of the chart and into a ledger, so nothing
           in the SVG is ever set below 11px. -->
      <ul v-if="compact" class="mt-5 border-t border-teal-200/10" aria-hidden="true">
        <li
          v-for="bar in geo.placed"
          :key="`${bar.key}-row`"
          class="flex items-baseline gap-3 border-b border-teal-200/10 py-2.5"
        >
          <span class="font-mono text-[11px] tabular-nums text-teal-200/40">{{ pad2(bar.i + 1) }}</span>
          <span :class="`inline-block h-2 w-2 shrink-0 -translate-y-px rounded-[2px] ${BAR_DOT[bar.kind]}`" />
          <span :class="`text-[13px] ${bar.kind === 'net' ? 'font-medium text-teal-50' : 'text-teal-50/70'}`">
            {{ bar.label }}
          </span>
          <LeakFigure
            :target="bar.magnitude"
            :sign="SIGN[bar.kind]"
            :active="play"
            :instant="reduce"
            :delay="figureDelay(bar.i)"
            :class="`ml-auto font-mono tabular-nums ${HTML_TEXT[bar.kind]} ${
              bar.kind === 'net' ? 'text-[15px] font-semibold' : 'text-[13px]'
            }`"
          />
        </li>
      </ul>

      <!-- Wide: a quiet key for the three semantic colours. -->
      <ul
        v-else
        class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-teal-200/10 pt-3"
        aria-hidden="true"
      >
        <li v-for="item in LEGEND" :key="item.kind" class="flex items-center gap-2">
          <span :class="`inline-block h-2 w-2 rounded-[2px] ${BAR_DOT[item.kind]}`" />
          <span class="text-[11px] text-teal-50/45">{{ item.text }}</span>
        </li>
      </ul>
    </div>

    <!-- Screen-reader and crawler copy of the chart data.
         The wrapper carries sr-only, not the table: `clip` on a <table> does not
         contain its intrinsic layout, so the hidden table was widening document
         scrollWidth and giving the page a horizontal scrollbar. A block wrapper
         clips it properly. -->
    <div v-if="ready" class="sr-only">
      <table>
        <caption>{{ story }}</caption>
        <thead>
          <tr>
            <th scope="col">Line</th>
            <th scope="col">Amount</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="bar in bars" :key="`${bar.key}-sr`">
            <th scope="row">{{ bar.label }}</th>
            <td>{{ SIGN[bar.kind] }}{{ inr(bar.magnitude) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
