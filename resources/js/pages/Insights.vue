<script setup>
import { computed, ref, watch } from 'vue';
import {
  Package, Receipt, Wallet, TrendingUp, RotateCcw, ShoppingBag, Boxes,
  Download, MapPin, PieChart, ArrowRight, LineChart, AlertTriangle, RefreshCw,
} from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, pct } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import AreaTrendChart from '../components/charts/AreaTrendChart.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Pills from '../components/ui/Pills.vue';
import Delta from '../components/ui/Delta.vue';
import Loading from '../components/ui/Loading.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();

/* Pills compares its options by identity, so the values stay strings and the
   query param is cast back to a number on the way out. */
const RANGE_PILLS = [
  { value: '7', label: '7d' },
  { value: '30', label: '30d' },
  { value: '90', label: '90d' },
];

const days = ref(30);
const data = ref(null);
const loading = ref(true);
const exporting = ref(false);
/* Held as state, not just a toast: if the very first load fails there is no
   stale page underneath to fall back on, and a toast that expires in 4s would
   leave the seller staring at an empty screen with nothing to retry. */
const loadError = ref('');

const filters = computed(() => ({ days: days.value }));

function load() {
  loading.value = true;
  loadError.value = '';
  api
    .get('/insights' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => {
      loadError.value = e.message;
      toast.err(e.message);
    })
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

async function exportCsv() {
  exporting.value = true;
  try {
    await downloadCSV('/insights/export' + qs(filters.value), 'insights-by-sku.csv');
    toast.ok('Per-SKU insights exported');
  } catch (e) {
    toast.err(e.message);
  } finally {
    exporting.value = false;
  }
}

const k = computed(() => data.value?.kpis);
const conc = computed(() => data.value?.concentration);

/** Nothing sold in the window — every panel below would be a row of zeroes. */
const isEmpty = computed(() => !!k.value && k.value.orders.value === 0);

/* The KPI band. `prev` is spelled out under each figure because a percentage on
   its own hides the base: +300% on two orders is not news. `invert` marks the
   figures where up is bad. */
const kpis = computed(() => {
  if (!k.value) return [];

  return [
    { icon: Package, label: 'Orders', fmt: num, ...k.value.orders },
    { icon: Receipt, label: 'Gross sales', fmt: inr, ...k.value.gross },
    { icon: Wallet, label: 'Settled amount', fmt: inr, ...k.value.settlement },
    { icon: TrendingUp, label: 'Net profit', fmt: inr, ...k.value.profit },
    { icon: RotateCcw, label: 'Return rate', fmt: (v) => pct(v, 1), invert: true, ...k.value.return_rate },
    { icon: ShoppingBag, label: 'Avg order value', fmt: inr, ...k.value.avg_order_value },
    { icon: Boxes, label: 'SKUs selling', fmt: num, ...k.value.active_skus },
  ];
});

/* AreaTrendChart plots the fixed keys `settlement` and `profit` — the pair the
   dashboard hands it. Gross is what matters against profit here (revenue earned
   vs revenue kept), so it is mapped onto that first series. */
const trendSeries = computed(() =>
  (data.value?.trend ?? []).map((d) => ({ date: d.date, settlement: d.gross, profit: d.profit })),
);

const rankCards = computed(() => [
  {
    title: 'Earning the most',
    items: data.value?.top_skus ?? [],
    empty: 'No SKUs sold in this window yet.',
  },
  {
    title: 'Leaking money',
    items: data.value?.worst_skus ?? [],
    empty: 'Nothing to rank — no SKUs sold in this window.',
  },
]);

/** Bar width for a rank card, relative to the biggest absolute profit in it. */
const rankMax = (items) => Math.max(1, ...items.map((x) => Math.abs(x.profit)));

/** Same idea for the states panel, which ranks on order volume. */
const stateMax = computed(() => Math.max(1, ...(data.value?.states ?? []).map((s) => s.orders)));

/* Herfindahl-Hirschman on its standard 0-10,000 scale. Past 2,500 the book is
   formally "concentrated" — one delisting or stock-out moves the whole month. */
const CONCENTRATED = 2500;

const concentrationNote = computed(() => {
  const c = conc.value;
  if (!c || c.sku_count === 0) return 'No SKUs sold in this window.';

  const five = Math.min(5, c.sku_count);
  const lead = `${num(c.sku_count)} SKU${c.sku_count === 1 ? '' : 's'} sold, and ${five} of them carry ${pct(c.top5_share, 0)} of gross.`;

  if (c.top5_share >= 70) {
    return `${lead} A stock-out or delisting on any one of them takes most of the month with it.`;
  }
  if (c.top5_share >= 40) {
    return `${lead} Worth keeping their stock cover and ratings watched more closely than the rest.`;
  }

  return `${lead} Demand is spread wide enough that no single listing can sink the month.`;
});
</script>

<template>
  <div>
    <PageHead
      eyebrow="Overview"
      title="Seller insights"
      sub="This window against the one before it — what moved, which SKUs moved it, and how much of the business rides on a handful of listings."
    >
      <template #actions>
        <Pills
          :options="RANGE_PILLS"
          :model-value="String(days)"
          @update:model-value="(v) => (days = Number(v))"
        />
        <Button
          v-if="can('export_reports')"
          kind="ghost"
          :icon="Download"
          :busy="exporting"
          @click="exportCsv"
        >
          Export
        </Button>
      </template>
    </PageHead>

    <Loading v-if="loading && !data" label="Comparing the last two periods" />

    <!-- Nothing loaded and the request failed: the toast has already gone, so
         the failure has to live on the page with a way back out of it. A
         failed *refresh* keeps the previous window on screen instead. -->
    <Empty
      v-else-if="loadError && !data"
      :icon="AlertTriangle"
      title="Couldn't load insights"
      :body="loadError"
    >
      <template #action>
        <Button kind="soft" :icon="RefreshCw" :busy="loading" @click="load">Try again</Button>
      </template>
    </Empty>

    <!-- Refreshing on a range switch keeps the old figures on screen, dimmed,
         rather than dropping the page back to a spinner. -->
    <div v-else-if="data" :class="['rise', loading ? 'opacity-60 transition-opacity' : '']">
      <Empty
        v-if="isEmpty"
        :icon="LineChart"
        title="No orders in this window"
        body="Widen the range, or import an orders report — insights need a period to compare against."
      />

      <template v-else>
        <!-- KPI band -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
          <div v-for="kpi in kpis" :key="kpi.label" class="card p-4">
            <div class="flex items-center justify-between">
              <span class="grid h-8 w-8 place-items-center rounded-lg bg-teal-tint text-teal-deep">
                <component :is="kpi.icon" :size="16" />
              </span>
              <Delta :value="kpi.delta" :invert="!!kpi.invert" />
            </div>
            <p class="mt-3 font-display font-bold text-[24px] leading-none num tracking-tight">
              {{ kpi.fmt(kpi.value) }}
            </p>
            <p class="mt-1.5 text-[12.5px] text-sub">{{ kpi.label }}</p>
            <p class="mt-0.5 text-[11.5px] text-sub/80 num">prior period {{ kpi.fmt(kpi.prev) }}</p>
          </div>
        </div>

        <!-- trend -->
        <section class="card p-5 mt-5">
          <div class="flex items-center justify-between mb-4">
            <span class="stub">Daily gross vs profit</span>
            <span class="text-[12px] text-sub num">
              {{ data.range.from }} → {{ data.range.to }}
            </span>
          </div>
          <div class="h-[240px] -ml-3">
            <AreaTrendChart :data="trendSeries" />
          </div>
        </section>

        <!-- winners / losers -->
        <div class="grid md:grid-cols-2 gap-5 mt-5">
          <section v-for="card in rankCards" :key="card.title" class="card p-5">
            <div class="flex items-center justify-between mb-3">
              <span class="stub">{{ card.title }}</span>
              <RouterLink to="/admin/pnl" class="text-[12.5px] text-teal-deep font-medium inline-flex items-center gap-1">
                P&L <ArrowRight :size="13" />
              </RouterLink>
            </div>
            <p v-if="card.items.length === 0" class="text-[13px] text-sub py-6 text-center">{{ card.empty }}</p>
            <div class="space-y-3">
              <div v-for="x in card.items" :key="x.sku">
                <div class="flex justify-between text-[12.5px] mb-1">
                  <span class="truncate pr-3">{{ x.product_name || x.sku }}</span>
                  <!-- Coloured by the row's own sign: the bottom five are not
                       always loss-makers, they are only the least profitable. -->
                  <span :class="['num font-semibold shrink-0', x.profit < 0 ? 'text-loss' : 'text-teal-deep']">
                    {{ inr(x.profit) }}
                  </span>
                </div>
                <div class="h-1.5 rounded-full bg-ink/[.06] overflow-hidden">
                  <div
                    :class="['h-full rounded-full', x.profit < 0 ? 'bg-loss/75' : 'bg-teal/80']"
                    :style="{ width: `${(Math.abs(x.profit) / rankMax(card.items)) * 100}%` }"
                  />
                </div>
                <p class="mt-1 text-[11.5px] text-sub num">
                  {{ x.sku }} · {{ num(x.orders) }} orders · {{ inr(x.gross) }} gross · {{ pct(x.margin, 1) }} margin
                </p>
              </div>
            </div>
          </section>
        </div>

        <!-- geography / concentration -->
        <div class="grid md:grid-cols-2 gap-5 mt-5">
          <section class="card p-5">
            <div class="flex items-center justify-between mb-3">
              <span class="stub">Where you sell</span>
              <span class="inline-flex items-center gap-1 text-[12px] text-sub">
                <MapPin :size="13" /> top {{ data.states.length }}
              </span>
            </div>
            <p v-if="data.states.length === 0" class="text-[13px] text-sub py-6 text-center">
              No delivery states on these orders — the import had no state column.
            </p>
            <div class="space-y-3">
              <div v-for="s in data.states" :key="s.state">
                <div class="flex justify-between text-[12.5px] mb-1">
                  <span class="truncate pr-3">{{ s.state }}</span>
                  <span class="num text-sub shrink-0">{{ num(s.orders) }} orders · {{ inr(s.gross) }}</span>
                </div>
                <div class="h-1.5 rounded-full bg-ink/[.06] overflow-hidden">
                  <div
                    class="h-full rounded-full bg-teal/80"
                    :style="{ width: `${(s.orders / stateMax) * 100}%` }"
                  />
                </div>
              </div>
            </div>
          </section>

          <section class="card p-5">
            <div class="flex items-center justify-between mb-3">
              <span class="stub">Concentration risk</span>
              <Chip :tone="conc.hhi >= CONCENTRATED ? 'warn' : 'mute'" class="num">
                <PieChart :size="12" /> HHI {{ num(conc.hhi) }}
              </Chip>
            </div>

            <p class="font-display font-bold text-[30px] leading-none num tracking-tight mt-4">
              {{ pct(conc.top5_share, 0) }}
            </p>
            <p class="mt-1.5 text-[12.5px] text-sub">of gross comes from your top 5 SKUs</p>

            <div class="h-2 rounded-full bg-ink/[.06] overflow-hidden mt-3">
              <div
                :class="['h-full rounded-full', conc.top5_share >= 70 ? 'bg-loss/75' : conc.top5_share >= 40 ? 'bg-gold/80' : 'bg-teal/80']"
                :style="{ width: `${Math.min(100, Math.max(0, conc.top5_share))}%` }"
              />
            </div>

            <p class="mt-4 text-[13px] text-sub leading-relaxed">{{ concentrationNote }}</p>
            <p class="mt-2 text-[11.5px] text-sub/80">
              HHI squares every SKU's share of gross — under 1,500 is a spread book, over 2,500 is a concentrated one.
            </p>
          </section>
        </div>
      </template>
    </div>
  </div>
</template>
