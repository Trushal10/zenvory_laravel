<script setup>
import { useSlots } from 'vue';
import { Inbox } from 'lucide-vue-next';

defineProps({
  icon: { type: [Object, Function], default: () => Inbox },
  title: { type: String, default: '' },
  body: { type: String, default: '' },
});

const slots = useSlots();
</script>

<template>
  <div class="py-14 text-center">
    <div class="mx-auto w-11 h-11 rounded-xl bg-teal-tint text-teal-deep flex items-center justify-center mb-3">
      <component :is="icon" :size="20" />
    </div>
    <p class="font-display font-semibold text-[15px]">{{ title }}</p>
    <p v-if="body" class="text-sub text-[13px] mt-1 max-w-sm mx-auto">{{ body }}</p>
    <div v-if="slots.action" class="mt-4"><slot name="action" /></div>
  </div>
</template>
