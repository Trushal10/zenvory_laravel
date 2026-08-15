<script setup>
import { computed } from 'vue';
import Eyebrow from './Eyebrow.vue';

const props = defineProps({
  eyebrow: { type: String, default: '' },
  title: { type: String, default: '' },
  lede: { type: String, default: '' },
  tone: { type: String, default: 'light' },
  align: { type: String, default: 'left' },
});

const dark = computed(() => props.tone === 'dark');
const centered = computed(() => props.align === 'center');
</script>

<template>
  <div :class="['mb-12 flex flex-col sm:mb-16', centered ? 'items-center text-center' : 'items-start']">
    <Eyebrow v-if="eyebrow" :tone="tone">{{ eyebrow }}</Eyebrow>

    <!-- 20ch forced most headings into 3-4 ragged short lines against a mostly
         empty right side. ~34ch lets a heading breathe across two lines while
         staying comfortably inside a readable measure. -->
    <h2
      v-if="title"
      :class="[
        'font-display text-h2 font-semibold text-balance',
        eyebrow ? 'mt-4' : '',
        dark ? 'text-paper' : 'text-ink',
        centered ? 'max-w-[32ch]' : 'max-w-[34ch]',
      ]"
    >
      {{ title }}
    </h2>

    <p
      v-if="lede"
      :class="['mt-5 max-w-[58ch] text-lede', dark ? 'text-paper/70' : 'text-sub', centered ? 'mx-auto' : '']"
    >
      {{ lede }}
    </p>
  </div>
</template>
