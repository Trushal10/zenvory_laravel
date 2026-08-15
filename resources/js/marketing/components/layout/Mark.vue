<script setup>
import { CONTENT } from '../../lib/content';

/** The mark: a teal plate carrying the ledger polyline — down, up, down, up. */
defineProps({
  // `solid` inks the wordmark; on the hero's dark ground it stays paper-white.
  solid: { type: Boolean, default: true },
});
</script>

<template>
  <span class="flex items-center gap-2.5">
    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-[0.625rem] bg-teal-500 shadow-hair">
      <svg viewBox="0 0 22 22" class="h-[22px] w-[22px]" fill="none" aria-hidden="true">
        <path
          d="M4 16l4.2-7.5L11.5 14l2.6-3.5L18 16"
          stroke="#FFFFFF"
          stroke-width="1.75"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
      </svg>
    </span>
    <span
      :class="[
        'font-display text-[1.15rem] font-bold tracking-[-0.02em] transition-colors duration-300',
        solid ? 'text-ink' : 'text-paper',
      ]"
    >
      {{ CONTENT.brand.name }}
    </span>
  </span>
</template>
