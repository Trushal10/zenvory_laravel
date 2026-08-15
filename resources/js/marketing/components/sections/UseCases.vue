<script setup>
import { CornerDownRight } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Reveal from '../ui/Reveal.vue';
import Card from '../ui/Card.vue';
import Ledgered from '../ui/Ledgered.vue';

/**
 * USE CASES — three shops, three tall cards.
 * A recto page. Each card opens with a schematic of the shop's own leak, then
 * rules itself off under the mono meta line, and closes on a teal strip: what
 * changes for them, pulled out of the body like a settled figure.
 *
 * The motifs are drawn only from the site's own marks: hairlines, bars, ticks
 * and a dotted leader. Read in order —
 *   01 three months of orders, a leader running out to the day the claim window
 *      shuts (gold);
 *   02 the report line, ticked, against the shorter line of what is actually on
 *      the shelf — the gap in loss red;
 *   03 a lot issued against the same lot received, the shortfall left open.
 * Abstract on purpose: these are diagrams of the problem, not pictures of it.
 */
defineProps({
  id: { type: String, default: 'use-cases' },
});

const { eyebrow, title, lede, items } = CONTENT.useCases;
</script>

<template>
  <Section :id="id" tone="paper">
    <SectionHead :eyebrow="eyebrow" :title="title" :lede="lede" />

    <ul class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:gap-7">
      <Reveal v-for="(item, i) in items" :key="item.persona" as="li" :delay="i * 0.08" class="flex">
        <Card hover class="flex w-full flex-col overflow-hidden">
          <div class="flex flex-1 flex-col p-6 sm:p-7">
            <svg
              viewBox="0 0 132 34"
              width="132"
              height="34"
              class="block max-w-full shrink-0"
              aria-hidden="true"
              focusable="false"
            >
              <template v-if="i % 3 === 0">
                <line x1="0" y1="29.5" x2="132" y2="29.5" class="stroke-ink/15" stroke-width="1" />
                <rect x="0" y="18" width="9" height="11.5" class="fill-teal-500/25" />
                <rect x="15" y="10" width="9" height="19.5" class="fill-teal-500/55" />
                <rect x="30" y="22" width="9" height="7.5" class="fill-teal-500/25" />
                <line
                  x1="46" y1="14.5" x2="107" y2="14.5"
                  class="stroke-ink/25" stroke-width="1" stroke-dasharray="2 4"
                />
                <line x1="109" y1="4.5" x2="119" y2="4.5" class="stroke-gold-500" stroke-width="1" />
                <line x1="114" y1="4.5" x2="114" y2="31" class="stroke-gold-500" stroke-width="1.5" />
              </template>

              <template v-else-if="i % 3 === 1">
                <line x1="0" y1="11.5" x2="132" y2="11.5" class="stroke-ink/25" stroke-width="1" />
                <line x1="26.5" y1="11.5" x2="26.5" y2="16" class="stroke-ink/15" stroke-width="1" />
                <line x1="52.5" y1="11.5" x2="52.5" y2="16" class="stroke-ink/15" stroke-width="1" />
                <line x1="78.5" y1="11.5" x2="78.5" y2="16" class="stroke-ink/15" stroke-width="1" />
                <line x1="104.5" y1="11.5" x2="104.5" y2="16" class="stroke-ink/15" stroke-width="1" />
                <line x1="0" y1="26.5" x2="84" y2="26.5" class="stroke-teal-500/55" stroke-width="1.5" />
                <line
                  x1="86" y1="26.5" x2="132" y2="26.5"
                  class="stroke-ink/20" stroke-width="1" stroke-dasharray="2 4"
                />
                <line x1="84.5" y1="11.5" x2="84.5" y2="27" class="stroke-loss-500" stroke-width="1.5" />
              </template>

              <template v-else>
                <rect x="0" y="7" width="104" height="9" rx="1" class="fill-teal-500/55" />
                <rect x="0" y="21" width="86" height="9" rx="1" class="fill-teal-500/25" />
                <rect
                  x="86.5" y="21.5" width="17" height="8" rx="1"
                  class="fill-none stroke-loss-500/70" stroke-width="1" stroke-dasharray="2 3"
                />
                <line x1="104.5" y1="2" x2="104.5" y2="34" class="stroke-ink/25" stroke-width="1" />
              </template>
            </svg>

            <p class="mt-6 font-mono text-[11px] uppercase leading-[1.5] tracking-[0.16em] tabular-nums text-sub">
              {{ item.meta }}
            </p>

            <span class="zv-rule mt-4 shrink-0" aria-hidden="true" />

            <h3 class="mt-6 font-display text-h3 font-semibold text-ink">{{ item.persona }}</h3>

            <p class="mt-3.5 text-[0.9375rem] leading-relaxed text-sub">
              <Ledgered :text="item.body" reformat />
            </p>
          </div>

          <div class="mt-auto flex gap-3 border-t border-teal-500/15 bg-teal-50 p-6 sm:p-7">
            <CornerDownRight
              :size="20"
              :stroke-width="1.75"
              aria-hidden="true"
              class="mt-px shrink-0 text-teal-500"
            />
            <p class="text-sm leading-relaxed text-teal-700">
              <Ledgered :text="item.outcome" reformat />
            </p>
          </div>
        </Card>
      </Reveal>
    </ul>
  </Section>
</template>
