<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Download, PackageSearch, Truck, IndianRupee, Undo2, ShieldQuestion } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, dtFull, ORDER_STATUS, RETURN_STATUS, CLAIM_STATUS, CLAIM_TYPES } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Money from '../components/ui/Money.vue';
import Select from '../components/ui/Select.vue';
import Drawer from '../components/ui/Drawer.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();
const route = useRoute();
const router = useRouter();

const STATUS_PILLS = [
  { value: '', label: 'All' },
  { value: 'shipped', label: 'Shipped' },
  { value: 'delivered', label: 'Delivered' },
  { value: 'return', label: 'Return' },
  { value: 'rto', label: 'RTO' },
  { value: 'exchange', label: 'Exchange' },
  { value: 'cancelled', label: 'Cancelled' },
];

const PAYMENT_OPTIONS = [
  { value: '', label: 'Any payment' },
  { value: 'pending', label: 'Pending' },
  { value: 'settled', label: 'Settled' },
];

const columns = [
  { key: 'sub_order_id', label: 'Sub-order', sortKey: 'sub_order_id' },
  { key: 'order_date', label: 'Date', sortKey: 'order_date' },
  { key: 'sku', label: 'SKU', sortKey: 'sku' },
  { key: 'qty', label: 'Qty', sortKey: 'qty', className: 'text-right' },
  { key: 'status', label: 'Status', sortKey: 'status' },
  { key: 'payment', label: 'Settlement', sortKey: 'settlement_amount', className: 'text-right' },
  { key: 'profit', label: 'Profit', className: 'text-right' },
];

const data = ref(null);
const loading = ref(true);
const page = ref(1);
const sort = ref({ sort: 'order_date', dir: 'desc' });
const status = ref(route.query.status || '');
const payment = ref(route.query.payment || '');
const query = ref(route.query.q || '');
const detail = ref(null); // { item, returns, claims }

const filters = computed(() => ({
  page: page.value,
  limit: 25,
  sort: sort.value.sort,
  dir: sort.value.dir,
  status: status.value,
  payment: payment.value,
  q: query.value,
}));

watch(
  filters,
  (f) => {
    loading.value = true;
    api
      .get('/orders' + qs(f))
      .then((d) => {
        data.value = d;
      })
      .catch((e) => toast.err(e.message))
      .finally(() => {
        loading.value = false;
      });
  },
  { immediate: true, deep: true },
);

/* Arriving via /admin/orders?id=… (from an alert) opens that order's drawer;
   ?q=… seeds the search box. */
watch(
  () => route.query,
  (q) => {
    if (q.id) openDetail(q.id);
    if (q.q !== undefined && q.q !== query.value) {
      query.value = q.q;
      page.value = 1;
    }
  },
  { immediate: true },
);

function openDetail(id) {
  api
    .get(`/orders/${id}`)
    .then((d) => {
      detail.value = d;
    })
    .catch((e) => toast.err(e.message));
}

function closeDetail() {
  detail.value = null;
  if (route.query.id) {
    const q = { ...route.query };
    delete q.id;
    router.replace({ query: q });
  }
}

const onSort = (key) => {
  sort.value = { sort: key, dir: sort.value.sort === key && sort.value.dir === 'desc' ? 'asc' : 'desc' };
};

const exportCsv = () =>
  downloadCSV('/orders/export' + qs({ status: status.value, payment: payment.value, q: query.value }), 'orders.csv')
    .catch((e) => toast.err(e.message));

/* ---- drawer: the full money trail for one order ---- */
const o = computed(() => detail.value?.item);
const eco = computed(() => o.value?.eco || {});

const ecoRows = computed(() => {
  const e = eco.value;

  return [
    { label: 'Gross (listed × qty)', value: e.gross },
    { label: e.estimated ? 'Est. fees (settlement pending)' : 'Marketplace fees', value: -e.fees },
    { label: 'Product cost', value: -e.cogs },
    { label: 'Packaging', value: -e.packaging },
    ...(e.recovered ? [{ label: 'Claim recovered', value: e.recovered }] : []),
  ];
});

const signed = (v) => inr(v, { sign: true });
</script>

<template>
  <div>
    <PageHead
      eyebrow="Orders"
      title="Every order, end to end"
      sub="Marketplace orders with their settlement, returns, and per-order profit stitched together."
    >
      <template v-if="can('export_reports')" #actions>
        <Button kind="ghost" :icon="Download" @click="exportCsv">Export CSV</Button>
      </template>
    </PageHead>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <Pills
        :options="STATUS_PILLS"
        :model-value="status"
        :counts="data?.statusCounts"
        @update:model-value="
          (v) => {
            status = v;
            page = 1;
          }
        "
      />
      <div class="flex items-center gap-2">
        <Select
          class="!w-auto text-[13px]"
          :model-value="payment"
          :options="PAYMENT_OPTIONS"
          aria-label="Filter by payment status"
          @update:model-value="
            (v) => {
              payment = v;
              page = 1;
            }
          "
        />
        <input
          class="field !w-52 text-[13px]"
          placeholder="Search ID, SKU, state…"
          :value="query"
          @input="
            (e) => {
              query = e.target.value;
              page = 1;
            }
          "
        />
      </div>
    </div>

    <DataTable
      :columns="columns"
      :rows="data?.items"
      :loading="loading"
      :sort="sort"
      sortable
      clickable-rows
      @sort="onSort"
      @row="(row) => openDetail(row.id)"
    >
      <template #cell-sub_order_id="{ row }">
        <div>
          <span class="num font-medium">{{ row.sub_order_id }}</span>
          <p class="text-[11.5px] text-sub truncate max-w-[180px]">{{ row.product_name || '—' }}</p>
        </div>
      </template>

      <template #cell-order_date="{ row }">
        <span class="num">{{ dtFull(row.order_date) }}</span>
      </template>

      <template #cell-sku="{ row }">
        <span class="num text-[12.5px]">{{ row.sku }}</span>
      </template>

      <template #cell-qty="{ row }">
        <span class="num">{{ row.qty }}</span>
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="ORDER_STATUS" :value="row.status" />
      </template>

      <template #cell-payment="{ row }">
        <span v-if="row.payment_status === 'settled'" class="num">{{ inr(row.settlement_amount) }}</span>
        <Chip v-else tone="warn">Pending</Chip>
      </template>

      <template #cell-profit="{ row }">
        <div class="flex items-center justify-end gap-1">
          <Money :value="row.eco?.profit" :format="inr" />
          <span
            v-if="row.eco?.estimated"
            class="text-[10px] text-sub"
            title="Estimated — settlement not received yet"
          >
            est
          </span>
        </div>
      </template>

      <template #empty>
        <Empty
          :icon="PackageSearch"
          title="No orders match"
          body="Try clearing filters — or import your latest orders report from the Import Center."
        />
      </template>

      <template #footer>
        <Pager :page="page" :limit="25" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- detail drawer -->
    <Drawer
      v-if="detail"
      :open="!!detail"
      :title="o.sub_order_id"
      :sub="`${o.product_name || o.sku} · ${dtFull(o.order_date)}`"
      @close="closeDetail"
    >
      <div class="flex flex-wrap gap-1.5 mb-4">
        <StatusChip :meta="ORDER_STATUS" :value="o.status" />
        <Chip :tone="o.payment_status === 'settled' ? 'good' : 'warn'">
          {{ o.payment_status === 'settled' ? `Settled ${dtFull(o.settlement_date)}` : 'Settlement pending' }}
        </Chip>
        <Chip v-if="o.state">{{ o.state }}</Chip>
        <Chip v-if="o.size">Size {{ o.size }}</Chip>
      </div>

      <div class="mb-5">
        <div class="flex items-center gap-1.5 mb-2 text-sub">
          <IndianRupee :size="14" />
          <span class="text-[11.5px] font-semibold uppercase tracking-wide">Economics</span>
        </div>
        <div class="space-y-1.5">
          <div v-for="r in ecoRows" :key="r.label" class="flex items-center justify-between text-[13px]">
            <span class="text-sub">{{ r.label }}</span>
            <Money :value="r.value" :format="signed" :muted="r.value === 0" />
          </div>
        </div>
      </div>

      <div class="mb-5">
        <div class="flex items-center gap-1.5 mb-2 text-sub">
          <Truck :size="14" />
          <span class="text-[11.5px] font-semibold uppercase tracking-wide">Shipment</span>
        </div>
        <div class="flex items-center justify-between text-[13px] py-0.5">
          <span class="text-sub">Qty</span><span>{{ num(o.qty) }}</span>
        </div>
        <div class="flex items-center justify-between text-[13px] py-0.5">
          <span class="text-sub">Listed price</span><span>{{ inr(o.selling_price) }}</span>
        </div>
        <div v-if="o.awb" class="flex items-center justify-between text-[13px] py-0.5">
          <span class="text-sub">AWB</span><span class="num">{{ o.awb }}</span>
        </div>
        <div v-if="o.courier" class="flex items-center justify-between text-[13px] py-0.5">
          <span class="text-sub">Courier</span><span>{{ o.courier }}</span>
        </div>
        <div v-if="o.settlement_amount !== null" class="flex items-center justify-between text-[13px] py-0.5">
          <span class="text-sub">Settlement</span><span>{{ inr(o.settlement_amount) }}</span>
        </div>
      </div>

      <div class="mb-5">
        <div class="flex items-center gap-1.5 mb-2 text-sub">
          <Undo2 :size="14" />
          <span class="text-[11.5px] font-semibold uppercase tracking-wide">
            Returns ({{ detail.returns.length }})
          </span>
        </div>
        <p v-if="detail.returns.length === 0" class="text-[12.5px] text-sub">No return recorded for this order.</p>
        <div v-for="ret in detail.returns" :key="ret.id" class="rounded-lg border hairline p-3 mb-2 last:mb-0">
          <div class="flex items-center justify-between">
            <span class="text-[12.5px] font-medium capitalize">{{ ret.return_type }} return</span>
            <StatusChip :meta="RETURN_STATUS" :value="ret.status" />
          </div>
          <!-- Each clause carries its own leading " · ", so nothing may add a
               second space between them — JSX dropped these newlines. -->
          <p class="text-[12px] text-sub mt-1"
            >Initiated {{ dtFull(ret.initiated_date)
            }}<template v-if="ret.expected_date"> · expected {{ dtFull(ret.expected_date) }}</template
            ><template v-if="ret.received_date"> · received {{ dtFull(ret.received_date) }}</template
          ></p>
          <p v-if="ret.reason" class="text-[12px] text-sub mt-0.5">Reason: {{ ret.reason }}</p>
          <Chip v-if="ret.restocked" tone="good" class="mt-1.5">Restocked</Chip>
        </div>
      </div>

      <div class="mb-5">
        <div class="flex items-center gap-1.5 mb-2 text-sub">
          <ShieldQuestion :size="14" />
          <span class="text-[11.5px] font-semibold uppercase tracking-wide">
            Claims ({{ detail.claims.length }})
          </span>
        </div>
        <p v-if="detail.claims.length === 0" class="text-[12.5px] text-sub">No claims raised on this order.</p>
        <div v-for="c in detail.claims" :key="c.id" class="rounded-lg border hairline p-3 mb-2 last:mb-0">
          <div class="flex items-center justify-between">
            <span class="text-[12.5px] font-medium">{{ CLAIM_TYPES[c.type] || c.type }}</span>
            <StatusChip :meta="CLAIM_STATUS" :value="c.status" />
          </div>
          <!-- As above: the " · " belongs to each clause, not to the markup. -->
          <p class="text-[12px] text-sub mt-1"
            >Claimed {{ inr(c.amount)
            }}<template v-if="c.recovered !== null && c.recovered !== undefined">
              · recovered {{ inr(c.recovered) }}</template
            ><template v-if="c.deadline"> · deadline {{ dtFull(c.deadline) }}</template
          ></p>
        </div>
      </div>

      <template #footer>
        <div class="flex items-center justify-between">
          <span class="text-[12.5px] text-sub">Net for this order</span>
          <span class="num font-semibold text-[16px]">
            <Money :value="eco.profit" :format="inr" />
            <span v-if="eco.estimated" class="text-[10.5px] text-sub font-normal ml-1">estimated</span>
          </span>
        </div>
      </template>
    </Drawer>
  </div>
</template>
