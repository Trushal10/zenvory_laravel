<script setup>
import { computed } from 'vue';
import Chip from './Chip.vue';

/** Renders a status value through one of the shared metadata maps in lib/format.js. */
const props = defineProps({
  meta: { type: Object, required: true },
  value: { type: [String, null], default: null },
});

const m = computed(() => props.meta[props.value] || { label: props.value || '—', tone: 'mute' });
</script>

<template>
  <Chip :tone="m.tone">{{ m.label }}</Chip>
</template>
