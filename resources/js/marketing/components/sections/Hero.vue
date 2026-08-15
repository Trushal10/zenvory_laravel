<script setup>
import { Check } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import { groupIndian } from '../../lib/money';
import Section from '../ui/Section.vue';
import Eyebrow from '../ui/Eyebrow.vue';
import Button from '../ui/Button.vue';
import Reveal from '../ui/Reveal.vue';
import Ledgered from '../ui/Ledgered.vue';
import LeakMeter from './LeakMeter.vue';

/**
 * The recto page, opened on ink. The claim on the left, the month's arithmetic
 * on the right — read one, then check it against the other.
 */
const { hero, benefits } = CONTENT;
const facts = benefits.items.slice(0, 3);
</script>

<template>
  <Section tone="ink" class="pt-28 sm:pt-36 lg:pt-40">
    <div class="grid gap-12 lg:grid-cols-2 lg:items-start lg:gap-14">
      <!-- ── the claim ── -->
      <div>
        <Reveal>
          <Eyebrow tone="dark">{{ hero.eyebrow }}</Eyebrow>
        </Reveal>

        <Reveal :delay="0.05">
          <h1
            class="mt-6 font-display text-[clamp(2.25rem,4.8vw,3.5rem)] font-semibold leading-[1.06] tracking-[-0.03em] text-paper"
          >
            <span class="block">
              <Ledgered :text="hero.title" figure-class="tracking-[-0.02em]" />
            </span>
            <span class="mt-2 block text-teal-300 sm:mt-3">{{ hero.titleAccent }}</span>
          </h1>
        </Reveal>

        <Reveal :delay="0.1">
          <p class="mt-7 max-w-[54ch] text-lede text-paper/70">{{ hero.lede }}</p>
        </Reveal>

        <Reveal :delay="0.15">
          <div class="mt-9 flex flex-wrap items-center gap-3 sm:gap-4">
            <Button :to="hero.primary.to" variant="onDark" size="lg">{{ hero.primary.label }}</Button>
            <Button
              :to="hero.secondary.to"
              variant="ghost"
              size="lg"
              class="!border-paper/25 !bg-transparent !text-paper !shadow-none hover:!border-paper/50 hover:!bg-paper/10 focus-visible:!ring-paper focus-visible:!ring-offset-ink"
            >
              {{ hero.secondary.label }}
            </Button>
          </div>
        </Reveal>

        <Reveal :delay="0.2">
          <p class="mt-6 flex max-w-[50ch] items-start gap-2.5 text-[0.875rem] leading-relaxed text-paper/55">
            <Check class="mt-[0.15em] h-5 w-5 shrink-0 text-teal-300" :stroke-width="1.75" aria-hidden="true" />
            <span>{{ hero.reassurance }}</span>
          </p>
        </Reveal>

        <!-- ── the tally under the claim ── -->
        <Reveal :delay="0.25">
          <div class="mt-10">
            <span class="zv-rule" aria-hidden="true" />
            <dl class="grid grid-cols-1 sm:grid-cols-3">
              <div
                v-for="(fact, i) in facts"
                :key="fact.label"
                :class="[
                  'flex flex-col gap-1.5 py-4 sm:py-5',
                  i > 0 ? 'border-t border-paper/10 sm:border-l sm:border-t-0 sm:pl-5' : '',
                  i < facts.length - 1 ? 'sm:pr-5' : '',
                ]"
              >
                <dt class="font-mono text-[1.0625rem] leading-none tabular-nums text-teal-300">
                  {{ groupIndian(fact.value) }}{{ fact.suffix }}
                </dt>
                <dd class="text-[0.8125rem] leading-snug text-paper/55">{{ fact.label }}</dd>
              </div>
            </dl>
            <span class="zv-rule" aria-hidden="true" />
          </div>
        </Reveal>
      </div>

      <!-- ── the arithmetic ── -->
      <Reveal :delay="0.15" class="lg:pt-2">
        <div class="rounded-xl3 border border-paper/15 bg-paper/5 p-4 sm:p-5">
          <Eyebrow tone="dark">{{ hero.meter.eyebrow }}</Eyebrow>
          <span class="zv-rule mt-4" aria-hidden="true" />

          <LeakMeter class="mt-4" />

          <p class="mt-5 text-[0.875rem] leading-relaxed text-paper/65">
            <Ledgered :text="hero.meter.caption" figure-class="text-gold-300" />
          </p>
          <p class="mt-3 text-[0.75rem] leading-relaxed text-paper/40">{{ hero.meter.note }}</p>
        </div>
      </Reveal>
    </div>
  </Section>
</template>
