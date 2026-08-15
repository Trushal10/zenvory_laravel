<script setup>
import { CONTENT } from '../../lib/content';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Reveal from '../ui/Reveal.vue';
import Stat from '../ui/Stat.vue';
import Ledgered from '../ui/Ledgered.vue';

/**
 * BENEFITS — the tally.
 * A verso page: four figures ruled off from one another on a deep ink ground,
 * each settling into place under its own hairline. No cards, no boxes; the rules
 * do the dividing, the way a ledger column does.
 */
defineProps({
  id: { type: String, default: 'benefits' },
});

const { eyebrow, title, lede, items } = CONTENT.benefits;

const pad2 = (n) => String(n).padStart(2, '0');

/* Dividers, not cards. Each entry carries the rules that separate it from its
 * neighbour at the current column count: 1 up to sm, 2 at sm, 4 at lg. The
 * padding moves with them so a column never sits on its own rule. */
function entryClasses(i, last) {
  return [
    'flex flex-col py-9 sm:py-10 lg:py-11',
    i > 0 ? 'border-t border-paper/15' : '',
    i === 1 ? 'sm:border-t-0' : '',
    i % 2 === 0 ? 'sm:pr-7' : 'sm:border-l sm:border-paper/15 sm:pl-7',
    'lg:border-t-0',
    i > 0 ? 'lg:border-l lg:border-paper/15 lg:pl-7' : '',
    !last ? 'lg:pr-7' : '',
  ];
}
</script>

<template>
  <Section :id="id" tone="ink">
    <SectionHead :eyebrow="eyebrow" :title="title" :lede="lede" tone="dark" />

    <span class="zv-rule" aria-hidden="true" />

    <ol class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
      <Reveal
        v-for="(item, i) in items"
        :key="item.label"
        as="li"
        :delay="i * 0.07"
        :class="entryClasses(i, i === items.length - 1)"
      >
        <span
          aria-hidden="true"
          class="font-mono text-[11px] leading-none tracking-[0.18em] tabular-nums text-paper/50"
        >
          {{ pad2(i + 1) }}
        </span>

        <div class="mt-6">
          <Stat :value="item.value" :suffix="item.suffix" tone="dark" />
        </div>

        <h3
          class="mt-5 font-mono text-[11px] font-normal uppercase leading-[1.5] tracking-[0.16em] text-teal-200"
        >
          {{ item.label }}
        </h3>

        <p class="mt-3.5 text-[0.9375rem] leading-relaxed text-paper/55">
          <Ledgered :text="item.body" reformat />
        </p>
      </Reveal>
    </ol>

    <span class="zv-rule" aria-hidden="true" />
  </Section>
</template>
