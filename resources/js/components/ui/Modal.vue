<script setup>
import { X } from 'lucide-vue-next';
import { useEsc } from '../../composables/useEsc';

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  wide: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

useEsc(() => {
  if (props.open) emit('close');
});
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-3 sm:p-6"
    role="dialog"
    aria-modal="true"
  >
    <div class="absolute inset-0 bg-ink/35 backdrop-blur-[2px]" @click="emit('close')" />
    <div
      :class="[
        'rise relative card shadow-pop w-full max-h-[88vh] overflow-y-auto scroll-slim',
        wide ? 'max-w-2xl' : 'max-w-md',
      ]"
    >
      <div
        class="flex items-center justify-between px-5 pt-4 pb-3 border-b hairline sticky top-0 bg-card rounded-t-xl2 z-[1]"
      >
        <h3 class="font-display font-semibold text-[17px]">{{ title }}</h3>
        <button class="text-sub hover:text-ink p-1 rounded-md" aria-label="Close" @click="emit('close')">
          <X :size="17" />
        </button>
      </div>
      <div class="p-5"><slot /></div>
    </div>
  </div>
</template>
