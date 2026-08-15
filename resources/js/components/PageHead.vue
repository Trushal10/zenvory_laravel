<script setup>
import { useSlots } from 'vue';

/** The shared page header. Port of the PageHead export in Layout.jsx. */
defineProps({
  eyebrow: { type: String, default: '' },
  title: { type: String, default: '' },
  sub: { type: String, default: '' },
});

const slots = useSlots();
</script>

<template>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <span v-if="eyebrow" class="stub mb-1.5">{{ eyebrow }}</span>
      <h1 class="font-display font-bold text-[26px] leading-tight tracking-tight">{{ title }}</h1>
      <p v-if="sub" class="text-sub text-[13.5px] mt-1 max-w-xl">{{ sub }}</p>
    </div>
    <div v-if="slots.actions" class="flex items-center gap-2 flex-wrap">
      <slot name="actions" />
    </div>
  </div>
</template>
