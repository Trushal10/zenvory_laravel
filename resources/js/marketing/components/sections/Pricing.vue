<script setup>
import { Check } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import { inr } from '../../lib/money';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Card from '../ui/Card.vue';
import Chip from '../ui/Chip.vue';
import Button from '../ui/Button.vue';
import Reveal from '../ui/Reveal.vue';
import Ledgered from '../ui/Ledgered.vue';

/* ------------------------------------------------------------------ *
 * PRICING
 * Four plans on the recto, then the same four read down a matrix — a price list
 * and its ledger. Every figure comes from CONTENT and every rupee goes through
 * inr(); nothing here is typed twice.
 * ------------------------------------------------------------------ */

const { eyebrow, title, lede, note, plans, comparison } = CONTENT.pricing;
const rows = comparison?.rows ?? [];

/* content.js was written before the auth routes existed, so its CTAs still point
 * at /contact. A plan whose label starts an account lands on /register; a genuine
 * "talk to us" plan keeps /contact. Reading the label rather than the stale `to`
 * means this stays correct after content.js is updated. */
const START = /\b(start|sign\s?up|get started|try)\b/i;
const planHref = (plan) => (START.test(plan.cta || '') ? '/register' : '/contact');

/* Two strings the copy deck has no key for: plans carry `popular: true` but no
 * badge label, and Free carries an empty `period`. Both reported upstream. */
const POPULAR_BADGE = 'Most popular';
const NO_PERIOD = 'forever';

const INCLUDED = 'included';

/** How one comparison cell should render: a dash, a tick, a tick plus text, or plain text. */
function cell(value) {
  const text = typeof value === 'string' ? value.trim() : '';

  if (!text || text === '—') return { kind: 'empty' };
  if (text === INCLUDED) return { kind: 'tick' };
  if (text.startsWith(`${INCLUDED} `)) {
    return { kind: 'tick-text', rest: text.slice(INCLUDED.length).replace(/^[\s·]+/, '') };
  }

  return { kind: 'text', text };
}
</script>

<template>
  <Section id="pricing" tone="paper">
    <SectionHead :eyebrow="eyebrow" :title="title" :lede="lede" />

    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <Reveal v-for="(plan, i) in plans" :key="plan.id" :delay="i * 0.06" class="h-full">
        <Card
          :tone="plan.popular ? 'tint' : 'card'"
          :class="[
            /* Nothing clips on this card: the badge sits on the top border and
               has to be allowed out. pt-9 keeps it clear of the plan name. */
            'relative flex h-full flex-col px-5 pb-6 pt-9 sm:px-6',
            plan.popular ? 'shadow-lift ring-1 ring-teal-500/40 lg:z-10 lg:scale-[1.03]' : '',
          ]"
        >
          <span v-if="plan.popular" class="absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap">
            <Chip tone="gold">{{ POPULAR_BADGE }}</Chip>
          </span>

          <h3 class="font-display text-h3 font-semibold text-ink">{{ plan.name }}</h3>

          <p class="mt-4 flex items-baseline gap-1.5">
            <span class="font-mono text-[2rem] font-medium leading-none tracking-[-0.02em] tabular-nums text-ink">
              {{ inr(plan.price) }}
            </span>
            <span class="text-sm text-sub">{{ plan.period || NO_PERIOD }}</span>
          </p>

          <!-- A floor under the tagline so the four CTAs land on one line across
               the row once the cards sit side by side. -->
          <p class="mt-4 text-sm leading-relaxed text-sub sm:min-h-[4.5rem]">
            <Ledgered :text="plan.tagline" />
          </p>

          <Button :to="planHref(plan)" :variant="plan.popular ? 'primary' : 'ghost'" class="mt-6 w-full">
            {{ plan.cta }}
          </Button>

          <span class="zv-rule mt-7" aria-hidden="true" />

          <ul class="mt-6 space-y-3.5">
            <li v-for="feature in plan.features" :key="feature" class="flex gap-3">
              <Check :size="20" :stroke-width="1.75" class="shrink-0 text-teal-500" aria-hidden="true" />
              <span class="text-sm leading-relaxed text-sub"><Ledgered :text="feature" /></span>
            </li>
          </ul>
        </Card>
      </Reveal>
    </div>

    <p class="mx-auto mt-12 max-w-[64ch] text-center text-sm leading-relaxed text-sub">
      <Ledgered :text="note" />
    </p>

    <Reveal v-if="rows.length" :delay="0.05">
      <!-- Scrolls inside itself and takes focus, so the matrix is reachable from
           the keyboard on a narrow screen. The label column stays pinned to the
           left while the plan columns move under it. -->
      <div role="region" :aria-label="eyebrow" tabindex="0" class="scroll-slim mt-16 overflow-x-auto sm:mt-20">
        <table class="w-full min-w-[44rem] border-separate border-spacing-0 text-left text-sm">
          <caption class="sr-only">{{ title }}</caption>

          <thead>
            <tr>
              <th
                scope="col"
                class="sticky left-0 z-20 w-[10.5rem] min-w-[10.5rem] border-b border-r border-ink/10 bg-paper pb-3 pr-4 text-left sm:w-[14rem] sm:min-w-[14rem]"
              >
                <span class="sr-only">Feature</span>
              </th>
              <th
                v-for="plan in plans"
                :key="plan.id"
                scope="col"
                :class="[
                  'border-b border-ink/10 px-4 pb-3 text-left font-mono text-[11px] font-medium uppercase tracking-[0.14em]',
                  plan.popular ? 'bg-teal-50/60 text-teal-700' : 'text-sub',
                ]"
              >
                {{ plan.name }}
              </th>
            </tr>
          </thead>

          <tbody>
            <tr v-for="row in rows" :key="row.label">
              <th
                scope="row"
                class="sticky left-0 z-10 border-b border-r border-ink/10 bg-paper py-3.5 pr-4 text-left align-top font-medium text-ink"
              >
                {{ row.label }}
              </th>
              <td
                v-for="(value, i) in row.values"
                :key="plans[i]?.id ?? `col-${i}`"
                :class="[
                  'border-b border-ink/10 px-4 py-3.5 align-top leading-relaxed text-sub',
                  plans[i]?.popular ? 'bg-teal-50/60' : '',
                ]"
              >
                <template v-if="cell(value).kind === 'empty'">
                  <span aria-hidden="true" class="font-mono text-mute">—</span>
                  <span class="sr-only">Not included</span>
                </template>

                <template v-else-if="cell(value).kind === 'tick'">
                  <Check :size="20" :stroke-width="1.75" class="shrink-0 text-teal-500" aria-hidden="true" />
                  <span class="sr-only">Included</span>
                </template>

                <span v-else-if="cell(value).kind === 'tick-text'" class="inline-flex items-start gap-2">
                  <Check :size="20" :stroke-width="1.75" class="shrink-0 text-teal-500" aria-hidden="true" />
                  <span class="sr-only">Included, </span>
                  <span><Ledgered :text="cell(value).rest" /></span>
                </span>

                <Ledgered v-else :text="cell(value).text" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </Reveal>
  </Section>
</template>
