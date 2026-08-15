<script setup>
import { computed } from 'vue';

const props = defineProps({
  tone: { type: String, default: 'mute' },
});

const TONES = {
  good: 'bg-teal/12 text-teal-deep',
  bad: 'bg-loss/12 text-loss',
  warn: 'bg-gold/15 text-gold',
  info: 'bg-info/12 text-info',
  mute: 'bg-ink/[.07] text-sub',
};

const classes = computed(
  () => `inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[12px] font-medium ${TONES[props.tone]}`,
);
</script>

<template>
  <span :class="classes"><slot /></span>
</template>
