<script setup>
import { useSlots } from 'vue';
import { X } from 'lucide-vue-next';
import { useEsc } from '../../composables/useEsc';

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  sub: { type: String, default: '' },
});

const emit = defineEmits(['close']);
const slots = useSlots();

useEsc(() => {
  if (props.open) emit('close');
});
</script>

<template>
  <div v-if="open" class="fixed inset-0 z-[70]" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-ink/35 backdrop-blur-[2px]" @click="emit('close')" />
    <div
      class="drawer-in absolute right-0 top-0 h-full w-full sm:max-w-[460px] bg-card border-l hairline shadow-pop flex flex-col"
    >
      <div class="px-5 py-4 border-b hairline flex items-start justify-between gap-3">
        <div>
          <h3 class="font-display font-semibold text-[17px] leading-tight">{{ title }}</h3>
          <p v-if="sub" class="text-[12.5px] text-sub mt-0.5">{{ sub }}</p>
        </div>
        <button class="text-sub hover:text-ink p-1 rounded-md shrink-0" aria-label="Close" @click="emit('close')">
          <X :size="17" />
        </button>
      </div>
      <div class="flex-1 overflow-y-auto scroll-slim p-5"><slot /></div>
      <div v-if="slots.footer" class="px-5 py-3.5 border-t hairline bg-paper/60 rounded-none">
        <slot name="footer" />
      </div>
    </div>
  </div>
</template>
