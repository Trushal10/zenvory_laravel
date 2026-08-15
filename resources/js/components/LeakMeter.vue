<script setup>
import { computed } from 'vue';
import { inr } from '../lib/format';

/**
 * The Leak Meter — Zenvory's signature element. Port of LeakMeter.jsx.
 *
 * One horizontal strip that shows where the money in a period went:
 * gross sales shrink through fees, product cost, and packaging; claim
 * recoveries flow back; what's left is net profit. Widths are proportional,
 * each segment fills in sequence on load (.fill-x with a staggered
 * animation-delay, defined in styles.css).
 */
const props = defineProps({
  waterfall: { type: Array, default: () => [] },
});

const gross = computed(() => Math.max(1, props.waterfall[0]?.value ?? 0));

const segs = computed(() => {
  const w = props.waterfall;
  if (!w?.length) return [];

  const leaks = w.filter((x) => !x.net && x.value < 0);
  const gains = w.filter((x) => !x.net && x.value > 0 && x !== w[0]);
  const net = w.find((x) => x.net);
  if (!net) return [];

  return [
    ...leaks.map((l, i) => ({ ...l, color: ['bg-loss/85', 'bg-loss/65', 'bg-loss/45'][i % 3] })),
    ...gains.map((g) => ({ ...g, color: 'bg-gold/80' })),
    { label: net.label, value: net.value, color: net.value >= 0 ? 'bg-teal' : 'bg-loss', net: true },
  ];
});

const widthOf = (s) => `${Math.max(2.5, (Math.abs(s.value) / gross.value) * 100)}%`;
</script>

<template>
  <div v-if="segs.length">
    <div class="flex items-baseline justify-between mb-2.5">
      <span class="stub">Where the money went</span>
      <span class="text-[12.5px] text-sub">
        Gross <span class="num font-medium text-ink">{{ inr(waterfall[0].value) }}</span>
      </span>
    </div>

    <div class="flex h-9 w-full rounded-lg overflow-hidden border hairline bg-ink/[.04]">
      <div
        v-for="(s, i) in segs"
        :key="s.label"
        :class="['fill-x relative group', s.color, s.net ? '' : 'border-r border-paper/60']"
        :style="{ width: widthOf(s), animationDelay: `${i * 0.12}s` }"
        :title="`${s.label}: ${inr(s.value)}`"
      >
        <div class="absolute inset-x-0 -bottom-0.5 opacity-0 group-hover:opacity-100 transition pointer-events-none">
          <div class="mx-auto h-1 w-1 rounded-full bg-ink" />
        </div>
      </div>
    </div>

    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1.5">
      <span v-for="s in segs" :key="s.label" class="inline-flex items-center gap-1.5 text-[12.5px]">
        <i :class="['inline-block h-2.5 w-2.5 rounded-[3px]', s.color]" />
        <span class="text-sub">{{ s.label }}</span>
        <span :class="['num font-semibold', s.value < 0 ? 'text-loss' : 'text-ink']">{{ inr(s.value) }}</span>
      </span>
    </div>
  </div>
</template>
