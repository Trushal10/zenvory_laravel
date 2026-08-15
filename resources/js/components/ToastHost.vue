<script setup>
import { toasts } from '../stores/toast';
</script>

<template>
  <div class="fixed bottom-4 right-4 z-[90] flex flex-col gap-2 max-w-sm">
    <div
      v-for="t in toasts"
      :key="t.id"
      role="status"
      :class="[
        'rise card shadow-pop px-4 py-3 text-sm border-l-4',
        t.tone === 'err' ? 'border-l-loss' : t.tone === 'info' ? 'border-l-info' : 'border-l-teal',
      ]"
    >
      {{ t.message }}
    </div>
  </div>
</template>
