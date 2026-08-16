<script setup>
import { computed, ref, watch } from 'vue';
import { AlertTriangle, Download, Landmark, Plus, RefreshCw, Trash2, Wallet } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, dtFull, ORDER_STATUS, PAYOUT_STATUS } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Money from '../components/ui/Money.vue';
import Select from '../components/ui/Select.vue';
import DateField from '../components/ui/DateField.vue';
import Modal from '../components/ui/Modal.vue';
import Field from '../components/ui/Field.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();

const LIMIT = 25;

const TABS = [
  { value: 'orders', label: 'Order settlements' },
  { value: 'payouts', label: 'Bank payouts' },
];

const PAYMENT_OPTIONS = [
  { value: '', label: 'Any payment' },
  { value: 'pending', label: 'Pending' },
  { value: 'settled', label: 'Settled' },
];

const PAYOUT_STATUS_OPTIONS = [
  { value: '', label: 'Any status' },
  ...Object.entries(PAYOUT_STATUS).map(([value, m]) => ({ value, label: m.label })),
];

const SETTLEMENT_COLUMNS = [
  { key: 'sub_order_id', label: 'Sub-order', sortKey: 'sub_order_id' },
  { key: 'date', label: 'Date', sortKey: 'settlement_date' },
  { key: 'sku', label: 'SKU' },
  { key: 'gross', label: 'Gross', className: 'text-right' },
  { key: 'settlement', label: 'Settlement', sortKey: 'settlement_amount', className: 'text-right' },
  { key: 'fees', label: 'Fees', className: 'text-right' },
  { key: 'status', label: 'Status' },
];

const PAYOUT_COLUMNS = [
  { key: 'credited_on', label: 'Credited', sortKey: 'credited_on' },
  { key: 'reference', label: 'Reference' },
  { key: 'amount', label: 'Bank credit', sortKey: 'amount', className: 'text-right' },
  { key: 'matched', label: 'Matched settlements', sortKey: 'matched_amount', className: 'text-right' },
  { key: 'variance', label: 'Variance', sortKey: 'variance', className: 'text-right' },
  { key: 'status', label: 'Status', sortKey: 'status' },
  { key: 'actions', label: '', className: 'text-right' },
];

/* Each tab lands on the column that makes it readable: settlements newest money
   first, payouts newest credit first. */
const DEFAULT_SORT = {
  orders: { sort: 'settlement_date', dir: 'desc' },
  payouts: { sort: 'credited_on', dir: 'desc' },
};

const tab = ref('orders');
const data = ref(null);
const loading = ref(true);
const page = ref(1);
const sort = ref({ ...DEFAULT_SORT.orders });
const query = ref('');
const payment = ref('');
const payoutStatus = ref('');
const from = ref('');
const to = ref('');
const creating = ref(false);
const busy = ref(false);

const filters = computed(() => ({
  tab: tab.value,
  page: page.value,
  sort: sort.value.sort,
  dir: sort.value.dir,
  q: query.value,
  payment_status: payment.value,
  status: payoutStatus.value,
  date_from: from.value,
  date_to: to.value,
}));

function load() {
  loading.value = true;
  const f = filters.value;

  const path =
    f.tab === 'payouts'
      ? '/payments/payouts' + qs({ page: f.page, limit: LIMIT, sort: f.sort, dir: f.dir, status: f.status, q: f.q })
      : '/payments/settlements' +
        qs({
          page: f.page,
          limit: LIMIT,
          sort: f.sort,
          dir: f.dir,
          payment_status: f.payment_status,
          q: f.q,
          date_from: f.date_from,
          date_to: f.date_to,
        });

  api
    .get(path)
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

/* Every ref here is read by `filters`, so the watcher still fires exactly once
   — Vue batches the writes into one tick. */
function setTab(v) {
  if (v === tab.value) return;
  tab.value = v;
  page.value = 1;
  query.value = '';
  sort.value = { ...DEFAULT_SORT[v] };
  data.value = null;
}

const onSort = (key) => {
  sort.value = { sort: key, dir: sort.value.sort === key && sort.value.dir === 'desc' ? 'asc' : 'desc' };
};

async function act(fn, okMsg) {
  busy.value = true;
  try {
    await fn();
    toast.ok(okMsg);
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

const summary = computed(() => data.value?.summary || null);
const totals = computed(() => data.value?.totals || null);

/* Both endpoints carry the same workspace-wide count — inside `summary` on the
   settlements tab, at the top level on payouts — so the banner survives the tab
   switch, and no filter on either list can take a short-paid credit off the
   screen. Deriving it from statusCounts would: that map moves with the status
   filter, so narrowing to "Matched" would hide the very warning it contradicts. */
const mismatched = computed(
  () => data.value?.payout_mismatched ?? summary.value?.payout_mismatched ?? 0,
);

const signed = (v) => inr(v, { sign: true });

const exportCsv = () =>
  downloadCSV(
    '/payments/settlements/export' +
      qs({ payment_status: payment.value, q: query.value, date_from: from.value, date_to: to.value }),
    'settlements.csv',
  ).catch((e) => toast.err(e.message));

/* ---- log payout modal ---- */
const blank = () => ({ amount: '', credited_on: '', reference: '', notes: '' });
const payoutForm = ref(blank());

watch(creating, (open) => {
  if (open) payoutForm.value = blank();
});

const canRecord = computed(
  () => Number(payoutForm.value.amount) > 0 && !!payoutForm.value.credited_on,
);

async function recordPayout() {
  busy.value = true;
  try {
    await api.post('/payments/payouts', {
      amount: Number(payoutForm.value.amount),
      credited_on: payoutForm.value.credited_on,
      reference: payoutForm.value.reference || undefined,
      notes: payoutForm.value.notes || undefined,
    });
    toast.ok('Payout logged');
    creating.value = false;
    // Land on the tab the new row is actually on — setTab's writes trigger the
    // filters watcher, so this reloads without a second request.
    if (tab.value === 'payouts') load();
    else setTab('payouts');
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div>
    <PageHead
      eyebrow="Money"
      title="Payments"
      sub="What the marketplace says it settled, and what the bank actually credited — matched against each other so a short payment cannot pass quietly."
    >
      <template #actions>
        <Button v-if="tab === 'orders' && can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">
          Export
        </Button>
        <Button v-if="can('import_data')" :icon="Plus" @click="creating = true">Log payout</Button>
      </template>
    </PageHead>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <Pills :options="TABS" :model-value="tab" @update:model-value="setTab" />

      <div v-if="tab === 'orders'" class="flex flex-wrap items-center gap-2">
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
        <DateField
          :model-value="from"
          class="field !w-auto num text-[13px]"
          :max="to"
          @update:model-value="
            (v) => {
              from = v;
              page = 1;
            }
          "
        />
        <span class="text-sub text-[13px]">to</span>
        <DateField
          :model-value="to"
          class="field !w-auto num text-[13px]"
          :min="from"
          @update:model-value="
            (v) => {
              to = v;
              page = 1;
            }
          "
        />
        <input
          class="field !w-48 text-[13px]"
          placeholder="Search ID, SKU…"
          :value="query"
          @input="
            (e) => {
              query = e.target.value;
              page = 1;
            }
          "
        />
      </div>

      <div v-else class="flex flex-wrap items-center gap-2">
        <Select
          class="!w-auto text-[13px]"
          :model-value="payoutStatus"
          :options="PAYOUT_STATUS_OPTIONS"
          aria-label="Filter by payout status"
          @update:model-value="
            (v) => {
              payoutStatus = v;
              page = 1;
            }
          "
        />
        <input
          class="field !w-48 text-[13px]"
          placeholder="Search UTR, notes…"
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

    <!-- headline numbers, per tab -->
    <div v-if="tab === 'orders' && summary" class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-5">
      <div class="card p-4">
        <span class="stub">Settled</span>
        <p class="num font-semibold text-[20px] mt-1 text-teal-deep">{{ inr(summary.settled_amount) }}</p>
        <p class="text-[12px] text-sub">credited by the marketplace</p>
      </div>
      <div class="card p-4">
        <span class="stub">Awaiting settlement</span>
        <p class="num font-semibold text-[20px] mt-1">{{ inr(summary.pending_value) }}</p>
        <p class="text-[12px] text-sub">{{ num(summary.pending_count) }} orders still unpaid</p>
      </div>
      <div class="card p-4">
        <span class="stub">Marketplace fees</span>
        <p class="num font-semibold text-[20px] mt-1">{{ inr(summary.fees_total) }}</p>
        <p class="text-[12px] text-sub">kept out of the settled amount</p>
      </div>
    </div>

    <div v-if="tab === 'payouts' && totals" class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-5">
      <div class="card p-4">
        <span class="stub">Bank credits</span>
        <p class="num font-semibold text-[20px] mt-1">{{ inr(totals.credited) }}</p>
        <p class="text-[12px] text-sub">logged on this list</p>
      </div>
      <div class="card p-4">
        <span class="stub">Matched settlements</span>
        <p class="num font-semibold text-[20px] mt-1">{{ inr(totals.matched) }}</p>
        <p class="text-[12px] text-sub">orders dated around those credits</p>
      </div>
      <div class="card p-4">
        <span class="stub">Variance</span>
        <p class="font-semibold text-[20px] mt-1"><Money :value="totals.variance" :format="signed" /></p>
        <p class="text-[12px] text-sub">negative means money still owed</p>
      </div>
    </div>

    <!-- the whole point of this page: a credit that disagrees with its settlements -->
    <div
      v-if="mismatched > 0"
      class="rounded-lg border border-gold/40 bg-gold/10 px-4 py-3 text-[13px] mb-4 flex items-start gap-2"
    >
      <AlertTriangle :size="14" class="mt-0.5 shrink-0" />
      <span>
        <span class="font-medium">
          {{ num(mismatched) }} bank {{ mismatched === 1 ? 'credit does' : 'credits do' }} not match the settlements
          around {{ mismatched === 1 ? 'it' : 'them' }}.
        </span>
        The amount that landed differs from the settlements dated within three days of it — a short payout is money the
        marketplace still owes you, so it is worth a ticket before the claim window closes.
      </span>
    </div>

    <!-- ---------------- order settlements ---------------- -->
    <DataTable
      v-if="tab === 'orders'"
      :columns="SETTLEMENT_COLUMNS"
      :rows="data?.items"
      :loading="loading"
      :sort="sort"
      sortable
      @sort="onSort"
    >
      <template #cell-sub_order_id="{ row }">
        <div>
          <span class="num font-medium">{{ row.sub_order_id }}</span>
          <p class="text-[11.5px] text-sub truncate max-w-[180px]">{{ row.product_name || '—' }}</p>
        </div>
      </template>

      <template #cell-date="{ row }">
        <div>
          <span class="num">{{ dtFull(row.settlement_date || row.order_date) }}</span>
          <p class="text-[11.5px] text-sub">{{ row.settlement_date ? 'settled' : 'ordered' }}</p>
        </div>
      </template>

      <template #cell-sku="{ row }">
        <span class="num text-[12.5px]">{{ row.sku }}</span>
      </template>

      <template #cell-gross="{ row }">
        <span class="num">{{ inr(row.gross) }}</span>
      </template>

      <template #cell-settlement="{ row }">
        <Money v-if="row.payment_status === 'settled'" :value="row.settlement_amount" :format="inr" />
        <Chip v-else tone="warn">Pending</Chip>
      </template>

      <template #cell-fees="{ row }">
        <span v-if="row.fees !== null" class="num text-sub">{{ inr(row.fees) }}</span>
        <span v-else class="text-sub">—</span>
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="ORDER_STATUS" :value="row.status" />
      </template>

      <template #empty>
        <Empty
          :icon="Wallet"
          title="No settlements here"
          body="Import a payment report from the Import Center and every settled order will line up here with its fees."
        />
      </template>

      <template #footer>
        <Pager :page="page" :limit="LIMIT" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- ---------------- bank payouts ---------------- -->
    <DataTable
      v-else
      :columns="PAYOUT_COLUMNS"
      :rows="data?.items"
      :loading="loading"
      :sort="sort"
      sortable
      @sort="onSort"
    >
      <template #cell-credited_on="{ row }">
        <div>
          <span class="num">{{ dtFull(row.credited_on) }}</span>
          <p class="text-[11.5px] text-sub capitalize">{{ row.marketplace }}</p>
        </div>
      </template>

      <template #cell-reference="{ row }">
        <div>
          <span class="num text-[12.5px]">{{ row.reference || '—' }}</span>
          <p v-if="row.notes" class="text-[11.5px] text-sub truncate max-w-[180px]">{{ row.notes }}</p>
        </div>
      </template>

      <template #cell-amount="{ row }">
        <span class="num font-medium">{{ inr(row.amount) }}</span>
      </template>

      <template #cell-matched="{ row }">
        <div v-if="row.reconciled_at">
          <span class="num">{{ inr(row.matched_amount) }}</span>
          <p class="text-[11.5px] text-sub">{{ num(row.matched_count) }} settlements</p>
        </div>
        <span v-else class="text-sub">—</span>
      </template>

      <template #cell-variance="{ row }">
        <!-- Money paints a negative variance in loss red: the bank paid less
             than the settlements around it said it would. -->
        <Money v-if="row.reconciled_at" :value="row.variance" :format="signed" />
        <span v-else class="text-sub">—</span>
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="PAYOUT_STATUS" :value="row.status" />
      </template>

      <template #cell-actions="{ row }">
        <div v-if="can('import_data')" class="flex items-center justify-end gap-1" @click.stop>
          <Button
            kind="soft"
            size="sm"
            :icon="RefreshCw"
            :busy="busy"
            @click="act(() => api.post(`/payments/payouts/${row.id}/reconcile`), 'Payout reconciled')"
          >
            {{ row.reconciled_at ? 'Re-check' : 'Reconcile' }}
          </Button>
          <!-- Reconciled rows are the record that a shortfall was found, so the
               server refuses to delete them; don't offer a button that 409s. -->
          <Button
            v-if="row.status === 'unreconciled'"
            kind="bare"
            size="sm"
            :icon="Trash2"
            title="Delete payout"
            :busy="busy"
            @click="act(() => api.del(`/payments/payouts/${row.id}`), 'Payout deleted')"
          />
        </div>
      </template>

      <template #empty>
        <Empty
          :icon="Landmark"
          title="No payouts logged"
          body="Log the credit that lands in your bank and Zenvory will match it against the settlements dated around it."
        >
          <template v-if="can('import_data')" #action>
            <Button :icon="Plus" @click="creating = true">Log payout</Button>
          </template>
        </Empty>
      </template>

      <template #footer>
        <Pager :page="page" :limit="LIMIT" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- log payout modal -->
    <Modal :open="creating" title="Log a bank payout" @close="creating = false">
      <div class="grid sm:grid-cols-2 gap-4">
        <Field label="Amount credited (₹)">
          <input v-model="payoutForm.amount" type="number" min="1" class="field num" autofocus />
        </Field>
        <Field label="Credited on">
          <DateField v-model="payoutForm.credited_on" class="field num" />
        </Field>
      </div>

      <Field label="Reference / UTR" hint="From the bank statement — it is how you find this credit again." class="mt-4">
        <input v-model="payoutForm.reference" class="field num" placeholder="UTR or NEFT reference" />
      </Field>

      <Field label="Notes" class="mt-4">
        <textarea v-model="payoutForm.notes" class="field" :rows="2" />
      </Field>

      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="creating = false">Cancel</Button>
        <Button :busy="busy" :disabled="!canRecord" @click="recordPayout">Record payout</Button>
      </div>
    </Modal>
  </div>
</template>
