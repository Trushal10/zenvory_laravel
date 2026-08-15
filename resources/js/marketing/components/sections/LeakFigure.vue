<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { inr } from '../../lib/money';
import { useCountUp } from '../../composables/useCountUp';

/**
 * One settling amount inside the leak meter. It owns its own count-up so the
 * composable is called once per figure rather than inside a loop — the same
 * reason the React version split <Figure> out of <LeakMeter>.
 *
 * `as` is 'text' for the SVG labels and 'span' for the narrow-screen ledger.
 */
const props = defineProps({
  target: { type: Number, required: true },
  sign: { type: String, default: '' },
  active: { type: Boolean, default: false },
  delay: { type: Number, default: 0 },
  instant: { type: Boolean, default: false },
  as: { type: String, default: 'span' },
});

const COUNT_MS = 620;

const armed = ref(props.active && !props.delay);
let timer = null;

watch(
  () => [props.active, props.delay],
  ([active, delay]) => {
    clearTimeout(timer);
    if (!active) return;

    if (!delay) {
      armed.value = true;
      return;
    }
    timer = setTimeout(() => {
      armed.value = true;
    }, delay);
  },
  { immediate: true },
);

onBeforeUnmount(() => clearTimeout(timer));

const current = useCountUp(
  () => props.target,
  armed,
  COUNT_MS,
);
</script>

<template>
  <component :is="as">
    {{ sign }}{{ inr(instant ? target : Math.round(armed ? current : 0)) }}
  </component>
</template>
