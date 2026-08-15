<script setup>
import { computed, ref, watch } from 'vue';
import { Download, Plus, Hammer, PackageOpen, XCircle } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, dtFull, JOB_STATUS } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Select from '../components/ui/Select.vue';
import DateField from '../components/ui/DateField.vue';
import Modal from '../components/ui/Modal.vue';
import Field from '../components/ui/Field.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();

const STATUS_PILLS = [
  { value: '', label: 'All' },
  { value: 'open', label: 'Open' },
  { value: 'partial', label: 'Partial' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
];

const columns = [
  { key: 'vendor', label: 'Vendor / work', sortKey: 'vendor' },
  { key: 'progress', label: 'Sent → received', sortKey: 'qty_sent' },
  { key: 'rate', label: 'Rate', className: 'text-right' },
  { key: 'cost', label: 'Job cost', className: 'text-right' },
  { key: 'due_date', label: 'Due', sortKey: 'due_date' },
  { key: 'status', label: 'Status', sortKey: 'status' },
  { key: 'actions', label: '', className: 'text-right' },
];

const data = ref(null);
const loading = ref(true);
const page = ref(1);
const status = ref('');
const query = ref('');
const creating = ref(false);
const receiving = ref(null);
const busy = ref(false);

const filters = computed(() => ({ page: page.value, limit: 25, status: status.value, q: query.value }));

function load() {
  loading.value = true;
  api
    .get('/jobworks' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

async function act(fn, okMsg) {
  busy.value = true;
  try {
    await fn();
    toast.ok(okMsg);
    creating.value = false;
    receiving.value = null;
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

const today = () => new Date().toISOString().slice(0, 10);
const isLate = (j) => j.due_date && ['open', 'partial'].includes(j.status) && j.due_date < today();
const jobCost = (j) => Math.round(j.rate * j.qty_received * 100) / 100;

const exportCsv = () =>
  downloadCSV('/jobworks/export' + qs({ status: status.value, q: query.value }), 'jobworks.csv')
    .catch((e) => toast.err(e.message));

/* ---- create modal ---- */
const blank = () => ({
  vendor: '', work_type: '', qty_sent: '', rate: '', due_date: '', notes: '', product_id: '', deduct_stock: false,
});
const createForm = ref(blank());
const products = ref([]);

watch(creating, (open) => {
  if (!open) return;
  createForm.value = blank();
  api
    .get('/products' + qs({ limit: 200, sort: 'sku', dir: 'asc' }))
    .then((d) => {
      products.value = d.items;
    })
    .catch(() => {});
});

const chosen = computed(() => products.value.find((p) => p.id === createForm.value.product_id));

const productOptions = computed(() => [
  { value: '', label: 'No linked product' },
  ...products.value.map((p) => ({ value: p.id, label: `${p.sku} — ${p.name}` })),
]);

/* ---- receive modal ---- */
const recvQty = ref('');

watch(receiving, (j) => {
  if (j) recvQty.value = String(j.qty_sent - j.qty_received);
});

const remaining = computed(() => (receiving.value ? receiving.value.qty_sent - receiving.value.qty_received : 0));
</script>

<template>
  <div>
    <PageHead
      eyebrow="Job works"
      title="Work sent outside"
      sub="Stitching, dyeing, embroidery — track what left for the vendor, what came back, and what it cost."
    >
      <template #actions>
        <Button v-if="can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">Export</Button>
        <Button v-if="can('manage_jobworks')" :icon="Plus" @click="creating = true">Send job</Button>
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
      <input
        class="field !w-56 text-[13px]"
        placeholder="Search vendor, work…"
        :value="query"
        @input="
          (e) => {
            query = e.target.value;
            page = 1;
          }
        "
      />
    </div>

    <DataTable :columns="columns" :rows="data?.items" :loading="loading">
      <template #cell-vendor="{ row }">
        <div>
          <span class="font-medium text-[13px]">{{ row.vendor }}</span>
          <p class="text-[11.5px] text-sub">
            {{ row.work_type || 'Job work' }}{{ row.sku ? ` · ${row.sku}` : '' }}
          </p>
        </div>
      </template>

      <template #cell-progress="{ row }">
        <div class="min-w-[130px]">
          <span class="num text-[12.5px]">{{ num(row.qty_received) }} / {{ num(row.qty_sent) }}</span>
          <div class="h-1.5 mt-1 rounded-full bg-ink/10 overflow-hidden">
            <div
              class="h-full rounded-full bg-teal"
              :style="{ width: `${Math.min(100, (row.qty_received / Math.max(1, row.qty_sent)) * 100)}%` }"
            />
          </div>
        </div>
      </template>

      <template #cell-rate="{ row }">
        <span class="num">{{ inr(row.rate) }}</span>
      </template>

      <template #cell-cost="{ row }">
        <span class="num">{{ inr(jobCost(row)) }}</span>
      </template>

      <template #cell-due_date="{ row }">
        <!-- Flush, as in JSX; the gap is the Chip's own ml-1.5. -->
        <span class="num"
          >{{ dtFull(row.due_date)
          }}<Chip v-if="isLate(row)" tone="bad" class="ml-1.5">Late</Chip></span
        >
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="JOB_STATUS" :value="row.status" />
      </template>

      <template #cell-actions="{ row }">
        <div class="flex items-center justify-end gap-1" @click.stop>
          <template v-if="can('manage_jobworks') && ['open', 'partial'].includes(row.status)">
            <Button kind="soft" size="sm" :icon="PackageOpen" @click="receiving = row">Receive</Button>
            <Button
              kind="bare"
              size="sm"
              :icon="XCircle"
              title="Cancel job"
              @click="act(() => api.patch(`/jobworks/${row.id}`, { status: 'cancelled' }), 'Job cancelled')"
            />
          </template>
        </div>
      </template>

      <template #empty>
        <Empty
          :icon="Hammer"
          title="No job works"
          body="Send goods or material to a vendor and Zenvory will keep the stock ledger straight both ways."
        />
      </template>

      <template #footer>
        <Pager :page="page" :limit="25" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- create modal -->
    <Modal :open="creating" title="Send a job work" wide @close="creating = false">
      <div class="grid sm:grid-cols-2 gap-4">
        <Field label="Vendor">
          <input v-model="createForm.vendor" class="field" placeholder="Karigar / unit name" autofocus />
        </Field>
        <Field label="Work type">
          <input v-model="createForm.work_type" class="field" placeholder="Stitching, dyeing…" />
        </Field>
        <Field label="Linked SKU (optional)" hint="Link one to move stock in and out automatically.">
          <Select v-model="createForm.product_id" :options="productOptions" />
        </Field>
        <Field label="Quantity sent">
          <input v-model="createForm.qty_sent" type="number" min="1" class="field num" />
        </Field>
        <Field label="Rate per piece (₹)">
          <input v-model="createForm.rate" type="number" class="field num" />
        </Field>
        <Field label="Due date">
          <DateField v-model="createForm.due_date" class="field num" />
        </Field>
      </div>

      <label v-if="createForm.product_id" class="flex items-start gap-2.5 mt-4 cursor-pointer">
        <input v-model="createForm.deduct_stock" type="checkbox" class="mt-0.5 accent-[rgb(var(--teal))]" />
        <span>
          <span class="text-[13.5px] font-medium block">Deduct sent quantity from stock now</span>
          <span class="text-[12px] text-sub">
            {{ chosen ? `${chosen.sku} currently has ${num(chosen.stock_qty)} in stock.` : '' }}
          </span>
        </span>
      </label>

      <Field label="Notes" class="mt-4">
        <textarea v-model="createForm.notes" class="field" :rows="2" />
      </Field>

      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="creating = false">Cancel</Button>
        <Button
          :busy="busy"
          @click="
            act(
              () =>
                api.post('/jobworks', {
                  vendor: createForm.vendor,
                  work_type: createForm.work_type || undefined,
                  product_id: createForm.product_id || undefined,
                  qty_sent: Number(createForm.qty_sent),
                  rate: createForm.rate === '' ? undefined : Number(createForm.rate),
                  due_date: createForm.due_date || undefined,
                  notes: createForm.notes || undefined,
                  deduct_stock: createForm.deduct_stock,
                }),
              'Job created',
            )
          "
        >
          Send job
        </Button>
      </div>
    </Modal>

    <!-- receive modal -->
    <Modal v-if="receiving" :open="!!receiving" :title="`Receive from ${receiving.vendor}`" @close="receiving = null">
      <p class="text-[13px] text-sub mb-4">
        <span class="num text-ink font-medium">{{ num(remaining) }}</span> of {{ num(receiving.qty_sent) }} still with
        the vendor.
        <template v-if="receiving.sku"> Received pieces are added back to stock.</template>
      </p>
      <Field label="Quantity received now">
        <input v-model="recvQty" type="number" min="1" :max="remaining" class="field num" autofocus />
      </Field>
      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="receiving = null">Cancel</Button>
        <Button
          :busy="busy"
          :disabled="!recvQty || Number(recvQty) < 1 || Number(recvQty) > remaining"
          :icon="PackageOpen"
          @click="
            act(() => api.post(`/jobworks/${receiving.id}/receive`, { qty: Number(recvQty) }), 'Received quantity logged')
          "
        >
          Log received
        </Button>
      </div>
    </Modal>
  </div>
</template>
