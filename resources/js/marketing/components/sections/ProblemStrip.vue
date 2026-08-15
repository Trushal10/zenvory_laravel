<script setup>
import { CONTENT } from '../../lib/content';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Card from '../ui/Card.vue';
import Stat from '../ui/Stat.vue';
import Reveal from '../ui/Reveal.vue';
import Ledgered from '../ui/Ledgered.vue';

/**
 * Three leaks, priced. Each card opens on the figure, names the pile it is
 * sitting in, then says what it costs you to leave it there.
 */
const { problem } = CONTENT;

/** The 2px rule across the top of each card, in the card's own tone. */
const ACCENT = {
  loss: 'bg-loss-500',
  gold: 'bg-gold-500',
  teal: 'bg-teal-500',
};
</script>

<template>
  <Section tone="paper">
    <Reveal>
      <SectionHead :eyebrow="problem.eyebrow" :title="problem.title" :lede="problem.lede" />
    </Reveal>

    <div class="grid gap-5 sm:gap-6 md:grid-cols-3">
      <Reveal v-for="(card, i) in problem.cards" :key="card.label" :delay="i * 0.08" class="h-full">
        <Card hover class="flex h-full flex-col overflow-hidden">
          <span aria-hidden="true" :class="['block h-[2px] w-full', ACCENT[card.tone] || 'bg-ink/20']" />

          <div class="flex flex-1 flex-col p-6 sm:p-7">
            <Stat :value="card.figure" :prefix="card.unit" :tone="card.tone" />

            <p class="mt-3 text-[0.9375rem] font-medium leading-snug text-ink">
              <Ledgered :text="card.label" />
            </p>

            <span class="zv-rule my-5" aria-hidden="true" />

            <p class="text-[0.9375rem] leading-[1.65] text-sub">
              <Ledgered :text="card.body" />
            </p>
          </div>
        </Card>
      </Reveal>
    </div>

    <!-- The three piles, added up on one line -->
    <Reveal :delay="0.1">
      <div class="mt-14 sm:mt-16">
        <span class="zv-rule" aria-hidden="true" />
        <p
          class="mt-7 max-w-[64ch] font-display text-[1.3rem] font-medium leading-[1.5] tracking-[-0.015em] text-ink sm:text-[1.5rem]"
        >
          <Ledgered :text="problem.closing" figure-class="text-loss-700" />
        </p>
      </div>
    </Reveal>
  </Section>
</template>
