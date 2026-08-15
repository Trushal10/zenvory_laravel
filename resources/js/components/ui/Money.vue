<script setup>
import { computed } from 'vue';

/**
 * A money figure that carries its own sign colour: teal when it is money kept,
 * madder when it is money lost, muted at zero or when explicitly muted.
 * `format` is the formatter to run the value through — inr() in every caller.
 */
const props = defineProps({
  value: { type: [Number, String, null], default: null },
  format: { type: Function, required: true },
  muted: { type: Boolean, default: false },
});

const isEmpty = computed(() => props.value === null || props.value === undefined);

const classes = computed(() => {
  if (props.muted) return 'text-sub';
  if (props.value < 0) return 'text-loss';
  if (props.value > 0) return 'text-teal-deep';
  return 'text-sub';
});
</script>

<template>
  <span v-if="isEmpty" class="num text-sub">—</span>
  <span v-else :class="['num font-medium', classes]">{{ format(value) }}</span>
</template>
