<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { CONTENT } from '../lib/content';
import { useSeo } from '../composables/useSeo';
import Container from '../components/ui/Container.vue';
import Section from '../components/ui/Section.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Chip from '../components/ui/Chip.vue';
import Card from '../components/ui/Card.vue';
import Reveal from '../components/ui/Reveal.vue';
import Button from '../components/ui/Button.vue';
import FilterChips from '../components/ui/FilterChips.vue';
import EmailCapture from '../components/ui/EmailCapture.vue';
import CTA from '../components/sections/CTA.vue';

/* ------------------------------------------------------------------ *
 * GUIDES
 * An index of what is being written. The articles are not published yet, so
 * nothing here links out and nothing claims to — every card says "in writing"
 * rather than dressing an unwritten page as a published one.
 *
 * What DID need fixing: the topic strip was six inert <span>s, and the signup
 * was a form with no handler. Both looked like controls, both swallowed the
 * interaction. The topics filter for real now, and the signup POSTs.
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const { guides } = CONTENT;
const { filter } = guides;

const route = useRoute();
const router = useRouter();

/* Every category that appears in the content, in first-seen order. Derived so
   the strip can never drift from the guides themselves. */
const CATEGORIES = [
  filter.all,
  ...new Set([guides.featured.category, ...guides.items.map((g) => g.category)]),
];

/* How many guides sit under each chip, counted from the same source the list
   filters over. A count of 0 is worth showing rather than hiding: it says the
   topic is planned, which is the honest state of this page. */
const COUNTS = CATEGORIES.reduce((acc, category) => {
  acc[category] =
    category === filter.all
      ? guides.items.length
      : guides.items.filter((g) => g.category === category).length;

  return acc;
}, {});

/**
 * The active topic lives in the URL, not in local state.
 *
 * That is what lets the footer link straight to /guides?topic=Claims, and what
 * makes a filtered view survive a reload and stay worth sharing. An unknown or
 * missing ?topic falls back to "All", so a typo in a pasted link shows the whole
 * list rather than an empty page.
 */
const active = computed(() => {
  const asked = String(route.query.topic || '');

  return CATEGORIES.includes(asked) ? asked : filter.all;
});

/**
 * `replace`, not `push`.
 *
 * Pushing would put every chip press in the history, so a visitor who tried
 * four topics would need five Backs to leave the page — and arrow-key browsing
 * of the group, which selects as it moves, would bury the previous page under a
 * dozen entries. Replacing keeps Back meaning "the page before this one", which
 * is what it means everywhere else on the site.
 */
function setTopic(topic) {
  router.replace({
    query: topic === filter.all ? {} : { topic },
  });
}

const visible = computed(() =>
  active.value === filter.all ? guides.items : guides.items.filter((g) => g.category === active.value),
);

/* The featured guide is a Payments guide, so it belongs under "All" and under
   "Payments" — and nowhere else. Hiding it while a different topic is selected
   is what stops the page claiming a Stock filter has a Payments article in it. */
const showFeatured = computed(
  () => active.value === filter.all || active.value === guides.featured.category,
);

const FEATURED_ROWS = [0, 1, 2, 3, 4, 5];
const FEATURED_BARS = [
  { y: 14, width: 150, height: 10, fill: 'fill-teal-200' },
  { y: 42, width: 96, height: 10, fill: 'fill-loss-300' },
  { y: 70, width: 72, height: 10, fill: 'fill-loss-300' },
  { y: 98, width: 44, height: 10, fill: 'fill-loss-300' },
  { y: 126, width: 30, height: 10, fill: 'fill-gold-300' },
  { y: 154, width: 112, height: 12, fill: 'fill-teal-500' },
];
const FEATURED_LEADERS = [
  { x1: 168, y: 19 },
  { x1: 114, y: 47 },
  { x1: 90, y: 75 },
  { x1: 62, y: 103 },
  { x1: 48, y: 131 },
];

useSeo({
  title: 'Guides for sellers — Zenvory',
  description:
    'Short, practical guides on marketplace payment reports, RTO versus customer returns, claim windows and true per-piece cost — written for sellers, using the report files you already download.',
  path: '/guides',
  jsonLd: {
    '@context': 'https://schema.org',
    '@type': 'CollectionPage',
    name: guides.title,
    description: guides.lede,
    url: `${SITE}/guides`,
    isPartOf: { '@type': 'WebSite', name: 'Zenvory', url: SITE },
  },
});
</script>

<template>
  <!-- ---------- page head ---------- -->
  <section class="border-b border-ink/10 bg-paper pb-12 pt-14 sm:pb-16 sm:pt-20 lg:pt-24">
    <Container>
      <Eyebrow>{{ guides.eyebrow }}</Eyebrow>
      <h1 class="mt-5 max-w-[26ch] font-display text-pageTitle font-semibold text-balance text-ink">
        {{ guides.title }}
      </h1>
      <p class="mt-5 max-w-[58ch] text-lede text-sub">{{ guides.lede }}</p>

      <p
        class="mt-8 max-w-2xl border-l-2 border-gold-500 bg-gold-100/50 px-5 py-4 text-[0.9375rem] leading-relaxed text-ink"
      >
        {{ guides.note }}
      </p>
    </Container>
  </section>

  <!--
    ONE section for the whole index — the filter, the featured card and the
    grid. It used to be three consecutive `Section tone="paper"` blocks, each
    drawing its own top hairline and its own py-32, which put two arbitrary
    rules and roughly 250px of empty paper between parts of a single list.
  -->
  <Section tone="paper">
    <div class="flex flex-col gap-4 border-b border-ink/10 pb-8 sm:flex-row sm:items-baseline sm:justify-between sm:gap-8">
      <FilterChips
        :options="CATEGORIES"
        :model-value="active"
        :counts="COUNTS"
        :label="filter.label"
        @update:model-value="setTopic"
      />

      <!-- Live, because the list below it changes without the page reloading. -->
      <p aria-live="polite" class="shrink-0 font-mono text-[0.75rem] tabular-nums text-mute">
        {{ visible.length }} of {{ guides.items.length }} guides
      </p>
    </div>

    <!-- ---------- featured ---------- -->
    <Reveal v-if="showFeatured">
      <Card class="mt-10 overflow-hidden">
        <div class="grid lg:grid-cols-[1.35fr_1fr]">
          <div class="p-7 sm:p-10">
            <div class="flex flex-wrap items-center gap-2.5">
              <Chip tone="gold">{{ guides.featured.badge }}</Chip>
              <Chip tone="teal">{{ guides.featured.category }}</Chip>
              <span class="font-mono text-[0.75rem] tabular-nums text-sub">
                {{ guides.featured.minutes }} min read
              </span>
            </div>

            <h2
              class="mt-5 max-w-xl font-display text-h2Sub font-bold text-ink"
            >
              {{ guides.featured.title }}
            </h2>

            <p class="mt-4 max-w-xl text-[0.9375rem] leading-relaxed text-sub">{{ guides.featured.summary }}</p>

            <p class="mt-6 font-mono text-[0.75rem] uppercase tracking-[0.18em] text-mute">
              In writing — published here first
            </p>
          </div>

          <div class="hidden items-center border-l border-ink/10 bg-teal-50/40 p-10 lg:flex">
            <!-- A schematic built from the site's own vocabulary — rules, bars, a
                 dotted leader. It stands in for the article, it does not illustrate it. -->
            <svg
              viewBox="0 0 320 200"
              class="h-auto w-full"
              role="img"
              aria-label="A schematic of a payment report row: a sale amount reduced by several fee columns down to a settled figure."
            >
              <g fill="none" stroke="currentColor" class="text-ink/15">
                <line v-for="i in FEATURED_ROWS" :key="i" x1="12" :y1="28 + i * 28" x2="308" :y2="28 + i * 28" stroke-width="1" />
              </g>

              <g aria-hidden="true">
                <rect
                  v-for="bar in FEATURED_BARS"
                  :key="bar.y"
                  x="12"
                  :y="bar.y"
                  :width="bar.width"
                  :height="bar.height"
                  rx="2"
                  :class="bar.fill"
                />
              </g>

              <g aria-hidden="true" stroke="currentColor" stroke-width="1" stroke-dasharray="2 3" class="text-ink/25">
                <line v-for="l in FEATURED_LEADERS" :key="l.y" :x1="l.x1" :y1="l.y" x2="300" :y2="l.y" />
              </g>

              <g aria-hidden="true" class="fill-ink/30">
                <circle v-for="l in FEATURED_LEADERS" :key="`dot-${l.y}`" cx="303" :cy="l.y" r="2" />
              </g>
            </svg>
          </div>
        </div>
      </Card>
    </Reveal>

    <!-- ---------- the rest ---------- -->
    <div v-if="visible.length" class="mt-10 grid gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
      <!-- Keyed on title + topic so a filter change remounts the cards and the
           reveal replays, rather than Vue patching new text into old nodes and
           leaving the grid looking like nothing happened. -->
      <Reveal v-for="(guide, i) in visible" :key="`${active}-${guide.title}`" :delay="i * 0.06">
        <article class="flex h-full flex-col rounded-xl2 border border-ink/10 bg-card p-6 shadow-hair">
          <Chip tone="teal" class="self-start">{{ guide.category }}</Chip>

          <h3 class="mt-4 font-display text-h3 font-semibold text-ink">{{ guide.title }}</h3>

          <p class="mt-3 flex-1 text-[0.9375rem] leading-relaxed text-sub">{{ guide.summary }}</p>

          <div class="zv-rule mt-6" />

          <div class="mt-4 flex items-center justify-between gap-3">
            <span class="font-mono text-[0.75rem] tabular-nums text-sub">{{ guide.minutes }} min read</span>
            <span class="font-mono text-[0.75rem] uppercase tracking-[0.14em] text-mute">In writing</span>
          </div>
        </article>
      </Reveal>
    </div>

    <!-- A topic with nothing under it yet is reachable by URL, so it is a real
         state with a real way out — not a blank stretch of page. -->
    <div v-else class="mt-10 rounded-xl2 border border-dashed border-ink/20 px-6 py-14 text-center sm:py-20">
      <h3 class="font-display text-h3 font-semibold text-ink">{{ filter.empty.title }}</h3>
      <p class="mx-auto mt-3 max-w-[48ch] text-[0.9375rem] leading-relaxed text-sub">
        {{ filter.empty.body }}
      </p>
      <Button variant="ghost" class="mt-6" @click="setTopic(filter.all)">
        {{ filter.empty.cta }}
      </Button>
    </div>

    <!-- ---------- signup ----------
         Inside this section rather than below it: it is the page's conversion,
         and putting a full band's worth of paper between the last card and the
         one thing a visitor can actually do here was the widest gap on the site. -->
    <Reveal>
      <div class="mt-16 rounded-xl3 border border-teal-200 bg-teal-50 p-8 sm:mt-20 sm:p-12">
        <div class="grid gap-8 lg:grid-cols-[1fr_1fr] lg:items-center">
          <div>
            <h2 class="max-w-md font-display text-h2Sub font-bold text-ink">
              {{ guides.signup.title }}
            </h2>
            <p class="mt-3 max-w-md text-[0.9375rem] leading-relaxed text-sub">{{ guides.signup.body }}</p>
          </div>

          <EmailCapture />
        </div>
      </div>
    </Reveal>
  </Section>

  <CTA />
</template>
