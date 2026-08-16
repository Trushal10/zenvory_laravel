<script setup>
import { computed, ref, watch } from 'vue';
import { Download, RefreshCw, CheckCheck, EyeOff, Trash2, Link2, AlertTriangle } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { num, ago, MAPPING_STATUS } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Select from '../components/ui/Select.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();

const STATUS_PILLS = [
  { value: 'needs_mapping', label: 'Needs mapping' },
  { value: 'mapped', label: 'Mapped' },
  { value: 'ignored', label: 'Ignored' },
  { value: '', label: 'All' },
];

const columns = [
  { key: 'marketplace_sku', label: 'Marketplace SKU', sortKey: 'marketplace_sku' },
  { key: 'match', label: 'Matched / suggested' },
  { key: 'seen_count', label: 'Orders', sortKey: 'seen_count', className: 'text-right' },
  { key: 'status', label: 'Status', sortKey: 'status' },
  { key: 'actions', label: '', className: 'text-right' },
];

const data = ref(null);
const loading = ref(true);
const page = ref(1);
/* The SKU sitting on the most uncosted order lines is the one worth mapping
   first, so the list opens on the work queue sorted by volume. */
const sort = ref({ sort: 'seen_count', dir: 'desc' });
const status = ref('needs_mapping');
const query = ref('');
const products = ref([]);

/* `busy` locks the whole page while a mutation is in flight; `pending` names the
   control that should spin — a row id, 'scan' or 'bulk'. Without the second one
   every button in every row would spin for a single accept. */
const busy = ref(false);
const pending = ref('');

const filters = computed(() => ({
  page: page.value,
  limit: 25,
  sort: sort.value.sort,
  dir: sort.value.dir,
  status: status.value,
  q: query.value,
}));

function load() {
  loading.value = true;
  api
    .get('/mapping' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

const onSort = (key) => {
  sort.value = { sort: key, dir: sort.value.sort === key && sort.value.dir === 'desc' ? 'asc' : 'desc' };
};

/* Every row's picker offers the same catalogue, so it is fetched once for the
   page rather than per row — and only for someone who can actually map. */
if (can('manage_mapping')) {
  api
    .get('/products' + qs({ limit: 200, sort: 'sku', dir: 'asc' }))
    .then((d) => {
      products.value = d.items;
    })
    .catch((e) => toast.err(e.message));
}

const productOptions = computed(() => [
  { value: '', label: 'Map to…' },
  ...products.value.map((p) => ({ value: p.id, label: `${p.sku} — ${p.name}` })),
]);

async function act(fn, okMsg, key = '') {
  busy.value = true;
  pending.value = key;
  try {
    const out = await fn();
    toast.ok(typeof okMsg === 'function' ? okMsg(out) : okMsg);
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
    pending.value = '';
  }
}

const plural = (n, word) => `${num(n)} ${word}${n === 1 ? '' : 's'}`;

/* The back-fill is the whole point of accepting, so the count of repaired order
   lines is what the toast leads with. */
const acceptedMsg = (sku, filled) =>
  filled > 0 ? `${sku} mapped — ${plural(filled, 'past order')} back-filled` : `${sku} mapped — no past orders to fill`;

const acceptRow = (row, productId) =>
  productId
    ? act(
        () => api.post(`/mapping/${row.id}/accept`, { product_id: productId }),
        (out) => acceptedMsg(row.marketplace_sku, out.orders_filled),
        row.id,
      )
    : undefined;

const scan = () =>
  act(
    () => api.post('/mapping/scan'),
    (out) =>
      out.found === 0
        ? 'Scan done — every order line already points at a SKU'
        : `Scan done — ${plural(out.found, 'unmapped SKU')}, ${num(out.created)} new`,
    'scan',
  );

/* An exact fold ('SAR_RED_M' against 'sar-red-m') is the one case where the
   suggestion carries no judgement, so those are the only ones offered in bulk —
   from the page in front of the seller, not the whole table. */
const perfect = computed(() =>
  (data.value?.items || []).filter((r) => r.status === 'needs_mapping' && r.suggestion?.score === 100),
);

async function acceptPerfect() {
  busy.value = true;
  pending.value = 'bulk';
  let mapped = 0;
  let filled = 0;

  try {
    /* Sequentially, not Promise.all: each accept runs a transaction that
       rewrites order rows, and a failure half-way needs to say how far it got
       rather than leaving twenty parallel requests to sort themselves out. */
    for (const row of perfect.value) {
      const out = await api.post(`/mapping/${row.id}/accept`, { product_id: row.suggestion.product_id });
      mapped += 1;
      filled += out.orders_filled || 0;
    }
    toast.ok(`${plural(mapped, 'SKU')} mapped — ${plural(filled, 'past order')} back-filled`);
  } catch (e) {
    toast.err(mapped ? `${e.message} — ${plural(mapped, 'SKU')} mapped before it stopped` : e.message);
  } finally {
    busy.value = false;
    pending.value = '';
    load(); // a run that stopped part-way still changed the list
  }
}

const exportCsv = () =>
  downloadCSV('/mapping/export' + qs({ status: status.value, q: query.value }), 'sku-mappings.csv').catch((e) =>
    toast.err(e.message),
  );

const scoreTone = (s) => (s >= 100 ? 'good' : s >= 80 ? 'info' : 'warn');
</script>

<template>
  <div>
    <PageHead
      eyebrow="Listings"
      title="Mapping"
      sub="Marketplaces mangle your SKUs. Point each one at the right product and Zenvory back-fills every past order behind it — and every future import of that SKU links straight to the same product, so old months get their cost price and new ones keep it."
    >
      <template #actions>
        <Button v-if="can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">Export</Button>
        <Button
          v-if="can('manage_mapping')"
          kind="ghost"
          :icon="RefreshCw"
          :busy="pending === 'scan'"
          :disabled="busy"
          @click="scan"
        >
          Scan orders
        </Button>
        <Button
          v-if="can('manage_mapping') && perfect.length > 0"
          :icon="CheckCheck"
          :busy="pending === 'bulk'"
          :disabled="busy"
          @click="acceptPerfect"
        >
          Accept {{ perfect.length }} match{{ perfect.length === 1 ? '' : 'es' }}
        </Button>
      </template>
    </PageHead>

    <div
      v-if="data?.unmapped"
      class="rounded-lg border border-gold/40 bg-gold/10 px-4 py-3 text-[13px] mb-5 flex items-start gap-2"
    >
      <AlertTriangle :size="14" class="mt-0.5 shrink-0" />
      <span>
        <span class="num font-semibold">{{ num(data.unmapped) }}</span>
        marketplace SKU{{ data.unmapped === 1 ? '' : 's' }} on your orders have no product behind them. Those lines
        carry no cost price, so their profit shows as gross revenue until they are mapped.
      </span>
    </div>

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
      <input
        class="field !w-56 text-[13px]"
        placeholder="Search SKU, product…"
        :value="query"
        @input="
          (e) => {
            query = e.target.value;
            page = 1;
          }
        "
      />
    </div>

    <DataTable :columns="columns" :rows="data?.items" :loading="loading" :sort="sort" sortable @sort="onSort">
      <template #cell-marketplace_sku="{ row }">
        <div>
          <span class="num font-medium text-[12.5px]">{{ row.marketplace_sku }}</span>
          <p class="text-[11.5px] text-sub">
            seen {{ num(row.seen_count) }}× · {{ ago(row.last_seen) || 'no order date' }}
          </p>
        </div>
      </template>

      <template #cell-match="{ row }">
        <!-- A decided row shows what it actually points at; only an undecided
             one shows the fuzzy match, with the score saying how far to trust it. -->
        <div v-if="row.product_sku" class="flex items-center gap-1.5">
          <Chip tone="good" class="num">{{ row.product_sku }}</Chip>
          <span class="text-[11.5px] text-sub truncate max-w-[150px]">{{ row.product_name }}</span>
        </div>
        <div v-else-if="row.suggestion" class="flex items-center gap-1.5">
          <Chip tone="info" class="num" :title="row.suggestion.name">{{ row.suggestion.sku }}</Chip>
          <Chip :tone="scoreTone(row.suggestion.score)">{{ row.suggestion.score }}%</Chip>
        </div>
        <span v-else class="text-[12.5px] text-sub">No close match</span>
      </template>

      <template #cell-seen_count="{ row }">
        <div>
          <span class="num">{{ num(row.seen_count) }}</span>
          <p v-if="row.orders_filled > 0" class="text-[11.5px] text-sub">{{ num(row.orders_filled) }} back-filled</p>
        </div>
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="MAPPING_STATUS" :value="row.status" />
      </template>

      <template #cell-actions="{ row }">
        <div v-if="can('manage_mapping')" class="flex items-center justify-end gap-1.5" @click.stop>
          <!-- Picking a product IS the accept: there is nothing else to confirm,
               and the toast reports how much history it repaired. -->
          <Select
            v-if="row.status !== 'mapped'"
            class="!w-auto text-[13px]"
            model-value=""
            :options="productOptions"
            :disabled="busy"
            :aria-label="`Map ${row.marketplace_sku} to a product`"
            @update:model-value="(v) => acceptRow(row, v)"
          />
          <Button
            v-if="row.status === 'needs_mapping'"
            kind="bare"
            size="sm"
            :icon="EyeOff"
            title="Ignore this SKU — stop suggesting matches for it"
            :busy="pending === row.id"
            :disabled="busy"
            @click="act(() => api.post(`/mapping/${row.id}/ignore`), `${row.marketplace_sku} ignored`, row.id)"
          />
          <Button
            v-else
            kind="bare"
            size="sm"
            :icon="Trash2"
            title="Delete this mapping — back-filled orders keep their product"
            :busy="pending === row.id"
            :disabled="busy"
            @click="act(() => api.del(`/mapping/${row.id}`), 'Mapping deleted', row.id)"
          />
        </div>
      </template>

      <template #empty>
        <Empty
          :icon="Link2"
          :title="status === 'needs_mapping' ? 'Nothing left to map' : 'No SKU mappings yet'"
          :body="
            status === 'needs_mapping'
              ? 'Every marketplace SKU on your orders already points at a product. Scan again after your next import.'
              : 'Scan your orders to pull out the marketplace SKUs that arrived without ever matching a product.'
          "
        >
          <template v-if="can('manage_mapping')" #action>
            <Button :icon="RefreshCw" :busy="pending === 'scan'" :disabled="busy" @click="scan">Scan orders</Button>
          </template>
        </Empty>
      </template>

      <template #footer>
        <Pager :page="page" :limit="25" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>
  </div>
</template>
