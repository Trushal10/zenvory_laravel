<script setup>
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import {
  Package, Wallet, TrendingUp, RotateCcw, Boxes, ShieldAlert, ArrowRight, Bell,
} from 'lucide-vue-next';
import { api } from '../lib/api';
import { inr, num, pct, ago } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import LeakMeter from '../components/LeakMeter.vue';
import AreaTrendChart from '../components/charts/AreaTrendChart.vue';
import Chip from '../components/ui/Chip.vue';
import Delta from '../components/ui/Delta.vue';
import Loading from '../components/ui/Loading.vue';
import Empty from '../components/ui/Empty.vue';

const { user, workspace } = useAuth();
const router = useRouter();

const RANGES = [7, 30, 90];

const days = ref(30);
const data = ref(null);
const loading = ref(true);

watch(
  days,
  (d) => {
    loading.value = true;
    api
      .get(`/dashboard?days=${d}`)
      .then((res) => {
        data.value = res;
      })
      .catch((e) => toast.err(e.message))
      .finally(() => {
        loading.value = false;
      });
  },
  { immediate: true },
);

const k = computed(() => data.value?.kpis);
const firstName = computed(() => user.value?.name?.split(' ')[0]);

/** The KPI tiles, in the order the band renders them. */
const kpis = computed(() => {
  if (!k.value) return [];

  return [
    { icon: Package, label: 'Orders', value: num(k.value.orders.value), delta: k.value.orders.delta, to: '/admin/orders' },
    { icon: Wallet, label: 'Settled amount', value: inr(k.value.settlement.value), delta: k.value.settlement.delta, to: '/admin/pnl' },
    {
      icon: TrendingUp, label: 'Net profit', value: inr(k.value.profit.value), delta: k.value.profit.delta, to: '/admin/pnl',
      foot: k.value.profit.estimatedCount
        ? `${k.value.profit.estimatedCount} awaiting settlement (estimated)`
        : 'fully settled',
    },
    { icon: RotateCcw, label: 'Return rate', value: pct(k.value.returnRate.value), delta: k.value.returnRate.delta, invert: true, to: '/admin/returns' },
    { icon: Boxes, label: 'Low-stock SKUs', value: num(k.value.lowStock), to: '/admin/inventory?stock=low', foot: 'at or under reorder point' },
    {
      icon: ShieldAlert, label: 'Recoverable', value: inr(k.value.claimsAtStake), to: '/admin/claims',
      foot: `${num(k.value.openClaims)} open claims · ${inr(k.value.claimsRecovered)} won back`,
    },
  ];
});

/** Bar width for a rank card, relative to the biggest absolute profit in it. */
const rankMax = (items) => Math.max(1, ...items.map((x) => Math.abs(x.profit)));
</script>

<template>
  <Loading v-if="loading && !data" label="Crunching your numbers" />

  <div v-else-if="data" class="rise">
    <PageHead
      eyebrow="Overview"
      :title="`Morning check, ${firstName}`"
      :sub="`${workspace?.name} · last ${data.days} days at a glance.`"
    >
      <template #actions>
        <div class="flex rounded-lg border hairline overflow-hidden bg-card">
          <button
            v-for="r in RANGES"
            :key="r"
            :class="[
              'px-3.5 py-1.5 text-[13px] font-medium transition',
              days === r ? 'bg-ink text-paper' : 'text-sub hover:text-ink',
            ]"
            @click="days = r"
          >
            {{ r }}d
          </button>
        </div>
      </template>
    </PageHead>

    <!-- KPI band -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
      <button
        v-for="kpi in kpis"
        :key="kpi.label"
        :class="['card card-hover p-4 text-left', kpi.to ? 'cursor-pointer' : 'cursor-default']"
        @click="kpi.to ? router.push(kpi.to) : undefined"
      >
        <div class="flex items-center justify-between">
          <span class="grid h-8 w-8 place-items-center rounded-lg bg-teal-tint text-teal-deep">
            <component :is="kpi.icon" :size="16" />
          </span>
          <Delta v-if="kpi.delta !== undefined" :value="kpi.delta" :invert="!!kpi.invert" />
        </div>
        <p class="mt-3 font-display font-bold text-[24px] leading-none num tracking-tight">{{ kpi.value }}</p>
        <p class="mt-1.5 text-[12.5px] text-sub">{{ kpi.label }}</p>
        <p v-if="kpi.foot" class="mt-0.5 text-[11.5px] text-sub/80">{{ kpi.foot }}</p>
      </button>
    </div>

    <!-- Leak meter -->
    <section class="card p-5 mt-5">
      <LeakMeter :waterfall="data.waterfall" />
    </section>

    <!-- trend + alerts -->
    <div class="grid lg:grid-cols-3 gap-5 mt-5">
      <section class="card p-5 lg:col-span-2">
        <div class="flex items-center justify-between mb-4">
          <span class="stub">Daily settlement vs profit</span>
          <span class="text-[12px] text-sub">{{ data.trend.length }} days</span>
        </div>
        <div class="h-[240px] -ml-3">
          <AreaTrendChart :data="data.trend" />
        </div>
      </section>

      <section class="card p-5 flex flex-col">
        <div class="flex items-center justify-between mb-3">
          <span class="stub">Needs attention</span>
          <RouterLink to="/admin/alerts" class="text-[12.5px] text-teal-deep font-medium inline-flex items-center gap-1">
            All alerts <ArrowRight :size="13" />
          </RouterLink>
        </div>
        <div class="space-y-1 -mx-2 flex-1">
          <Empty
            v-if="data.alerts.length === 0"
            :icon="Bell"
            title="All clear"
            body="No alerts right now — Zenvory will flag leaks as they appear."
          />
          <RouterLink
            v-for="a in data.alerts.slice(0, 6)"
            :key="a.id"
            to="/admin/alerts"
            class="flex gap-2.5 rounded-lg px-2 py-2 hover:bg-ink/[.04] transition"
          >
            <span
              :class="[
                'mt-1.5 h-2 w-2 rounded-full shrink-0',
                a.severity === 'critical' ? 'bg-loss pulse-dot' : a.severity === 'warn' ? 'bg-gold' : 'bg-info',
              ]"
            />
            <span class="min-w-0">
              <span :class="['block text-[13px] leading-snug truncate', a.read ? 'text-sub' : 'font-medium']">
                {{ a.title }}
              </span>
              <span class="block text-[11.5px] text-sub/80">{{ ago(a.created_at) }}</span>
            </span>
          </RouterLink>
        </div>
      </section>
    </div>

    <!-- winners / losers / restock -->
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-5 mt-5">
      <section
        v-for="card in [
          { title: 'Earning the most', items: data.winners, tone: 'good', emptyBody: 'No profitable SKUs in this window yet.' },
          { title: 'Leaking money', items: data.losers, tone: 'bad', emptyBody: 'No loss-making SKUs — keep it that way.' },
        ]"
        :key="card.title"
        class="card p-5"
      >
        <div class="flex items-center justify-between mb-3">
          <span class="stub">{{ card.title }}</span>
          <RouterLink to="/admin/pnl" class="text-[12.5px] text-teal-deep font-medium inline-flex items-center gap-1">
            P&L <ArrowRight :size="13" />
          </RouterLink>
        </div>
        <p v-if="card.items.length === 0" class="text-[13px] text-sub py-6 text-center">{{ card.emptyBody }}</p>
        <div class="space-y-3">
          <div v-for="x in card.items" :key="x.sku">
            <div class="flex justify-between text-[12.5px] mb-1">
              <span class="truncate pr-3">{{ x.name || x.sku }}</span>
              <span :class="['num font-semibold shrink-0', card.tone === 'bad' ? 'text-loss' : 'text-teal-deep']">
                {{ inr(x.profit) }}
              </span>
            </div>
            <div class="h-1.5 rounded-full bg-ink/[.06] overflow-hidden">
              <div
                :class="['h-full rounded-full', card.tone === 'bad' ? 'bg-loss/75' : 'bg-teal/80']"
                :style="{ width: `${(Math.abs(x.profit) / rankMax(card.items)) * 100}%` }"
              />
            </div>
          </div>
        </div>
      </section>

      <section class="card p-5">
        <div class="flex items-center justify-between mb-3">
          <span class="stub">Restock soon</span>
          <RouterLink
            to="/admin/inventory?stock=low"
            class="text-[12.5px] text-teal-deep font-medium inline-flex items-center gap-1"
          >
            Inventory <ArrowRight :size="13" />
          </RouterLink>
        </div>
        <p v-if="data.restock.length === 0" class="text-[13px] text-sub py-6 text-center">
          Stock covers demand for now.
        </p>
        <div class="space-y-2.5">
          <div v-for="x in data.restock" :key="x.product_id" class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <p class="text-[13px] font-medium truncate">{{ x.name }}</p>
              <p class="text-[11.5px] text-sub num">
                {{ x.sku }} · {{ x.days_cover }}d cover · sells {{ x.daily_velocity }}/day
              </p>
            </div>
            <Chip tone="warn" class="num shrink-0">+{{ x.suggested_qty }}</Chip>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
