<script setup>
import { computed, onMounted, ref } from 'vue';
import { useElementSize } from '@vueuse/core';
import {
  autoDomain, clampLabel, clearLabelCache, inheritedFont, labelSize, niceTicks, preserveEndTicks,
} from '../../lib/chart';
import { dt, inr } from '../../lib/format';

/**
 * Profit by day — the P&L page's bar chart.
 *
 * A like-for-like redraw of the Recharts <ComposedChart> it replaces, with the
 * same numbers the original's props and defaults produced:
 *
 *   margin        {4,4,0,4}   set explicitly on the original
 *   YAxis width   70          set explicitly
 *   XAxis height  30          CartesianAxis default
 *   band scale    bandWidth = plotWidth / n, 10% category gap (Recharts'
 *                 barCategoryGap default), bar capped at maxBarSize 18
 *   radius        [3,3,0,0]   rounded on the baseline side only
 *   fill          teal above zero, madder below, both at 0.85 opacity
 */
const props = defineProps({
  data: { type: Array, default: () => [] },
});

const wrap = ref(null);
const { width, height } = useElementSize(wrap);

const M = { top: 4, right: 4, bottom: 0, left: 4 };
const Y_WIDTH = 70;
const X_HEIGHT = 30;
const MAX_BAR = 18;

const plot = computed(() => {
  const left = M.left + Y_WIDTH;
  const right = Math.max(left + 1, width.value - M.right);
  const top = M.top;
  const bottom = Math.max(top + 1, height.value - M.bottom - X_HEIGHT);

  return { left, right, top, bottom, w: right - left, h: bottom - top };
});

const yAxis = computed(() => {
  const { ticks, min, max } = niceTicks(autoDomain(props.data.map((d) => d.profit)), 5, true);

  return { ticks, min, max };
});

const yScale = (v) => {
  const { min, max } = yAxis.value;
  const span = max - min || 1;

  return plot.value.bottom - ((v - min) / span) * plot.value.h;
};

const band = computed(() => (props.data.length ? plot.value.w / props.data.length : plot.value.w));

/**
 * Recharts' default barCategoryGap is "10%" and it is inset on BOTH sides of the
 * band, so a single-series bar occupies 80% of the band — not 90%. At desktop
 * width the maxBarSize cap hides the difference; at 390px the band is under 8px
 * and the bar comes out visibly fat.
 */
const barWidth = computed(() => Math.min(MAX_BAR, band.value * 0.8));

/**
 * One rounded rect per day. Recharts draws a negative bar downward from the
 * zero line and keeps the radius array as given, so the rounded corners stay on
 * the baseline side; the radius is clamped so a short bar never turns into a
 * lozenge.
 */
const bars = computed(() =>
  props.data.map((d, i) => {
    const zero = yScale(0);
    const v = yScale(d.profit);
    const x = plot.value.left + i * band.value + (band.value - barWidth.value) / 2;
    const y = Math.min(zero, v);
    const h = Math.max(0, Math.abs(v - zero));
    const w = barWidth.value;
    const r = Math.min(3, w / 2, h);

    // top-left + top-right rounded, square feet — radius [3,3,0,0]
    const path = h <= 0
      ? ''
      : `M${x},${y + r}a${r},${r} 0 0 1 ${r},${-r}h${w - r * 2}a${r},${r} 0 0 1 ${r},${r}v${h - r}h${-w}Z`;

    return { key: d.date, path, fill: d.profit >= 0 ? 'rgb(var(--teal))' : 'rgb(var(--loss))', i };
  }),
);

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

const bandCentre = (i) => plot.value.left + i * band.value + band.value / 2;

const xTicks = computed(() => {
  fontsReady.value; // re-thin the labels when the real font arrives
  const labels = props.data.map((d) => String(dt(d.date)));

  return preserveEndTicks(
    labels,
    bandCentre,
    // Bounds are the SVG's own edges, which is the viewBox Recharts tests
    // visibility against — not the plot rectangle. Using the plot's left edge
    // drops the very first label, which the original keeps.
    { left: 0, right: width.value || plot.value.right },
    28,
    measureFont.value,
  ).map(({ i, x }) => ({ i, x, label: labels[i] }));
});

/** The label's y, pulled in so the topmost figure is never sliced by the edge. */
const yLabelAt = (v) =>
  clampLabel(yScale(v), labelSize(inr(v), measureFont.value).h / 2, 0, height.value || plot.value.bottom);

/* ---- hover ---- */
const hover = ref(null);

function onMove(e) {
  const n = props.data.length;
  if (!n) return;

  const box = wrap.value.getBoundingClientRect();
  const x = e.clientX - box.left;
  const i = Math.max(0, Math.min(n - 1, Math.floor((x - plot.value.left) / (band.value || 1))));

  hover.value = { i, x: plot.value.left + i * band.value + band.value / 2 };
}

const tip = computed(() => {
  if (!hover.value) return null;
  const row = props.data[hover.value.i];
  if (!row) return null;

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
        fill="currentColor"
      >
        {{ inr(t) }}
      </text>

      <!-- the hover band Recharts paints behind a bar -->
      <rect
        v-if="hover"
        :x="plot.left + hover.i * band"
        :y="plot.top"
        :width="band"
        :height="plot.h"
        fill="rgb(var(--ink) / 0.04)"
      />

      <!-- ReferenceLine y={0} -->
      <line
        :x1="plot.left"
        :x2="plot.right"
        :y1="yScale(0)"
        :y2="yScale(0)"
        stroke="rgb(var(--line) / .4)"
      />

      <path v-for="b in bars" :key="b.key" :d="b.path" :fill="b.fill" fill-opacity="0.85" />

      <!-- XAxis: tickLine and axisLine both off -->
      <text
        v-for="t in xTicks"
        :key="`x${t.i}`"
        :x="t.x"
        :y="plot.bottom + 15"
        text-anchor="middle"
        font-size="11"
        fill="currentColor"
      >
        {{ t.label }}
      </text>
    </svg>

    <!-- Tooltip: formatter -> [inr(v), 'Profit'], labelFormatter -> dt, and the
         contentStyle the original passed. -->
    <div
      v-if="tip"
      class="pointer-events-none absolute top-2 z-10 bg-card px-2.5 py-2"
      :style="{
        borderRadius: '10px',
        border: '1px solid rgb(var(--line) / 0.25)',
        fontSize: '12.5px',
        left: tip.left,
        right: tip.right,
      }"
    >
      <p class="mb-1">{{ dt(tip.row.date) }}</p>
      <p class="num">Profit : {{ inr(tip.row.profit) }}</p>
    </div>
  </div>
</template>
