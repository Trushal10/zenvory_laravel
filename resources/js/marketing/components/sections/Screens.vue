<script setup>
import { ref } from 'vue';
import { motion, useReducedMotion, useScroll, useTransform } from 'motion-v';
import { CONTENT } from '../../lib/content';
import Card from '../ui/Card.vue';
import Reveal from '../ui/Reveal.vue';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';

/* ------------------------------------------------------------------ *
 * INSIDE THE APP
 * Three browser frames holding LOW-FIDELITY WIREFRAMES — skeleton bars,
 * hairline rows, one small chart shape. Deliberately drawn as shapes and never
 * as a screenshot: there is no numeral, no label and no fake figure inside any
 * frame, so nothing here can be mistaken for real product data. The words under
 * each frame do the describing, and they come from CONTENT.
 * ------------------------------------------------------------------ */

const { screens } = CONTENT;
const items = Array.isArray(screens?.items) ? screens.items : [];

const pad2 = (n) => String(n).padStart(2, '0');

/* Parallax drift in px. The middle frame travels against the outer two. */
const DRIFT = [-18, 24, -18];

/* Staggered composition, wide screens only: outer two sit lower and rotate a
 * degree out; the middle is raised, wider and overlaps its neighbours. */
const CELL = ['lg:mt-16', 'z-10 lg:-mx-4', 'lg:mt-16'];
const TILT = ['lg:-rotate-1', '', 'lg:rotate-1'];

const reduce = useReducedMotion();
const railRef = ref(null);
const { scrollYProgress } = useScroll({ target: railRef, offset: ['start end', 'end start'] });

/* One transform per frame; hooks cannot be called in a loop, so they are all
   created up front and picked by index. */
const drifts = [
  useTransform(scrollYProgress, [0, 1], [DRIFT[0], -DRIFT[0]]),
  useTransform(scrollYProgress, [0, 1], [DRIFT[1], -DRIFT[1]]),
  useTransform(scrollYProgress, [0, 1], [DRIFT[2], -DRIFT[2]]),
];

/* ---------------------------- wireframes --------------------------- */

/** Dashboard: three figure tiles over a small column chart. */
const DASH_TILES = [
  { key: 'gross', width: '76%', fill: 'bg-teal-500/25' },
  { key: 'fees', width: '54%', fill: 'bg-ink/15' },
  { key: 'net', width: '66%', fill: 'bg-loss-500/25' },
];
const DASH_COLUMNS = [
  { key: 'c1', height: '44%', fill: 'bg-teal-500/20' },
  { key: 'c2', height: '62%', fill: 'bg-teal-500/20' },
  { key: 'c3', height: '36%', fill: 'bg-teal-500/20' },
  { key: 'c4', height: '78%', fill: 'bg-teal-500/25' },
  { key: 'c5', height: '52%', fill: 'bg-teal-500/20' },
  { key: 'c6', height: '30%', fill: 'bg-loss-500/25' },
  { key: 'c7', height: '86%', fill: 'bg-teal-500/25' },
];

/** Order drawer: a header, a marker pill, then hairline fee rows. */
const DRAWER_ROWS = [
  { key: 'r1', width: '46%', fill: 'bg-ink/15' },
  { key: 'r2', width: '62%', fill: 'bg-ink/15' },
  { key: 'r3', width: '38%', fill: 'bg-loss-500/25' },
  { key: 'r4', width: '55%', fill: 'bg-ink/15' },
  { key: 'r5', width: '43%', fill: 'bg-gold-500/25' },
  { key: 'r6', width: '50%', fill: 'bg-teal-500/30' },
];

/** P&L by SKU: a sparkline, then a ranked ledger with the losers at the foot. */
const LEDGER_ROWS = [
  { key: 's1', width: '52%', value: '30%', fill: 'bg-teal-500/30' },
  { key: 's2', width: '44%', value: '25%', fill: 'bg-teal-500/25' },
  { key: 's3', width: '58%', value: '20%', fill: 'bg-teal-500/25' },
  { key: 's4', width: '40%', value: '15%', fill: 'bg-teal-500/20' },
  { key: 's5', width: '49%', value: '18%', fill: 'bg-loss-500/25' },
  { key: 's6', width: '36%', value: '26%', fill: 'bg-loss-500/30' },
];
</script>

<template>
  <Section id="screens" tone="paper">
    <SectionHead :eyebrow="screens.eyebrow" :title="screens.title" :lede="screens.lede" />

    <div
      ref="railRef"
      class="grid grid-cols-1 gap-12 sm:gap-14 lg:grid-cols-[1fr_1.16fr_1fr] lg:items-start lg:gap-8"
    >
      <Reveal
        v-for="(item, index) in items"
        :key="item.title"
        :class="['relative', CELL[index % CELL.length]]"
        :delay="index * 0.08"
      >
        <motion.figure :style="reduce ? undefined : { y: drifts[index % drifts.length] }">
          <!-- Chrome and wireframe are decoration; the caption carries the meaning. -->
          <div aria-hidden="true" :class="TILT[index % TILT.length]">
            <Card class="overflow-hidden">
              <div class="flex items-center gap-2 border-b border-ink/10 bg-ink/[0.02] px-3 py-2.5">
                <span class="flex shrink-0 items-center gap-1.5">
                  <span class="h-2 w-2 rounded-full bg-ink/15" />
                  <span class="h-2 w-2 rounded-full bg-ink/10" />
                  <span class="h-2 w-2 rounded-full bg-ink/10" />
                </span>
                <span
                  class="ml-1 min-w-0 flex-1 truncate rounded-full border border-ink/10 bg-paper px-2.5 py-1 text-center font-mono text-[10px] tabular-nums text-sub sm:text-[11px]"
                >
                  {{ item.url }}
                </span>
              </div>

              <div class="aspect-[16/11] w-full">
                <!-- dashboard -->
                <div v-if="index % 3 === 0" class="flex h-full flex-col gap-3 p-3.5 sm:gap-4 sm:p-5">
                  <div class="flex items-center gap-2">
                    <span class="h-1.5 w-14 rounded-full bg-ink/15" />
                    <span class="ml-auto h-3.5 w-10 rounded-full border border-ink/10" />
                  </div>

                  <div class="grid grid-cols-3 gap-2">
                    <div v-for="tile in DASH_TILES" :key="tile.key" class="rounded-lg border border-ink/10 p-2">
                      <span class="block h-1 w-2/3 rounded-full bg-ink/10" />
                      <span :class="['mt-2 block h-2 rounded-full', tile.fill]" :style="{ width: tile.width }" />
                    </div>
                  </div>

                  <span class="zv-rule" />

                  <div class="flex min-h-0 flex-1 items-end gap-1 sm:gap-1.5">
                    <span
                      v-for="column in DASH_COLUMNS"
                      :key="column.key"
                      :class="['flex-1 rounded-t-[2px]', column.fill]"
                      :style="{ height: column.height }"
                    />
                  </div>
                </div>

                <!-- order drawer -->
                <div v-else-if="index % 3 === 1" class="flex h-full flex-col gap-3 p-3.5 sm:p-5">
                  <div class="flex items-center gap-3">
                    <span class="h-2 w-24 rounded-full bg-ink/15" />
                    <span class="ml-auto h-4 w-11 shrink-0 rounded-full border border-teal-500/25 bg-teal-500/10" />
                  </div>

                  <span class="zv-rule" />

                  <ul class="flex min-h-0 flex-1 flex-col">
                    <li
                      v-for="row in DRAWER_ROWS"
                      :key="row.key"
                      class="flex flex-1 items-center gap-3 border-b border-ink/10 last:border-b-0"
                    >
                      <span class="h-1.5 rounded-full bg-ink/10" :style="{ width: row.width }" />
                      <span :class="['ml-auto h-1.5 w-9 shrink-0 rounded-full', row.fill]" />
                    </li>
                  </ul>
                </div>

                <!-- P&L by SKU -->
                <div v-else class="flex h-full flex-col gap-3 p-3.5 sm:p-5">
                  <div class="flex items-end gap-3">
                    <span class="mb-1 h-1.5 w-20 rounded-full bg-ink/15" />
                    <svg viewBox="0 0 80 24" class="ml-auto h-6 w-20 shrink-0 overflow-visible" aria-hidden="true">
                      <polyline
                        points="0,19 13,14 26,17 39,9 52,12 65,5 78,8"
                        fill="none"
                        class="stroke-teal-500/40"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                      />
                    </svg>
                  </div>

                  <span class="zv-rule" />

                  <ul class="flex min-h-0 flex-1 flex-col">
                    <li
                      v-for="row in LEDGER_ROWS"
                      :key="row.key"
                      class="flex flex-1 items-center gap-2.5 border-b border-ink/10 last:border-b-0"
                    >
                      <span class="h-3 w-3 shrink-0 rounded-[3px] bg-ink/[0.06]" />
                      <span class="h-1.5 rounded-full bg-ink/10" :style="{ width: row.width }" />
                      <span :class="['ml-auto h-1.5 shrink-0 rounded-full', row.fill]" :style="{ width: row.value }" />
                    </li>
                  </ul>
                </div>
              </div>
            </Card>
          </div>

          <figcaption class="mt-6">
            <div class="flex items-baseline gap-3">
              <span class="font-mono text-[11px] tabular-nums text-teal-500">{{ pad2(index + 1) }}</span>
              <h3 class="font-display text-h3 font-semibold text-ink">{{ item.title }}</h3>
            </div>
            <span class="zv-rule mt-3" />
            <p class="mt-3 max-w-[44ch] text-[0.9375rem] leading-relaxed text-sub">{{ item.caption }}</p>
          </figcaption>
        </motion.figure>
      </Reveal>
    </div>
  </Section>
</template>
