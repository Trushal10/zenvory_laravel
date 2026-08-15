<script setup>
import { computed } from 'vue';
import Container from './Container.vue';

/**
 * Recto/verso banding. Sections alternate between warm paper and deep ink
 * grounds, like turning pages. Ink sections add `.on-ink`, which flips the
 * hairline / rail / grain / focus-ring variables defined in styles.css.
 */
const props = defineProps({
  id: { type: String, default: undefined },
  tone: { type: String, default: 'paper' },
});

const TONES = {
  paper: 'bg-paper text-ink border-t border-ink/10',
  tint: 'bg-teal-50 text-ink border-t border-ink/10',
  ink: 'on-ink grain bg-ink text-paper',
};

const classes = computed(() => `relative scroll-mt-24 py-20 sm:py-28 lg:py-32 ${TONES[props.tone] || TONES.paper}`);
</script>

<template>
  <section :id="id" :class="classes">
    <Container><slot /></Container>
  </section>
</template>
