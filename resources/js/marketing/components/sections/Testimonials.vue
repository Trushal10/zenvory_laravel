<script setup>
import { Info } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import Reveal from '../ui/Reveal.vue';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Ledgered from '../ui/Ledgered.vue';

/* ------------------------------------------------------------------ *
 * FROM SELLERS — a verso (ink) page.
 * The disclosure sits directly under the heading, at readable size, in light
 * text on ink. These accounts are illustrative and the page says so before it
 * says anything else.
 * ------------------------------------------------------------------ */

const { testimonials } = CONTENT;
const items = Array.isArray(testimonials?.items) ? testimonials.items : [];
const last = items.length - 1;
</script>

<template>
  <Section tone="ink">
    <SectionHead :eyebrow="testimonials.eyebrow" :title="testimonials.title" tone="dark" />

    <!-- Pulled up under the heading, and never animated in — a disclosure that
         depends on a scroll trigger to become visible is a hidden one. -->
    <div class="-mt-7 mb-12 flex max-w-[68ch] items-start gap-3 sm:-mt-10 sm:mb-16">
      <Info class="mt-0.5 h-5 w-5 shrink-0 text-gold-300" :stroke-width="1.75" aria-hidden="true" />
      <p class="text-[0.9375rem] leading-relaxed text-paper/80">{{ testimonials.disclosure }}</p>
    </div>

    <div class="grid grid-cols-1 gap-10 sm:gap-12 lg:grid-cols-3 lg:gap-0">
      <Reveal
        v-for="(item, i) in items"
        :key="item.name"
        as="figure"
        :delay="i * 0.08"
        :class="[
          'relative flex flex-col',
          i > 0 ? 'border-t border-paper/15 pt-10 sm:pt-12 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-8' : '',
          i < last ? 'lg:pr-8' : '',
        ]"
      >
        <span aria-hidden="true" class="-ml-1 block font-display text-[3.25rem] font-semibold leading-[0.7] text-teal-300">
          &ldquo;
        </span>

        <!-- flex-1 only bites in the 3-up row, where it drops every rule and
             attribution onto the same baseline. Single column is unaffected. -->
        <blockquote class="mt-4 flex-1">
          <p class="font-display text-[1.1875rem] leading-[1.55] text-paper sm:text-[1.25rem]">
            <Ledgered :text="item.quote" />
          </p>
        </blockquote>

        <span class="zv-rule mt-6" />

        <figcaption class="mt-5">
          <div class="flex items-center gap-3.5">
            <span
              aria-hidden="true"
              class="grid h-11 w-11 shrink-0 place-items-center rounded-lg border border-paper/20 bg-paper/5 font-mono text-[13px] tracking-[0.08em] text-teal-100"
            >
              {{ item.initials }}
            </span>
            <span class="min-w-0">
              <span class="block text-[0.9375rem] font-medium leading-snug text-paper">{{ item.name }}</span>
              <span class="mt-0.5 block text-[13px] leading-snug text-paper/70">
                {{ item.role }} · {{ item.city }}
              </span>
            </span>
          </div>

          <!-- The outcome marker. A local variant rather than the shared <Chip>,
               because every Chip tone is a light ground — on this ink page the
               whole type system is light-on-dark, and a white pill would be the
               one inverted object on the spread. -->
          <span class="mt-5 block">
            <span
              class="inline-flex max-w-full items-center rounded-full border border-teal-300/30 bg-teal-300/10 px-3 py-1.5 font-mono text-[11px] uppercase leading-[1.5] tracking-[0.12em] tabular-nums text-teal-100"
            >
              {{ item.outcome }}
            </span>
          </span>
        </figcaption>
      </Reveal>
    </div>
  </Section>
</template>
