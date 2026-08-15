<script setup>
import { CalendarClock, FileSpreadsheet, GitCompareArrows } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Reveal from '../ui/Reveal.vue';

/**
 * HOW IT WORKS
 * Mobile: one ticked ledger rail with the three entries stacked down it.
 * lg: three columns, and the rail lies flat — each entry opens with its mono
 * index on a hairline that bridges the gutter into the next column.
 */
const { eyebrow, title, lede, steps } = CONTENT.how;

/* Static map keyed on the fixed step index, so a renumbered step is visible
   immediately rather than silently picking up the wrong glyph. */
const STEP_ICONS = {
  '01': FileSpreadsheet,
  '02': GitCompareArrows,
  '03': CalendarClock,
};
</script>

<template>
  <Section id="how" tone="paper">
    <SectionHead :eyebrow="eyebrow" :title="title" :lede="lede" />

    <!-- `lg:!pl-0 lg:before:hidden` retires the vertical rail at lg — the
         .ledger-rail rule is scoped by .marketing-scope, so it outranks a plain
         utility and needs the important modifier to be undone. -->
    <ol class="ledger-rail grid gap-y-12 lg:grid-cols-3 lg:gap-x-10 lg:!pl-0 lg:before:hidden">
      <Reveal
        v-for="(step, i) in steps"
        :key="step.index"
        as="li"
        :delay="i * 0.09"
        class="flex h-full flex-col"
      >
        <div class="flex items-center gap-3">
          <span class="font-mono text-[11px] leading-none tracking-[0.18em] tabular-nums text-sub">
            {{ step.index }}
          </span>
          <!-- The flat rail: only at lg, where it carries across the gutter. The
               rule sits inside a wrapper because .zv-rule declares its own
               display and would outrank a `hidden` utility. -->
          <span
            aria-hidden="true"
            :class="['hidden flex-1 lg:block', i === steps.length - 1 ? '' : 'lg:-mr-10']"
          >
            <span class="zv-rule" />
          </span>
        </div>

        <span
          v-if="STEP_ICONS[step.index]"
          class="mt-6 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl2 border border-teal-500/15 bg-teal-50 text-teal-500"
        >
          <component :is="STEP_ICONS[step.index]" :size="22" :stroke-width="1.75" aria-hidden="true" />
        </span>

        <h3 class="mt-5 font-display text-h3 font-semibold text-ink">{{ step.title }}</h3>

        <p class="mt-3 text-[0.9375rem] leading-relaxed text-sub">{{ step.body }}</p>

        <!-- The fine print of the entry, ruled off underneath. `mt-auto` keeps
             the closing rules level across the three columns. -->
        <div class="mt-auto pt-7">
          <p class="font-mono text-[0.75rem] leading-[1.7] text-sub">{{ step.detail }}</p>
          <span aria-hidden="true" class="zv-rule mt-4" />
        </div>
      </Reveal>
    </ol>
  </Section>
</template>
