<script setup>
defineProps({
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
});
</script>

<template>
  <div>
    <label v-if="label" class="label">{{ label }}</label>
    <slot />
    <p v-if="hint" class="mt-1 text-[12px] text-sub">{{ hint }}</p>
  </div>
</template>
