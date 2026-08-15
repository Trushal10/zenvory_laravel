<script setup>
import { computed } from 'vue';
import { motion, useReducedMotion } from 'motion-v';

/**
 * Scroll-in reveal. A direct port of the React <Reveal>: same 0.6 s duration,
 * same [0.22, 1, 0.36, 1] easing, same once-only viewport with a -80px margin,
 * and the same complete opt-out under prefers-reduced-motion — where it renders
 * the bare tag with no animation attached at all.
 */
const props = defineProps({
  delay: { type: Number, default: 0 },
  y: { type: Number, default: 16 },
  as: { type: String, default: 'div' },
});

const reduceMotion = useReducedMotion();

const initial = computed(() => ({ opacity: 0, y: props.y }));
const whileInView = computed(() => ({ opacity: 1, y: 0 }));
const transition = computed(() => ({ duration: 0.6, delay: props.delay, ease: [0.22, 1, 0.36, 1] }));
</script>

<template>
  <component :is="as" v-if="reduceMotion">
    <slot />
  </component>

  <motion.div
    v-else
    :as="as"
    :initial="initial"
    :while-in-view="whileInView"
    :in-view-options="{ once: true, margin: '-80px' }"
    :transition="transition"
  >
    <slot />
  </motion.div>
</template>
