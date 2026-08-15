<script setup>
import { computed, ref, watch } from 'vue';
import { Download, Scale } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, pct } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import ProfitBarChart from '../components/charts/ProfitBarChart.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Money from '../components/ui/Money.vue';
import DateField from '../components/ui/DateField.vue';
import Empty from '../components/ui/Empty.vue';
import Loading from '../components/ui/Loading.vue';

const { can } = useAuth();

const iso = (d) => d.toISOString().slice(0, 10);
const daysBack = (n) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return iso(d);
};

const PRESETS = [
  { label: '7d', days: 7 },
  { label: '30d', days: 30 },
  { label: '90d', days: 90 },
];

const columns = [
  { key: 'sku', label: 'SKU', sortKey: 'sku' },
  { key: 'orders', label: 'Orders', sortKey: 'orders', className: 'text-right' },
  { key: 'returnRate', label: 'Return %', sortKey: 'returnRate', className: 'text-right' },
  { key: 'gross', label: 'Gross', sortKey: 'gross', className: 'text-right' },
  { key: 'fees', label: 'Fees', sortKey: 'fees', className: 'text-right' },
  { key: 'cogs', label: 'COGS', sortKey: 'cogs', className: 'text-right' },
  { key: 'profit', label: 'Profit', sortKey: 'profit', className: 'text-right' },
  { key: 'marginPct', label: 'Margin', sortKey: 'marginPct', className: 'text-right' },
];

const from = ref(daysBack(30));
const to = ref(iso(new Date()));
const summary = ref(null);
const bySku = ref(null);
const byDay = ref(null);
const loading = ref(true);
const sort = ref({ sort: 'profit', dir: 'desc' });

const range = computed(() => qs({ from: from.value, to: to.value }));

watch(
  range,
  (r) => {
    loading.value = true;
    Promise.all([api.get('/pnl/summary' + r), api.get('/pnl/by-sku' + r), api.get('/pnl/by-day' + r)])
      .then(([s, k, d]) => {
        summary.value = s.summary;
        bySku.value = k.items;
        byDay.value = d.items;
      })
      .catch((e) => toast.err(e.message))
      .finally(() => {
        loading.value = false;
      });
  },
  { immediate: true },
);

/* client-side sort — the endpoint returns the full aggregation */
const sortedSkus = computed(() => {
  if (!bySku.value) return null;

  return [...bySku.value].sort((a, b) => {
    const av = a[sort.value.sort] ?? 0;
    const bv = b[sort.value.sort] ?? 0;
    if (typeof av === 'string') return sort.value.dir === 'asc' ? av.localeCompare(bv) : bv.localeCompare(av);
    return sort.value.dir === 'asc' ? av - bv : bv - av;
  });
});

const onSort = (key) => {
  sort.value = { sort: key, dir: sort.value.sort === key && sort.value.dir === 'desc' ? 'asc' : 'desc' };
};

const isPreset = (p) => from.value === daysBack(p.days);

const applyPreset = (p) => {
  from.value = daysBack(p.days);
  to.value = iso(new Date());
};

const signed = (v) => inr(v, { sign: true });
</script>

<template>
  <div>
    <PageHead
      eyebrow="Profit & loss"
      title="The honest number"
      sub="Settlements minus product cost, packaging, and fees — plus whatever claims clawed back. Unsettled orders use an estimate until the payment report lands."
    >
      <template v-if="can('export_reports')" #actions>
        <Button
          kind="ghost"
          :icon="Download"
          @click="downloadCSV('/pnl/export' + range, 'profit-loss.csv').catch((e) => toast.err(e.message))"
        >
          Per order
        </Button>
        <Button
          kind="ghost"
          :icon="Download"
          @click="downloadCSV('/pnl/by-sku/export' + range, 'pnl-by-sku.csv').catch((e) => toast.err(e.message))"
        >
          Per SKU
        </Button>
      </template>
    </PageHead>

    <!-- date range -->
    <div class="flex flex-wrap items-center gap-2 mb-5">
      <button
        v-for="p in PRESETS"
        :key="p.label"
        :class="[
          'rounded-full px-3 py-1.5 text-[12.5px] font-medium border transition',
          isPreset(p) ? 'bg-ink text-paper border-ink' : 'bg-card text-sub hairline hover:text-ink',
        ]"
        @click="applyPreset(p)"
      >
        {{ p.label }}
      </button>
      <DateField v-model="from" class="field !w-auto num text-[13px]" :max="to" />
      <span class="text-sub text-[13px]">to</span>
      <DateField v-model="to" class="field !w-auto num text-[13px]" :min="from" />
    </div>

    <Loading v-if="loading && !summary" label="Crunching the ledger" />

    <template v-else>
      <!-- summary band -->
      <div v-if="summary" class="card p-5 mb-6">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-x-6 gap-y-4">
          <div>
            <p class="text-[11px] text-sub uppercase tracking-wide font-medium">Net profit</p>
            <p class="num font-semibold mt-0.5 text-[22px]"><Money :value="summary.profit" :format="inr" /></p>
          </div>
          <div>
            <p class="text-[11px] text-sub uppercase tracking-wide font-medium">Gross sales</p>
            <p class="num font-semibold mt-0.5 text-[16px]">{{ inr(summary.gross) }}</p>
          </div>
          <div>
            <p class="text-[11px] text-sub uppercase tracking-wide font-medium">Fees</p>
            <p class="num font-semibold mt-0.5 text-[16px]">{{ signed(-summary.fees) }}</p>
          </div>
          <div>
            <p class="text-[11px] text-sub uppercase tracking-wide font-medium">COGS + packaging</p>
            <p class="num font-semibold mt-0.5 text-[16px]">{{ signed(-(summary.cogs + summary.packaging)) }}</p>
          </div>
          <div>
            <p class="text-[11px] text-sub uppercase tracking-wide font-medium">Recovered</p>
            <p class="num font-semibold mt-0.5 text-[16px]">{{ signed(summary.recovered) }}</p>
          </div>
          <div>
            <p class="text-[11px] text-sub uppercase tracking-wide font-medium">
              Orders · {{ pct(summary.returnRate, 0) }} return
            </p>
            <p class="num font-semibold mt-0.5 text-[16px]">{{ num(summary.orders) }}</p>
          </div>
        </div>
        <p v-if="summary.estimatedCount > 0" class="text-[12px] text-sub mt-3.5 pt-3 border-t hairline">
          <Chip tone="warn" class="mr-1.5">~</Chip>
          {{ num(summary.estimatedCount) }} order(s) aren't settled yet — their profit is estimated at the workspace fee
          rate.
        </p>
      </div>

      <!-- daily profit bars -->
      <div v-if="byDay?.length > 0" class="card p-5 mb-6">
        <span class="stub mb-3">Profit by day</span>
        <div class="h-56 mt-3">
          <ProfitBarChart :data="byDay" />
        </div>
      </div>

      <!-- by-SKU table -->
      <DataTable :columns="columns" :rows="sortedSkus" :loading="loading" :sort="sort" sortable @sort="onSort">
        <template #cell-sku="{ row }">
          <div>
            <span class="num font-medium text-[12.5px]">{{ row.sku }}</span>
            <p class="text-[11.5px] text-sub truncate max-w-[190px]">{{ row.name || '—' }}</p>
          </div>
        </template>

        <template #cell-orders="{ row }">
          <span class="num">{{ num(row.orders) }}</span>
        </template>

        <template #cell-returnRate="{ row }">
          <span
            :class="[
              'num',
              row.returnRate >= 25 ? 'text-loss font-medium' : row.returnRate >= 12 ? 'text-gold' : 'text-sub',
            ]"
          >
            {{ pct(row.returnRate, 0) }}
          </span>
        </template>

        <template #cell-gross="{ row }"><span class="num">{{ inr(row.gross) }}</span></template>
        <template #cell-fees="{ row }"><span class="num text-sub">{{ inr(row.fees) }}</span></template>
        <template #cell-cogs="{ row }"><span class="num text-sub">{{ inr(row.cogs) }}</span></template>

        <template #cell-profit="{ row }">
          <Money :value="row.profit" :format="inr" />
        </template>

        <template #cell-marginPct="{ row }">
          <span :class="['num', row.marginPct < 0 ? 'text-loss' : '']">{{ pct(row.marginPct, 1) }}</span>
        </template>

        <template #empty>
          <Empty
            :icon="Scale"
            title="No orders in this range"
            body="Widen the dates, or import an orders report to see per-SKU economics."
          />
        </template>

        <template #footer>
          <span class="text-[12.5px] text-sub">{{ sortedSkus?.length || 0 }} SKUs · sorted by {{ sort.sort }}</span>
        </template>
      </DataTable>
    </template>
  </div>
</template>
