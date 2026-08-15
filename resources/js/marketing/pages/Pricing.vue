<script setup>
import { CONTENT } from '../lib/content';
import { inr } from '../lib/money';
import { useSeo } from '../composables/useSeo';
import Container from '../components/ui/Container.vue';
import Section from '../components/ui/Section.vue';
import SectionHead from '../components/ui/SectionHead.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Reveal from '../components/ui/Reveal.vue';
import PricingSection from '../components/sections/Pricing.vue';
import Accordion from '../components/sections/Accordion.vue';
import CTA from '../components/sections/CTA.vue';

/* ------------------------------------------------------------------ *
 * PRICING PAGE
 * A compact masthead — the page's only <h1> over a mono index of the four plans
 * — then the pricing section itself, the plan questions, and the closing band.
 * Every rupee on this page is derived from CONTENT.pricing.plans through inr();
 * nothing is typed twice.
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const { plans, eyebrow, faqs } = CONTENT.pricing;

const JSON_LD = {
  '@context': 'https://schema.org',
  '@graph': [
    {
      '@type': 'Product',
      '@id': `${SITE}/pricing#product`,
      name: CONTENT.brand.name,
      description: CONTENT.brand.tagline,
      brand: { '@type': 'Brand', name: CONTENT.brand.name },
      offers: CONTENT.pricing.plans.map((plan) => ({
        '@type': 'Offer',
        name: plan.name,
        description: plan.tagline,
        price: plan.price,
        priceCurrency: 'INR',
        url: `${SITE}/pricing`,
        availability: 'https://schema.org/InStock',
      })),
    },
    {
      '@type': 'FAQPage',
      '@id': `${SITE}/pricing#faq`,
      mainEntity: CONTENT.pricing.faqs.map((item) => ({
        '@type': 'Question',
        name: item.q,
        acceptedAnswer: { '@type': 'Answer', text: item.a },
      })),
    },
  ],
};

useSeo({
  title: `Pricing — ${CONTENT.brand.name}`,
  description: CONTENT.pricing.lede,
  path: '/pricing',
  jsonLd: JSON_LD,
});
</script>

<template>
  <!-- ── masthead ───────────────────────────────────────────────── -->
  <header class="bg-paper pb-12 pt-14 sm:pb-16 sm:pt-20 lg:pt-24">
    <Container>
      <Reveal>
        <Eyebrow>{{ CONTENT.brand.name }}</Eyebrow>
      </Reveal>

      <Reveal :delay="0.05">
        <h1 class="mt-6 font-display text-pageTitle font-semibold text-balance text-ink">{{ eyebrow }}</h1>
      </Reveal>

      <!-- The index line: four plans read across, the way a rate card opens
           before the detail underneath it. -->
      <Reveal :delay="0.1">
        <div class="mt-9">
          <span class="zv-rule" aria-hidden="true" />
          <ul class="flex flex-wrap items-baseline gap-x-8 gap-y-3.5 py-5">
            <li v-for="plan in plans" :key="plan.id" class="flex items-baseline gap-2.5">
              <span class="font-mono text-[11px] uppercase leading-none tracking-[0.16em] text-sub">
                {{ plan.name }}
              </span>
              <span class="font-mono text-[1.0625rem] leading-none tabular-nums text-ink">
                {{ inr(plan.price) }}<span class="text-[0.8125rem] text-sub">{{ plan.period }}</span>
              </span>
            </li>
          </ul>
          <span class="zv-rule" aria-hidden="true" />
        </div>
      </Reveal>
    </Container>
  </header>

  <PricingSection />

  <!-- ── the questions that come before a card does ─────────────── -->
  <Section id="plan-questions" tone="paper">
    <SectionHead
      :eyebrow="CONTENT.faq.eyebrow"
      title="What sellers ask before they pick a plan."
      lede="Limits, switching and what happens on the day you cross one."
    />
    <Accordion :items="faqs" />
  </Section>

  <CTA />
</template>
