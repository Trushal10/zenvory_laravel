<script setup>
import { CONTENT } from '../lib/content';
// Aliased: `SITE` below is this page's canonical origin, a different thing.
import { SITE as SUPPORT } from '../lib/site';
import { useSeo } from '../composables/useSeo';
import Hero from '../components/sections/Hero.vue';
import ProblemStrip from '../components/sections/ProblemStrip.vue';
import HowItWorks from '../components/sections/HowItWorks.vue';
import Features from '../components/sections/Features.vue';
import Benefits from '../components/sections/Benefits.vue';
import UseCases from '../components/sections/UseCases.vue';
import Screens from '../components/sections/Screens.vue';
import Testimonials from '../components/sections/Testimonials.vue';
import Pricing from '../components/sections/Pricing.vue';
import FAQ from '../components/sections/FAQ.vue';
import CTA from '../components/sections/CTA.vue';

const SITE = 'https://zenvory.in';

const JSON_LD = {
  '@context': 'https://schema.org',
  '@graph': [
    {
      '@type': 'Organization',
      '@id': `${SITE}/#organization`,
      name: CONTENT.brand.name,
      url: `${SITE}/`,
      description: CONTENT.brand.tagline,
      areaServed: 'IN',
      contactPoint: [
        {
          '@type': 'ContactPoint',
          contactType: 'customer support',
          email: SUPPORT.email,
          availableLanguage: CONTENT.contact.languages,
        },
      ],
    },
    {
      '@type': 'WebSite',
      '@id': `${SITE}/#website`,
      name: CONTENT.brand.name,
      url: `${SITE}/`,
      inLanguage: 'en-IN',
      publisher: { '@id': `${SITE}/#organization` },
    },
    {
      '@type': 'FAQPage',
      '@id': `${SITE}/#faq`,
      mainEntity: CONTENT.faq.items.map((item) => ({
        '@type': 'Question',
        name: item.q,
        acceptedAnswer: { '@type': 'Answer', text: item.a },
      })),
    },
  ],
};

useSeo({
  title: `${CONTENT.brand.name} — ${CONTENT.hero.eyebrow}`,
  description: CONTENT.brand.tagline,
  path: '/',
  jsonLd: JSON_LD,
});
</script>

<template>
  <Hero />
  <ProblemStrip />
  <HowItWorks />
  <Features />
  <Benefits />
  <UseCases />
  <Screens />
  <Testimonials />
  <Pricing />
  <FAQ />
  <CTA />
</template>
