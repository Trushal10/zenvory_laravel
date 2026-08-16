<script setup>
import { Info } from 'lucide-vue-next';
import { CONTENT } from '../lib/content';
import { inr } from '../lib/money';
import { useSeo } from '../composables/useSeo';
import Container from '../components/ui/Container.vue';
import Section from '../components/ui/Section.vue';
import SectionHead from '../components/ui/SectionHead.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Card from '../components/ui/Card.vue';
import Reveal from '../components/ui/Reveal.vue';
import Ledgered from '../components/ui/Ledgered.vue';
import CTA from '../components/sections/CTA.vue';

/* ------------------------------------------------------------------ *
 * ABOUT
 * The argument, the three shops it was built against, what it refuses to be,
 * the four commitments, and the clusters the formats came from.
 *
 * The section headings used to be written inline here, under a note saying
 * content.js carried the prose but no headings and that they were "reported
 * upstream". They live in content.js now (about.sections), so this page has no
 * words of its own — which is the rule the rest of the site already follows.
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const { eyebrow, title, lede, why, who, notFor, principles, where, sections } = CONTENT.about;

const LEAK_TONES = {
  gross: 'text-ink',
  out: 'text-loss-700',
  in: 'text-teal-700',
};

/* The cities come out of the use-case meta lines — "Surat · 2 seats" — so the
   schematic and the copy can never drift apart. */
const CLUSTERS = CONTENT.useCases.items.map((item) => {
  const [place, detail] = String(item.meta).split('·');

  return { place: place.trim(), detail: (detail || '').trim() };
});

const NODE_X = [26, 130, 234];

const JSON_LD = {
  '@context': 'https://schema.org',
  '@graph': [
    {
      '@type': 'AboutPage',
      '@id': `${SITE}/about#page`,
      name: CONTENT.about.title,
      description: CONTENT.about.lede,
      url: `${SITE}/about`,
      about: { '@id': `${SITE}/#organization` },
    },
    {
      '@type': 'Organization',
      '@id': `${SITE}/#organization`,
      name: CONTENT.brand.name,
      url: `${SITE}/`,
      description: CONTENT.brand.tagline,
      areaServed: 'IN',
      knowsLanguage: CONTENT.contact.languages,
    },
  ],
};

useSeo({
  title: `About — ${CONTENT.brand.name}`,
  description: CONTENT.about.lede,
  path: '/about',
  jsonLd: JSON_LD,
});

const clusterLabel = `Three clusters on one line: ${CLUSTERS.map((c) => c.place).join(', ')}.`;
</script>

<template>
  <!-- ── masthead ───────────────────────────────────────────────── -->
  <header class="bg-paper pb-12 pt-14 sm:pb-16 sm:pt-20 lg:pt-24">
    <Container>
      <Reveal><Eyebrow>{{ eyebrow }}</Eyebrow></Reveal>

      <Reveal :delay="0.05">
        <h1 class="mt-6 max-w-[26ch] font-display text-pageTitle font-semibold text-balance text-ink">
          {{ title }}
        </h1>
      </Reveal>

      <Reveal :delay="0.1">
        <p class="mt-7 max-w-[58ch] text-lede text-sub">{{ lede }}</p>
      </Reveal>
    </Container>
  </header>

  <!-- ── the argument, with the month held beside it ─────────────── -->
  <Section id="why" tone="paper">
    <div class="grid gap-12 lg:grid-cols-12 lg:gap-14">
      <div class="lg:col-span-7">
        <Eyebrow>{{ sections.why.eyebrow }}</Eyebrow>
        <h2 class="mt-5 max-w-[20ch] font-display text-h2 font-semibold text-ink">
          {{ sections.why.title }}
        </h2>

        <div class="mt-8 max-w-2xl space-y-6">
          <Reveal v-for="(paragraph, i) in why" :key="paragraph.slice(0, 40)" :delay="i * 0.05">
            <p class="text-[1.0625rem] leading-[1.7] text-sub">
              <Ledgered :text="paragraph" reformat />
            </p>
          </Reveal>
        </div>
      </div>

      <aside class="lg:col-span-5">
        <div class="lg:sticky lg:top-28">
          <Reveal :delay="0.1">
            <!-- The canonical month, kept beside the argument so the prose can be
                 checked against arithmetic without scrolling back to the home page. -->
            <Card class="p-5 sm:p-6">
              <Eyebrow>{{ CONTENT.hero.meter.eyebrow }}</Eyebrow>

              <span class="zv-rule mt-5" aria-hidden="true" />

              <dl class="mt-1">
                <div
                  v-for="row in CONTENT.leak.rows"
                  :key="row.label"
                  class="flex items-baseline justify-between gap-4 border-b border-ink/10 py-3"
                >
                  <dt class="text-[0.875rem] leading-snug text-sub">{{ row.label }}</dt>
                  <dd
                    :class="[
                      'shrink-0 font-mono text-[0.9375rem] tabular-nums',
                      LEAK_TONES[row.kind] || LEAK_TONES.gross,
                    ]"
                  >
                    {{ inr(row.value, { sign: row.kind === 'in' }) }}
                  </dd>
                </div>

                <div class="flex items-baseline justify-between gap-4 py-4">
                  <dt class="font-mono text-[11px] uppercase leading-none tracking-[0.16em] text-sub">
                    {{ CONTENT.leak.net.label }}
                  </dt>
                  <dd class="shrink-0 font-mono text-[1.375rem] font-medium leading-none tabular-nums text-ink">
                    {{ inr(CONTENT.leak.net.value) }}
                  </dd>
                </div>
              </dl>

              <span class="zv-rule" aria-hidden="true" />

              <p class="mt-4 text-[0.75rem] leading-relaxed text-sub">{{ CONTENT.hero.meter.note }}</p>
            </Card>
          </Reveal>
        </div>
      </aside>
    </div>
  </Section>

  <!-- ── the three shops ────────────────────────────────────────── -->
  <Section id="who" tone="paper">
    <SectionHead
      :eyebrow="CONTENT.useCases.eyebrow"
      :title="sections.who.title"
      :lede="sections.who.lede"
    />

    <ul class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:gap-7">
      <Reveal v-for="(profile, i) in who" :key="profile.persona" as="li" :delay="i * 0.08" class="flex">
        <Card hover class="flex w-full flex-col p-6 sm:p-7">
          <p class="font-mono text-[11px] uppercase leading-none tracking-[0.16em] tabular-nums text-sub">
            {{ profile.meta }}
          </p>

          <span class="zv-rule mt-4" aria-hidden="true" />

          <h3 class="mt-6 font-display text-h3 font-semibold text-ink">{{ profile.persona }}</h3>

          <p class="mt-3.5 text-[0.9375rem] leading-relaxed text-sub">
            <Ledgered :text="profile.body" reformat />
          </p>
        </Card>
      </Reveal>
    </ul>

    <!-- ── and what it refuses to be ───────────────────────────── -->
    <Reveal :delay="0.1">
      <div class="mt-10 flex gap-4 rounded-xl2 border border-gold-500/40 bg-gold-100/60 p-6 sm:mt-12 sm:gap-5 sm:p-7">
        <Info :size="22" :stroke-width="1.75" aria-hidden="true" class="mt-px shrink-0 text-gold-700" />
        <div>
          <h3 class="font-mono text-[11px] uppercase leading-none tracking-[0.16em] text-gold-700">
            {{ sections.notFor.title }}
          </h3>
          <p class="mt-4 max-w-[68ch] text-[0.9375rem] leading-relaxed text-ink/80">
            <Ledgered :text="notFor" reformat />
          </p>
        </div>
      </div>
    </Reveal>
  </Section>

  <!-- ── the four commitments, on ink ───────────────────────────── -->
  <Section id="principles" tone="ink">
    <SectionHead
      :eyebrow="sections.principles.eyebrow"
      :title="sections.principles.title"
      :lede="sections.principles.lede"
      tone="dark"
    />

    <ol class="grid grid-cols-1 border-b border-paper/15 sm:grid-cols-2">
      <Reveal
        v-for="(principle, i) in principles"
        :key="principle.index"
        as="li"
        :delay="(i % 2) * 0.06"
        :class="[
          'border-t border-paper/15 py-8 sm:py-10',
          i % 2 === 1 ? 'sm:border-l sm:border-paper/15 sm:pl-10' : 'sm:pr-10',
        ]"
      >
        <span class="font-mono text-[11px] uppercase leading-none tracking-[0.2em] tabular-nums text-gold-300">
          {{ principle.index }}
        </span>

        <h3 class="mt-5 max-w-[22ch] font-display text-h3 font-semibold text-paper">{{ principle.title }}</h3>

        <p class="mt-3.5 max-w-[52ch] text-[0.9375rem] leading-relaxed text-paper/65">
          <Ledgered :text="principle.body" reformat />
        </p>
      </Reveal>
    </ol>
  </Section>

  <!-- ── where the formats came from ────────────────────────────── -->
  <Section id="where" tone="paper">
    <div class="grid gap-10 lg:grid-cols-12 lg:items-center lg:gap-14">
      <div class="lg:col-span-7">
        <Eyebrow>{{ sections.where.eyebrow }}</Eyebrow>
        <h2 class="mt-5 max-w-[22ch] font-display text-h2 font-semibold text-ink">
          {{ sections.where.title }}
        </h2>
        <p class="mt-6 max-w-[58ch] text-[1.0625rem] leading-[1.7] text-sub">
          <Ledgered :text="where" reformat />
        </p>
      </div>

      <Reveal :delay="0.08" class="lg:col-span-5">
        <div class="rounded-xl2 border border-ink/10 bg-card p-6 shadow-hair sm:p-8">
          <!-- Three nodes on one rule: the clusters the report formats, job-work
               lots and return volumes were designed against. -->
          <svg viewBox="0 0 260 96" role="img" :aria-label="clusterLabel" class="h-auto w-full max-w-[32rem]" focusable="false">
            <line x1="10" y1="40.5" x2="250" y2="40.5" class="stroke-ink/15" stroke-width="1" />

            <g v-for="(cluster, i) in CLUSTERS" :key="cluster.place">
              <line
                :x1="NODE_X[i] + 0.5" y1="26" :x2="NODE_X[i] + 0.5" y2="40.5"
                class="stroke-ink/25" stroke-width="1"
              />
              <circle :cx="NODE_X[i]" cy="40.5" r="4" class="fill-teal-500" />
              <text
                :x="NODE_X[i]" y="22" text-anchor="middle"
                class="fill-ink font-mono text-[10px] uppercase tracking-[0.14em]"
              >
                {{ cluster.place }}
              </text>
              <text :x="NODE_X[i]" y="62" text-anchor="middle" class="fill-mute font-mono text-[9px] tabular-nums">
                {{ cluster.detail }}
              </text>
            </g>

            <line
              x1="10" y1="78.5" x2="250" y2="78.5"
              class="stroke-ink/15" stroke-width="1" stroke-dasharray="2 4"
            />
          </svg>
        </div>
      </Reveal>
    </div>
  </Section>

  <CTA />
</template>
