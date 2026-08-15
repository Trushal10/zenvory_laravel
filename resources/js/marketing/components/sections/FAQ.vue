<script setup>
import { CONTENT } from '../../lib/content';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Reveal from '../ui/Reveal.vue';
import Accordion from './Accordion.vue';

const { eyebrow, title, lede, items } = CONTENT.faq;
</script>

<template>
  <Section id="faq" tone="paper">
    <!-- The head holds the left column and the questions run down the right, so
         the answers keep a readable measure instead of a full-bleed line. -->
    <div class="grid lg:grid-cols-12 lg:gap-x-10">
      <div class="lg:col-span-5 xl:col-span-4">
        <SectionHead :eyebrow="eyebrow" :title="title" :lede="lede" />
      </div>

      <Reveal class="lg:col-span-7 xl:col-span-8">
        <Accordion :items="items" />
      </Reveal>
    </div>
  </Section>
</template>
