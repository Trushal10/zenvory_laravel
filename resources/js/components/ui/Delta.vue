<script setup>
import { computed } from 'vue';
import { ArrowUpRight, ArrowDownRight } from 'lucide-vue-next';

/**
 * The period-over-period pill.
 * `invert` flips which direction counts as good — a rising return rate is bad.
 */
const props = defineProps({
  value: { type: [Number, null], default: null },
  invert: { type: Boolean, default: false },
});

const show = computed(() => props.value !== null && props.value !== undefined);
const good = computed(() => (props.invert ? props.value < 0 : props.value > 0));
const Icon = computed(() => (props.value >= 0 ? ArrowUpRight : ArrowDownRight));
const tone = computed(() => (props.value === 0 ? 'text-sub' : good.value ? 'text-teal-deep' : 'text-loss'));
</script>

<template>
  <span v-if="show" :class="['inline-flex items-center gap-0.5 text-[12px] font-semibold num', tone]">
    <component :is="Icon" :size="13" :stroke-width="2.4" />
    {{ Math.abs(value).toFixed(1) }}%
  </span>
</template>
