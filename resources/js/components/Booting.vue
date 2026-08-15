<script setup>
import Loading from './ui/Loading.vue';

defineProps({
  label: { type: String, default: 'Opening your workspace' },
});
</script>

<template>
  <div class="min-h-screen grid place-items-center">
    <Loading :label="label" />
  </div>
</template>
