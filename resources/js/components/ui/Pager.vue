<script setup>
import { computed } from 'vue';
import Button from './Button.vue';

const props = defineProps({
  page: { type: Number, required: true },
  limit: { type: Number, required: true },
  total: { type: Number, default: 0 },
});

const emit = defineEmits(['page']);

const pages = computed(() => Math.max(1, Math.ceil(props.total / props.limit)));
</script>

<template>
  <div v-if="pages <= 1" class="text-[12.5px] text-sub px-1">
    {{ total }} row{{ total === 1 ? '' : 's' }}
  </div>
  <div v-else class="flex items-center justify-between gap-3 text-[12.5px] text-sub">
    <span> {{ (page - 1) * limit + 1 }}–{{ Math.min(page * limit, total) }} of {{ total }} </span>
    <div class="flex items-center gap-1">
      <Button kind="ghost" size="sm" :disabled="page <= 1" @click="emit('page', page - 1)">Prev</Button>
      <span class="px-2 num">{{ page }}/{{ pages }}</span>
      <Button kind="ghost" size="sm" :disabled="page >= pages" @click="emit('page', page + 1)">Next</Button>
    </div>
  </div>
</template>
