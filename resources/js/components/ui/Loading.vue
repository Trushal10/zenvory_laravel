<script setup>
import { Loader2 } from 'lucide-vue-next';

defineProps({
  label: { type: String, default: 'Loading' },
});
</script>

<template>
  <div class="py-16 flex items-center justify-center gap-2 text-sub text-sm">
    <Loader2 :size="16" class="animate-spin" /> {{ label }}…
  </div>
</template>
