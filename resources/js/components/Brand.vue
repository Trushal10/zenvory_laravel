<script setup>
/**
 * The mark and the wordmark.
 *
 * `compact` drops the wordmark and centres the plate, for the collapsed
 * sidebar rail. The mark itself never changes size — it is the one fixed point
 * the eye tracks while the rail widens and narrows.
 */
defineProps({
  compact: { type: Boolean, default: false },
});
</script>

<template>
  <div :class="['flex items-center gap-2.5', compact ? 'justify-center px-0' : 'px-1']">
    <span class="grid h-8 w-8 place-items-center rounded-lg bg-teal text-white shrink-0">
      <svg
        viewBox="0 0 24 24"
        width="17"
        height="17"
        fill="none"
        stroke="currentColor"
        stroke-width="2.4"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M4 16l4.2-7.5L11.5 14l2.6-3.5L18 16" />
      </svg>
    </span>

    <!-- Removed from the DOM rather than hidden: the rail is 64px wide and a
         `sr-only` wordmark would still be announced before every nav item. -->
    <span v-if="!compact" class="font-display font-bold text-[19px] tracking-tight">zenvory</span>
  </div>
</template>
