<script setup>
import { computed } from 'vue';
import { BellRing, Boxes, ReceiptIndianRupee, Scissors, ShieldCheck, Undo2 } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import { inr } from '../../lib/money';
import Section from '../ui/Section.vue';
import SectionHead from '../ui/SectionHead.vue';
import Card from '../ui/Card.vue';
import Chip from '../ui/Chip.vue';
import Reveal from '../ui/Reveal.vue';

/**
 * FEATURES
 * Six cards, one per module. Nothing here is a chart — the only figures on the
 * section are the three lines inside the P&L card.
 */
const { eyebrow, title, lede, items } = CONTENT.features;

/* A closed map, not dynamic property access on the lucide namespace: an icon
 * name that does not exist here fails at render instead of vanishing. */
const ICONS = { ReceiptIndianRupee, Undo2, ShieldCheck, Boxes, Scissors, BellRing };

/* The card that owns the mini-ledger — the per-order P&L one. */
const LEDGER_ICON = 'ReceiptIndianRupee';

/**
 * A three-line extract from the leak ledger, set inside the P&L card. It exists
 * to show the "est" marker doing its job: the net is the figure Zenvory expects,
 * flagged until the settlement lands and overwrites it. Every figure is a
 * CONTENT.leak figure, so it agrees with the meter on the same page.
 *
 * It is an EXTRACT, and it says so. Between the fees line and the total sit
 * three more leak rows (product cost, packaging, claims recovered) that this
 * card has no room for — so the omission is drawn, not implied. Without the
 * elision mark the closing rule would be claiming 1,04,500 − 18,600 = 37,350,
 * and a seller who subtracts would catch us lying on a page about honest
 * arithmetic.
 */
const ledger = computed(() => {
  const rows = Array.isArray(CONTENT.leak?.rows) ? CONTENT.leak.rows : [];
  const gross = rows.find((row) => row.kind === 'gross');
  const fees = rows.find((row) => row.kind === 'out');
  const net = CONTENT.leak?.net;

  if (!gross || !fees || !net) return null;

  return {
    net,
    /* Every row this extract leaves out. Drives the elision mark, so adding a
     * leak row can never leave the ledger quietly claiming a wrong sum. */
    omitted: rows.filter((row) => row !== gross && row !== fees).length,
    lines: [
      { key: 'gross', label: gross.label, amount: inr(gross.value), tone: 'text-ink' },
      { key: 'fees', label: fees.label, amount: inr(fees.value), tone: 'text-loss-700' },
    ],
  };
});
</script>

<template>
  <Section id="features" tone="paper">
    <SectionHead :eyebrow="eyebrow" :title="title" :lede="lede" />

    <ul class="grid gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
      <Reveal v-for="(item, i) in items" :key="item.title" as="li" :delay="(i % 3) * 0.08" class="h-full">
        <Card hover class="flex h-full flex-col p-6 sm:p-7">
          <span
            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl2 border border-teal-500/15 bg-teal-50 text-teal-500"
          >
            <component :is="ICONS[item.icon]" :size="22" :stroke-width="1.75" aria-hidden="true" />
          </span>

          <h3 class="mt-5 font-display text-h3 font-semibold text-ink">{{ item.title }}</h3>

          <p class="mt-3 text-[0.9375rem] leading-relaxed text-sub">{{ item.body }}</p>

          <!-- the mini-ledger, on the P&L card only -->
          <div v-if="item.icon === LEDGER_ICON && ledger" class="mt-auto pt-6" aria-hidden="true">
            <div class="rounded-xl2 border border-ink/10 bg-paper px-4 py-3.5">
              <div v-for="line in ledger.lines" :key="line.key" class="flex items-baseline justify-between gap-3 py-1">
                <span class="min-w-0 font-mono text-[11px] uppercase leading-tight tracking-[0.1em] text-sub">
                  {{ line.label }}
                </span>
                <span :class="['shrink-0 font-mono text-[0.8125rem] tabular-nums', line.tone]">
                  {{ line.amount }}
                </span>
              </div>

              <!-- Lines continue. Punched dots rather than a glyph, so it never
                   depends on the mono face carrying U+22EE. -->
              <span v-if="ledger.omitted > 0" class="my-1.5 flex flex-col gap-[3px] py-0.5">
                <span v-for="d in 3" :key="d" class="h-[2px] w-[2px] rounded-full bg-ink/25" />
              </span>

              <!-- Rule before the total, the way a ledger closes a column. -->
              <span class="zv-rule my-2.5" />

              <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                <span class="min-w-0 font-mono text-[11px] uppercase leading-tight tracking-[0.1em] text-ink">
                  {{ ledger.net.label }}
                </span>
                <span class="flex shrink-0 items-center gap-2">
                  <Chip tone="gold">est</Chip>
                  <span class="font-mono text-[0.875rem] font-medium tabular-nums text-teal-600">
                    {{ inr(ledger.net.value) }}
                  </span>
                </span>
              </div>
            </div>
          </div>
        </Card>
      </Reveal>
    </ul>
  </Section>
</template>
