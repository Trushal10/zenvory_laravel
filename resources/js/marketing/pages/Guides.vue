<script setup>
import { ArrowRight, Mail } from 'lucide-vue-next';
import { CONTENT } from '../lib/content';
import { useSeo } from '../composables/useSeo';
import Container from '../components/ui/Container.vue';
import Section from '../components/ui/Section.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Chip from '../components/ui/Chip.vue';
import Card from '../components/ui/Card.vue';
import Reveal from '../components/ui/Reveal.vue';
import CTA from '../components/sections/CTA.vue';

/* ------------------------------------------------------------------ *
 * GUIDES
 * An index of what is being written. The articles themselves are not published
 * yet, so nothing here links out and nothing claims to.
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const { guides } = CONTENT;

/* Every category that appears in the content, in first-seen order. Derived so
   the strip can never drift from the guides themselves. */
const CATEGORIES = ['All', ...new Set([guides.featured.category, ...guides.items.map((g) => g.category)])];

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
      <h1 class="max-w-[26ch] font-display text-pageTitle font-semibold text-balance text-ink">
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

  <!-- ---------- featured ---------- -->
  <Section tone="paper">
    <Reveal>
      <Card class="overflow-hidden p-0">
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
              class="mt-5 max-w-xl font-display text-[clamp(1.5rem,2.4vw,2rem)] font-bold leading-[1.15] tracking-tight text-ink"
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
  </Section>

  <!-- ---------- the rest ---------- -->
  <Section tone="paper">
    <!--
      Presentational only. These are labels describing the range of topics, not
      controls — wiring fake filtering would be a lie about what the page does,
      so they are plain, inert text.
    -->
    <ul aria-label="Topics covered" class="mb-10 flex flex-wrap gap-2 border-b border-ink/10 pb-8">
      <li v-for="category in CATEGORIES" :key="category">
        <span
          class="inline-flex rounded-full border border-ink/10 px-3.5 py-1.5 font-mono text-[0.75rem] uppercase tracking-[0.14em] text-sub"
        >
          {{ category }}
        </span>
      </li>
    </ul>

    <div class="grid gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
      <Reveal v-for="(guide, i) in guides.items" :key="guide.title" :delay="i * 0.06">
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
  </Section>

  <!-- ---------- signup ---------- -->
  <Section tone="paper">
    <Reveal>
      <div class="rounded-xl3 border border-teal-200 bg-teal-50 p-8 sm:p-12">
        <div class="grid gap-8 lg:grid-cols-[1fr_1fr] lg:items-center">
          <div>
            <h2 class="max-w-md font-display text-[clamp(1.5rem,2.4vw,2rem)] font-bold tracking-tight text-ink">
              {{ guides.signup.title }}
            </h2>
            <p class="mt-3 max-w-md text-[0.9375rem] leading-relaxed text-sub">{{ guides.signup.body }}</p>
          </div>

          <div>
            <!--
              Not wired to anything yet. POST these values to your list provider
              here — there is deliberately no fake success state.
            -->
            <form action="#" method="post" class="flex flex-col gap-3 sm:flex-row" @submit.prevent>
              <div class="flex-1">
                <label for="guides-email" class="sr-only">Email address</label>
                <div class="relative">
                  <Mail
                    class="pointer-events-none absolute left-4 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-sub"
                    aria-hidden="true"
                  />
                  <input
                    id="guides-email"
                    name="email"
                    type="email"
                    required
                    autocomplete="email"
                    placeholder="you@yourbusiness.in"
                    aria-describedby="guides-email-micro"
                    class="h-12 w-full rounded-full border border-ink/15 bg-card pl-11 pr-4 text-[0.9375rem] text-ink placeholder:text-mute focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500/40"
                  />
                </div>
              </div>

              <button
                type="submit"
                class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-full bg-teal-500 px-6 font-medium text-white transition duration-200 ease-spring hover:-translate-y-px hover:bg-teal-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 active:scale-[0.985]"
              >
                {{ guides.signup.cta
                }}<ArrowRight class="h-4 w-4" aria-hidden="true" />
              </button>
            </form>

            <p id="guides-email-micro" class="mt-3 text-[0.8125rem] leading-relaxed text-sub">
              {{ guides.signup.micro }}
            </p>
          </div>
        </div>
      </div>
    </Reveal>
  </Section>

  <CTA />
</template>
