<script setup>
/** The filter pills above every list, with their per-status tallies. */
defineProps({
  options: { type: Array, required: true },
  modelValue: { type: [String, null], default: '' },
  counts: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
  <div class="flex items-center gap-1.5 flex-wrap">
    <button
      v-for="o in options"
      :key="o.value ?? 'all'"
      :class="[
        'rounded-full px-3 py-1.5 text-[12.5px] font-medium border transition',
        modelValue === o.value ? 'bg-ink text-paper border-ink' : 'bg-card text-sub hairline hover:text-ink',
      ]"
      @click="emit('update:modelValue', o.value)"
    >
      <!-- No whitespace between the label and the tally: JSX dropped the newline
           here, and the gap is the tally's own ml-1.5. A stray text-node space
           makes every pill 2-3px wider than the React build's. -->
      {{ o.label
      }}<span
        v-if="counts?.[o.value] !== undefined"
        :class="['ml-1.5 num', modelValue === o.value ? 'text-paper/70' : 'text-sub/70']"
        >{{ counts[o.value] }}</span
      >
    </button>
  </div>
</template>
