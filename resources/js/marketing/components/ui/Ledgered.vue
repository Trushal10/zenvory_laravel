<script setup>
import { computed } from 'vue';
import { inr } from '../../lib/money';

/**
 * Figures set as figures.
 *
 * content.js's header states the contract: every numeral rendered anywhere goes
 * in `font-mono tabular-nums`, and where a figure sits inside a prose string the
 * consuming component splits it out and wraps it. In React that split was copied
 * into eight components — Hero, ProblemStrip, Benefits, UseCases, Testimonials,
 * FAQ, CTA, Pricing, About — each with the same pair of regexes. Here it is one
 * component they all use.
 *
 * `reformat` reproduces the variant Benefits/UseCases/About used, where a rupee
 * figure is re-derived through inr() so the Indian grouping comes from the
 * formatter rather than being trusted from the copy.
 *
 * The splitter carries /g and the matcher deliberately does not: a global regex
 * is stateful under .test() and would skip every second match.
 */
const props = defineProps({
  text: { type: [String, Number], default: '' },
  figureClass: { type: String, default: '' },
  reformat: { type: Boolean, default: false },
});

const SPLIT = /(₹[\d,]+(?:\.\d+)?|\b\d[\d,]*(?:\.\d+)?%?)/g;
const IS_FIGURE = /^(?:₹[\d,]+(?:\.\d+)?|\d[\d,]*(?:\.\d+)?%?)$/;

const parts = computed(() =>
  String(props.text ?? '')
    .split(SPLIT)
    .filter(Boolean)
    .map((part, i) => {
      if (!IS_FIGURE.test(part)) return { key: i, text: part, figure: false };

      if (props.reformat) {
        const amount = Number(part.replace(/[₹,%]/g, ''));
        const shown = part.startsWith('₹') && Number.isFinite(amount) ? inr(amount) : part;

        return { key: i, text: shown, figure: true };
      }

      return { key: i, text: part, figure: true };
    }),
);
</script>

<template>
  <template v-for="p in parts" :key="p.key">
    <span v-if="p.figure" :class="['font-mono tabular-nums', figureClass]">{{ p.text }}</span>
    <template v-else>{{ p.text }}</template>
  </template>
</template>
