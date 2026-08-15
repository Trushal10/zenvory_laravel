<script setup>
/**
 * The ticket-stub label: four punched dots, then a small mono caps line.
 * tone 'dark' is the variant for ink grounds.
 */
const props = defineProps({
  tone: { type: String, default: 'light' },
});

const DOTS = ['a', 'b', 'c', 'd'];
</script>

<template>
  <span
    :class="[
      'inline-flex items-center gap-2.5 font-mono text-[11px] uppercase leading-none tracking-[0.18em]',
      tone === 'dark' ? 'text-paper/65' : 'text-sub',
    ]"
  >
    <span aria-hidden="true" class="flex items-center gap-[3px]">
      <span
        v-for="dot in DOTS"
        :key="dot"
        :class="['h-[3px] w-[3px] rounded-full', tone === 'dark' ? 'bg-gold-500' : 'bg-teal-500/70']"
      />
    </span>
    <slot />
  </span>
</template>
