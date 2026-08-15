<script setup>
import { computed, onMounted, ref } from 'vue';
import { useElementSize } from '@vueuse/core';
import {
  autoDomain, clampLabel, clearLabelCache, inheritedFont, labelSize, monotonePath, niceTicks,
  preserveEndTicks,
} from '../../lib/chart';
import { dt, inr } from '../../lib/format';

/**
 * Daily settlement vs profit — the dashboard's trend chart.
 *
 * A like-for-like redraw of the Recharts <AreaChart> it replaces. Every number
 * below came off a Recharts prop or default:
 *
 *   margin       {5,5,5,5}      AreaChart's default
 *   YAxis width  40             set explicitly on the original
 *   XAxis height 30             CartesianAxis default
 *   tickCount    5              YAxis default, fed to the nice-tick algorithm
 *   point scale  first/last point sit on the plot edges, as scalePoint does
 *                for a category axis in an area chart
 *   minTickGap   28             set explicitly on the original
 *
 * Colours, stroke widths and the two gradients are the literal values the
 * <Area>, <CartesianGrid> and <ReferenceLine> elements carried.
 */
const props = defineProps({
  data: { type: Array, default: () => [] },
});

const wrap = ref(null);
const { width, height } = useElementSize(wrap);

const M = { top: 5, right: 5, bottom: 5, left: 5 };
const Y_WIDTH = 40;
const X_HEIGHT = 30;

const plot = computed(() => {
  const left = M.left + Y_WIDTH;
  const right = Math.max(left + 1, width.value - M.right);
  const top = M.top;
  const bottom = Math.max(top + 1, height.value - M.bottom - X_HEIGHT);

  return { left, right, top, bottom, w: right - left, h: bottom - top };
});

/* The Y axis is scaled to both series together, exactly as Recharts does when
   two <Area>s share one axis. */
const yAxis = computed(() => {
  const values = props.data.flatMap((d) => [d.settlement, d.profit]);
  const { ticks, min, max } = niceTicks(autoDomain(values), 5, true);

  return { ticks, min, max };
});

const yScale = (v) => {
  const { min, max } = yAxis.value;
  const span = max - min || 1;

  return plot.value.bottom - ((v - min) / span) * plot.value.h;
};

/** scalePoint: n points spread across the full plot width, endpoints included. */
const xScale = (i) => {
  const n = props.data.length;
  if (n <= 1) return plot.value.left;

  return plot.value.left + (i * plot.value.w) / (n - 1);
};

const seriesPath = (key) =>
  monotonePath(props.data.map((d, i) => ({ x: xScale(i), y: yScale(d[key]) })));

/** The filled band: the line, then back along the axis baseline. */
const areaPath = (key) => {
  const line = seriesPath(key);
  if (!line) return '';

  const base = yScale(Math.max(yAxis.value.min, 0) === 0 ? 0 : yAxis.value.min);
  const lastX = xScale(props.data.length - 1);
  const firstX = xScale(0);

  return `${line}L${lastX},${base}L${firstX},${base}Z`;
};

/* The font the axis MEASURES in — the container's inherited body face, not the
   11px the labels are drawn at. See labelSize() for why the two differ.
   Re-read once the web fonts have loaded: measuring "15 Aug" in the fallback
   face and then drawing it in Instrument Sans would thin the labels for the
   wrong width on a cold cache. */
const measureFont = ref('14.5px system-ui, sans-serif');
const fontsReady = ref(0);

onMounted(() => {
  measureFont.value = inheritedFont(wrap.value);

  document.fonts?.ready.then(() => {
    clearLabelCache();
    measureFont.value = inheritedFont(wrap.value);
    fontsReady.value += 1; // the font string may be unchanged; force a recompute
  });
});

/* X labels are thinned to honour minTickGap, the way Recharts drops labels that
   would collide rather than rotating or truncating them. */
const xTicks = computed(() => {
  const n = props.data.length;
  if (!n) return [];

  fontsReady.value; // re-thin the labels when the real font arrives
  const labels = props.data.map((d) => String(dt(d.date)));

  return preserveEndTicks(
    labels,
    xScale,
    // Bounds are the SVG's own edges, which is the viewBox Recharts tests
    // visibility against — not the plot rectangle. Using the plot's left edge
    // drops the very first label, which the original keeps.
    { left: 0, right: width.value || plot.value.right },
    28,
    measureFont.value,
  ).map(({ i, x }) => ({ i, x, label: labels[i] }));
});

const yLabel = (v) => (Math.abs(v) >= 1000 ? `${Math.round(v / 1000)}k` : v);

/** The label's y, pulled in so the topmost figure is never sliced by the edge. */
const yLabelAt = (v) =>
  clampLabel(yScale(v), labelSize(yLabel(v), measureFont.value).h / 2, 0, height.value || plot.value.bottom);

/* ---- hover ---- */
const hover = ref(null);

function onMove(e) {
  const n = props.data.length;
  if (!n) return;

  const box = wrap.value.getBoundingClientRect();
  const x = e.clientX - box.left;
  const step = n > 1 ? plot.value.w / (n - 1) : plot.value.w;
  const i = Math.max(0, Math.min(n - 1, Math.round((x - plot.value.left) / (step || 1))));

  hover.value = { i, x: xScale(i) };
}

const tip = computed(() => {
  if (!hover.value) return null;
  const row = props.data[hover.value.i];
  if (!row) return null;

  // Recharts offsets its tooltip from the cursor and flips it before the right
  // edge so it never leaves the chart.
  const flip = hover.value.x > plot.value.left + plot.value.w * 0.6;

  return {
    row,
    left: flip ? undefined : `${hover.value.x + 12}px`,
    right: flip ? `${width.value - hover.value.x + 12}px` : undefined,
  };
});
</script>

<template>
  <div ref="wrap" class="relative h-full w-full" @mousemove="onMove" @mouseleave="hover = null">
    <svg :width="width" :height="height" class="block">
      <defs>
        <linearGradient id="gSet" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="rgb(62 92 118)" stop-opacity="0.25" />
          <stop offset="100%" stop-color="rgb(62 92 118)" stop-opacity="0" />
        </linearGradient>
        <linearGradient id="gProf" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="rgb(14 107 99)" stop-opacity="0.3" />
          <stop offset="100%" stop-color="rgb(14 107 99)" stop-opacity="0" />
        </linearGradient>
      </defs>

      <!-- CartesianGrid vertical={false} -->
      <line
        v-for="t in yAxis.ticks"
        :key="`g${t}`"
        :x1="plot.left"
        :x2="plot.right"
        :y1="yScale(t)"
        :y2="yScale(t)"
        stroke="rgb(22 33 31 / 0.07)"
      />

      <!-- YAxis: tickLine and axisLine both off. dy="0.355em" on the alphabetic
           baseline is exactly what Recharts emits for a vertically centred tick
           label; `dominant-baseline: middle` centres on the x-height instead and
           sits about a pixel high. -->
      <text
        v-for="t in yAxis.ticks"
        :key="`y${t}`"
        :x="plot.left - 5"
        :y="yLabelAt(t)"
        dy="0.355em"
        text-anchor="end"
        font-size="11"
        fill="rgb(var(--sub))"
      >
        {{ yLabel(t) }}
      </text>

      <!-- ReferenceLine y={0} -->
      <line
        :x1="plot.left"
        :x2="plot.right"
        :y1="yScale(0)"
        :y2="yScale(0)"
        stroke="rgb(22 33 31 / 0.18)"
      />

      <path :d="areaPath('settlement')" fill="url(#gSet)" />
      <path :d="seriesPath('settlement')" fill="none" stroke="rgb(62 92 118)" stroke-width="1.8" />

      <path :d="areaPath('profit')" fill="url(#gProf)" />
      <path :d="seriesPath('profit')" fill="none" stroke="rgb(14 107 99)" stroke-width="2.2" />

      <!-- XAxis: tickLine and axisLine both off -->
      <text
        v-for="t in xTicks"
        :key="`x${t.i}`"
        :x="t.x"
        :y="plot.bottom + 15"
        text-anchor="middle"
        font-size="11"
        fill="rgb(var(--sub))"
      >
        {{ t.label }}
      </text>

      <!-- the tooltip cursor Recharts draws on an area chart -->
      <template v-if="hover">
        <line :x1="hover.x" :x2="hover.x" :y1="plot.top" :y2="plot.bottom" stroke="#ccc" />
        <circle :cx="hover.x" :cy="yScale(data[hover.i].settlement)" r="3.5" fill="rgb(62 92 118)" />
        <circle :cx="hover.x" :cy="yScale(data[hover.i].profit)" r="3.5" fill="rgb(14 107 99)" />
      </template>
    </svg>

    <!-- <TrendTip/> — the custom Tooltip content from the React build, unchanged -->
    <div
      v-if="tip"
      class="card shadow-pop px-3 py-2 text-[12.5px] pointer-events-none absolute top-2 z-10"
      :style="{ left: tip.left, right: tip.right }"
    >
      <p class="text-sub mb-1">{{ dt(tip.row.date) }}</p>
      <p class="flex justify-between gap-4">
        <span class="capitalize text-sub">settlement</span>
        <span class="num font-semibold" style="color: rgb(62 92 118)">{{ inr(tip.row.settlement) }}</span>
      </p>
      <p class="flex justify-between gap-4">
        <span class="capitalize text-sub">profit</span>
        <span class="num font-semibold" style="color: rgb(14 107 99)">{{ inr(tip.row.profit) }}</span>
      </p>
    </div>
  </div>
</template>
