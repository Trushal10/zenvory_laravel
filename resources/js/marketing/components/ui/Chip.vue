<script setup>
import { computed } from 'vue';

/** The product's own "EST" marker, reused as a recurring motif. */
const props = defineProps({
  tone: { type: String, default: 'mute' },
});

const TONES = {
  teal: 'border-teal-500/25 bg-teal-50 text-teal-700',
  gold: 'border-gold-500/30 bg-gold-100 text-gold-700',
  loss: 'border-loss-500/25 bg-loss-100 text-loss-700',
  mute: 'border-ink/15 bg-ink/[0.035] text-sub',
};

const classes = computed(() => [
  'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1',
  'font-mono text-[11px] uppercase leading-none tracking-[0.14em] tabular-nums',
  TONES[props.tone] || TONES.mute,
]);
</script>

<template>
  <span :class="classes"><slot /></span>
</template>
