<script setup>
import { ArrowRight } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import Section from '../ui/Section.vue';
import Eyebrow from '../ui/Eyebrow.vue';
import Button from '../ui/Button.vue';
import Reveal from '../ui/Reveal.vue';
import Ledgered from '../ui/Ledgered.vue';

/* ------------------------------------------------------------------ *
 * THE CLOSING BAND
 * The last verso page: one statement, one lede, two ways out. A faint contour
 * sits behind it — the settlement curve, drawn quietly enough that it reads as
 * paper tooth rather than as decoration.
 * ------------------------------------------------------------------ */

const { eyebrow, title, lede, primary, secondary } = CONTENT.cta;

/* content.js was written before the auth routes existed, so its CTAs still point
 * at /contact. Anything that opens an account lands on /register; a genuine
 * "talk to us" or "see pricing" action keeps the route it declares. Reading the
 * label rather than the stale `to` keeps this correct after content.js is
 * updated. */
const START = /\b(start|sign\s?up|get started|try)\b/i;
const ctaHref = (link) => (START.test(link?.label || '') ? '/register' : link?.to || '/contact');

/* The Button `ghost` variant is built for paper — a white pill would be the one
 * inverted object on this spread. These are the ink overrides, marked important
 * because they collide with the variant's own utilities. */
const GHOST_ON_INK =
  '!border-paper/30 !bg-transparent !text-paper !shadow-none ' +
  'hover:!border-paper/60 hover:!bg-paper/10 hover:!shadow-none ' +
  'focus-visible:!ring-paper focus-visible:!ring-offset-ink';

/* Ten contour lines, each one a shallower version of the one above it — a curve
 * flattening out as it settles. Geometry only, no asset. */
const CONTOURS = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9];

function contourPath(i) {
  const y = 26 + i * 42;
  const a = 30 - i * 2.2;

  return `M-24 ${y} C 96 ${y - a * 1.9}, 176 ${y + a}, 296 ${y - a * 0.5} S 528 ${y - a * 2.2}, 664 ${y - a}`;
}
</script>

<template>
  <Section tone="ink" class="overflow-hidden">
    <svg
      aria-hidden="true"
      viewBox="0 0 640 420"
      preserveAspectRatio="xMidYMid slice"
      class="pointer-events-none absolute inset-y-0 right-0 h-full w-[38rem] max-w-none text-teal-200 opacity-[0.09]"
    >
      <path
        v-for="i in CONTOURS"
        :key="`contour-${i}`"
        :d="contourPath(i)"
        fill="none"
        stroke="currentColor"
        stroke-width="1"
        stroke-linecap="round"
        vector-effect="non-scaling-stroke"
        :stroke-dasharray="i % 3 === 2 ? '2 6' : undefined"
      />
    </svg>

    <div class="relative grid gap-10 py-2 sm:py-6 lg:grid-cols-12 lg:items-end lg:gap-12 lg:py-10">
      <Reveal class="lg:col-span-7">
        <Eyebrow tone="dark">{{ eyebrow }}</Eyebrow>

        <h2 class="mt-5 max-w-[20ch] font-display text-h2 font-semibold text-paper">{{ title }}</h2>

        <p class="mt-5 max-w-[56ch] text-lede text-paper/70">
          <Ledgered :text="lede" />
        </p>
      </Reveal>

      <Reveal :delay="0.1" class="lg:col-span-5">
        <!-- The rule wants a wrapper: .zv-rule declares its own display and
             would outrank a plain `hidden` utility. -->
        <span aria-hidden="true" class="mb-8 block lg:hidden">
          <span class="zv-rule" />
        </span>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center lg:justify-end">
          <Button :to="ctaHref(primary)" variant="onDark" size="lg" :icon="ArrowRight" class="w-full sm:w-auto">
            {{ primary.label }}
          </Button>

          <Button :to="ctaHref(secondary)" variant="ghost" size="lg" :class="`w-full sm:w-auto ${GHOST_ON_INK}`">
            {{ secondary.label }}
          </Button>
        </div>
      </Reveal>
    </div>
  </Section>
</template>
