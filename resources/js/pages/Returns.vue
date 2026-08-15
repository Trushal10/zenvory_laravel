<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { Download, Undo2, PackageCheck, Flag, ShieldPlus, TrendingDown } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, dtFull, pct, RETURN_STATUS, CLAIM_TYPES } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Select from '../components/ui/Select.vue';
import Modal from '../components/ui/Modal.vue';
import Field from '../components/ui/Field.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();
const route = useRoute();

const STATUS_PILLS = [
  { value: '', label: 'All' },
  { value: 'in_transit', label: 'In transit' },
  { value: 'received', label: 'Received' },
  { value: 'missing', label: 'Missing' },
  { value: 'disputed', label: 'Disputed' },
  { value: 'resolved', label: 'Resolved' },
];

const TYPE_OPTIONS = [
  { value: '', label: 'Any type' },
  { value: 'customer', label: 'Customer' },
  { value: 'rto', label: 'RTO' },
  { value: 'courier', label: 'Courier' },
];

const CLAIM_TYPE_OPTIONS = Object.entries(CLAIM_TYPES).map(([value, label]) => ({ value, label }));

const columns = [
  { key: 'sub_order_id', label: 'Sub-order', sortKey: 'sub_order_id' },
  { key: 'return_type', label: 'Type' },
  { key: 'reason', label: 'Reason' },
  { key: 'initiated_date', label: 'Initiated', sortKey: 'initiated_date' },
  { key: 'expected_date', label: 'Expected', sortKey: 'expected_date' },
  { key: 'status', label: 'Status', sortKey: 'status' },
  { key: 'actions', label: '', className: 'text-right' },
];

const data = ref(null);
const patterns = ref(null);
const loading = ref(true);
const page = ref(1);
const sort = ref({ sort: 'initiated_date', dir: 'desc' });
const status = ref(route.query.status || '');
const type = ref(route.query.type || '');
const query = ref('');
const receiving = ref(null);
const claiming = ref(null);
const busy = ref(false);

const filters = computed(() => ({
  page: page.value,
  limit: 25,
  sort: sort.value.sort,
  dir: sort.value.dir,
  status: status.value,
  type: type.value,
  q: query.value,
}));

function load() {
  loading.value = true;
  api
    .get('/returns' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

api
  .get('/returns/patterns')
  .then((d) => {
    patterns.value = d;
  })
  .catch(() => {});

const onSort = (key) => {
  sort.value = { sort: key, dir: sort.value.sort === key && sort.value.dir === 'desc' ? 'asc' : 'desc' };
};

async function act(fn, okMsg) {
  busy.value = true;
  try {
    await fn();
    toast.ok(okMsg);
    receiving.value = null;
    claiming.value = null;
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

const exportCsv = () =>
  downloadCSV('/returns/export' + qs({ status: status.value, type: type.value, q: query.value }), 'returns.csv')
    .catch((e) => toast.err(e.message));

/* ---- receive modal ---- */
const conditionOk = ref(true);
const restock = ref(true);

watch(receiving, (r) => {
  if (r) {
    conditionOk.value = true;
    restock.value = true;
  }
});

function onConditionChange(e) {
  conditionOk.value = e.target.checked;
  if (!e.target.checked) restock.value = false;
}

/* ---- one-click claim modal ---- */
const claimForm = ref({ type: 'missing_return', amount: '', notes: '' });

watch(claiming, (r) => {
  if (r) {
    claimForm.value = {
      type: r.status === 'disputed' ? 'wrong_item' : 'missing_return',
      amount: r.selling_price ?? '',
      notes: '',
    };
  }
});
</script>

<template>
  <div>
    <PageHead
      eyebrow="Returns & RTO"
      title="What's coming back"
      sub="Track every return from initiation to your doorstep — chase the late ones, restock the good ones, claim the missing ones."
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
          :model-value="type"
          :options="TYPE_OPTIONS"
          aria-label="Filter by return type"
          @update:model-value="
            (v) => {
              type = v;
              page = 1;
            }
          "
        />
        <input
          class="field !w-52 text-[13px]"
          placeholder="Search ID, SKU, AWB…"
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

    <DataTable :columns="columns" :rows="data?.items" :loading="loading" :sort="sort" sortable @sort="onSort">
      <template #cell-sub_order_id="{ row }">
        <div>
          <span class="num font-medium">{{ row.sub_order_id }}</span>
          <p class="text-[11.5px] text-sub truncate max-w-[170px]">{{ row.product_name || row.sku }}</p>
        </div>
      </template>

      <template #cell-return_type="{ row }">
        <span class="capitalize text-[12.5px]">{{ row.return_type }}</span>
      </template>

      <template #cell-reason="{ row }">
        <span class="text-[12.5px] text-sub truncate block max-w-[160px]">{{ row.reason || '—' }}</span>
      </template>

      <template #cell-initiated_date="{ row }">
        <span class="num">{{ dtFull(row.initiated_date) }}</span>
      </template>

      <template #cell-expected_date="{ row }">
        <!-- Flush, as in JSX; the gap is the Chip's own ml-1.5. -->
        <div class="num"
          >{{ dtFull(row.expected_date)
          }}<Chip v-if="row.status === 'in_transit' && row.days_over > 0" tone="bad" class="ml-1.5"
            >{{ row.days_over }}d late</Chip
          ></div
        >
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="RETURN_STATUS" :value="row.status" />
      </template>

      <template #cell-actions="{ row }">
        <div class="flex items-center justify-end gap-1" @click.stop>
          <Button
            v-if="can('manage_returns') && !['received', 'resolved'].includes(row.status)"
            kind="soft"
            size="sm"
            :icon="PackageCheck"
            @click="receiving = row"
          >
            Receive
          </Button>
          <Button
            v-if="can('manage_returns') && !['disputed', 'resolved'].includes(row.status)"
            kind="bare"
            size="sm"
            :icon="Flag"
            title="Mark disputed — wrong or damaged item came back"
            @click="act(() => api.post(`/returns/${row.id}/dispute`), 'Marked as disputed')"
          />
          <Button
            v-if="can('manage_claims') && !row.claim_id && ['missing', 'disputed'].includes(row.status)"
            kind="ghost"
            size="sm"
            :icon="ShieldPlus"
            @click="claiming = row"
          >
            Claim
          </Button>
          <Chip v-if="row.claim_id" tone="info">Claimed</Chip>
        </div>
      </template>

      <template #empty>
        <Empty
          :icon="Undo2"
          title="No returns here"
          body="Nothing matches these filters. Returns appear automatically when you import a returns report."
        />
      </template>

      <template #footer>
        <Pager :page="page" :limit="25" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- return-rate patterns -->
    <div v-if="patterns?.items?.length > 0" class="card p-5 mt-6">
      <div class="flex items-center gap-1.5 mb-3 text-sub">
        <TrendingDown :size="14" />
        <span class="stub">Return patterns · last 60 days</span>
      </div>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        <div v-for="p in patterns.items.slice(0, 6)" :key="p.sku" class="rounded-lg border hairline p-3.5">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-[13px] font-medium truncate">{{ p.name || p.sku }}</p>
              <p class="num text-[11.5px] text-sub">{{ p.sku }}</p>
            </div>
            <Chip :tone="p.return_rate >= 25 ? 'bad' : 'warn'">{{ pct(p.return_rate, 0) }}</Chip>
          </div>
          <p class="text-[12px] text-sub mt-1.5">{{ p.returned }} of {{ p.orders }} orders came back</p>
          <div v-if="p.reasons.length > 0" class="flex flex-wrap gap-1 mt-2">
            <Chip v-for="rs in p.reasons" :key="rs" class="!text-[11px]">{{ rs }}</Chip>
          </div>
        </div>
      </div>
    </div>

    <!-- receive modal -->
    <Modal
      v-if="receiving"
      :open="!!receiving"
      :title="`Receive ${receiving.sub_order_id}`"
      @close="receiving = null"
    >
      <p class="text-[13px] text-sub mb-4">
        {{ receiving.qty || 1 }} unit(s) of <span class="text-ink font-medium">{{ receiving.sku }}</span> — confirm what
        actually arrived.
      </p>
      <label class="flex items-start gap-2.5 mb-3 cursor-pointer">
        <input
          type="checkbox"
          class="mt-0.5 accent-[rgb(var(--teal))]"
          :checked="conditionOk"
          @change="onConditionChange"
        />
        <span>
          <span class="text-[13.5px] font-medium block">Item is in sellable condition</span>
          <span class="text-[12px] text-sub">
            Untick if it's damaged or the wrong item — it'll be flagged for a claim.
          </span>
        </span>
      </label>
      <label
        :class="['flex items-start gap-2.5 mb-5', conditionOk ? 'cursor-pointer' : 'opacity-40 pointer-events-none']"
      >
        <input
          v-model="restock"
          type="checkbox"
          class="mt-0.5 accent-[rgb(var(--teal))]"
          :disabled="!conditionOk"
        />
        <span>
          <span class="text-[13.5px] font-medium block">Add back to stock</span>
          <span class="text-[12px] text-sub">Creates a stock movement so inventory stays true.</span>
        </span>
      </label>
      <div class="flex justify-end gap-2">
        <Button kind="ghost" @click="receiving = null">Cancel</Button>
        <Button
          :busy="busy"
          :icon="PackageCheck"
          @click="
            act(
              () => api.post(`/returns/${receiving.id}/receive`, { condition_ok: conditionOk, restock }),
              'Return received',
            )
          "
        >
          Mark received
        </Button>
      </div>
    </Modal>

    <!-- one-click claim modal -->
    <Modal v-if="claiming" :open="!!claiming" :title="`Claim for ${claiming.sub_order_id}`" @close="claiming = null">
      <div class="space-y-4">
        <Field label="Claim type">
          <Select v-model="claimForm.type" :options="CLAIM_TYPE_OPTIONS" />
        </Field>
        <Field
          label="Amount to claim (₹)"
          :hint="claiming.selling_price ? `Order value was ${inr(claiming.selling_price)}` : ''"
        >
          <input v-model="claimForm.amount" type="number" min="1" class="field num" />
        </Field>
        <Field label="Notes (optional)">
          <textarea
            v-model="claimForm.notes"
            class="field"
            :rows="2"
            placeholder="Ticket details, photos reference, anything the marketplace asked for…"
          />
        </Field>
      </div>
      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="claiming = null">Cancel</Button>
        <Button
          :busy="busy"
          :icon="ShieldPlus"
          @click="
            act(
              () =>
                api.post(`/returns/${claiming.id}/claim`, {
                  type: claimForm.type,
                  amount: Number(claimForm.amount) || undefined,
                  notes: claimForm.notes || undefined,
                }),
              'Claim drafted — find it under Claims',
            )
          "
        >
          Draft claim
        </Button>
      </div>
    </Modal>
  </div>
</template>
