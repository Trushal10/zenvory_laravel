<script setup>
import { computed } from 'vue';

const props = defineProps({
  tone: { type: String, default: 'card' },
  hover: { type: Boolean, default: false },
});

const TONES = {
  card: 'border-ink/10 bg-card text-ink shadow-hair',
  paper: 'border-ink/10 bg-paper text-ink shadow-hair',
  tint: 'border-teal-500/15 bg-teal-50 text-ink shadow-hair',
  ink: 'on-ink border-paper/15 bg-inkSoft text-paper',
};

const classes = computed(() => [
  'rounded-xl2 border',
  TONES[props.tone] || TONES.card,
  props.hover
    ? 'transition duration-300 ease-spring hover:-translate-y-0.5 hover:shadow-lift focus-within:-translate-y-0.5 focus-within:shadow-lift'
    : '',
]);
</script>

<template>
  <div :class="classes"><slot /></div>
</template>
