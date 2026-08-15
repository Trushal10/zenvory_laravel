<script setup>
import { computed, ref, watch } from 'vue';
import { Download, Plus, ShieldQuestion, Trash2, ArrowRight } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, dtFull, CLAIM_STATUS, CLAIM_TYPES } from '../lib/format';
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
import Drawer from '../components/ui/Drawer.vue';
import Field from '../components/ui/Field.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();

const STATUS_PILLS = [
  { value: '', label: 'All' },
  { value: 'draft', label: 'Draft' },
  { value: 'filed', label: 'Filed' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
  { value: 'paid', label: 'Paid' },
];

/* mirrors the server's pipeline: draft → filed → approved/rejected → paid */
const NEXT = { draft: ['filed'], filed: ['approved', 'rejected'], approved: ['paid'], rejected: [], paid: [] };
const NEXT_LABEL = { filed: 'Mark filed', approved: 'Mark approved', rejected: 'Mark rejected', paid: 'Mark paid' };

const TYPE_OPTIONS = Object.entries(CLAIM_TYPES).map(([value, label]) => ({ value, label }));
const TYPE_FILTER_OPTIONS = [{ value: '', label: 'Any type' }, ...TYPE_OPTIONS];

const columns = [
  { key: 'sub_order_id', label: 'Order / ticket' },
  { key: 'type', label: 'Type' },
  { key: 'amount', label: 'At stake', sortKey: 'amount', className: 'text-right' },
  { key: 'recovered', label: 'Recovered', className: 'text-right' },
  { key: 'deadline', label: 'Deadline', sortKey: 'deadline' },
  { key: 'status', label: 'Status', sortKey: 'status' },
];

const data = ref(null);
const loading = ref(true);
const page = ref(1);
const status = ref('');
const type = ref('');
const query = ref('');
const creating = ref(false);
const editing = ref(null);
const busy = ref(false);

const filters = computed(() => ({
  page: page.value,
  limit: 25,
  status: status.value,
  type: type.value,
  q: query.value,
}));

function load() {
  loading.value = true;
  api
    .get('/claims' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

async function act(fn, okMsg, { close = true } = {}) {
  busy.value = true;
  try {
    const out = await fn();
    toast.ok(okMsg);
    if (close) {
      creating.value = false;
      editing.value = null;
    } else if (out?.item) {
      editing.value = out.item;
    }
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

const today = () => new Date().toISOString().slice(0, 10);
const isOverdue = (c) => c.deadline && !['paid', 'rejected'].includes(c.status) && c.deadline < today();

const exportCsv = () =>
  downloadCSV('/claims/export' + qs({ status: status.value, type: type.value, q: query.value }), 'claims.csv')
    .catch((e) => toast.err(e.message));

/* ---- create modal ---- */
const blank = () => ({ type: 'missing_return', sub_order_id: '', amount: '', deadline: '', ticket_ref: '', notes: '' });
const createForm = ref(blank());

watch(creating, (open) => {
  if (open) createForm.value = blank();
});

/* ---- edit drawer ---- */
const editForm = ref(null);

watch(editing, (c) => {
  editForm.value = c
    ? {
        amount: c.amount ?? '',
        recovered: c.recovered ?? '',
        deadline: c.deadline || '',
        ticket_ref: c.ticket_ref || '',
        notes: c.notes || '',
      }
    : null;
});

const transitions = computed(() => (editing.value ? NEXT[editing.value.status] || [] : []));
</script>

<template>
  <div>
    <PageHead
      eyebrow="Claims"
      title="Money worth chasing"
      sub="Missing returns, damaged items, payment mismatches — file them, track deadlines, and log what actually came back."
    >
      <template #actions>
        <Button v-if="can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">Export</Button>
        <Button v-if="can('manage_claims')" :icon="Plus" @click="creating = true">New claim</Button>
      </template>
    </PageHead>

    <!-- headline recovery numbers -->
    <div v-if="data?.totals" class="grid grid-cols-2 sm:max-w-md gap-3 mb-5">
      <div class="card p-4">
        <span class="stub">At stake</span>
        <p class="num font-semibold text-[20px] mt-1">{{ inr(data.totals.at_stake) }}</p>
        <p class="text-[12px] text-sub">draft + filed + approved</p>
      </div>
      <div class="card p-4">
        <span class="stub">Recovered</span>
        <p class="num font-semibold text-[20px] mt-1 text-teal-deep">{{ inr(data.totals.recovered) }}</p>
        <p class="text-[12px] text-sub">paid out so far</p>
      </div>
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
      <div class="flex items-center gap-2">
        <Select
          class="!w-auto text-[13px]"
          :model-value="type"
          :options="TYPE_FILTER_OPTIONS"
          aria-label="Filter by claim type"
          @update:model-value="
            (v) => {
              type = v;
              page = 1;
            }
          "
        />
        <input
          class="field !w-48 text-[13px]"
          placeholder="Search ID, ticket…"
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
      :clickable-rows="can('manage_claims')"
      @row="(row) => (editing = row)"
    >
      <template #cell-sub_order_id="{ row }">
        <div>
          <span class="num font-medium">{{ row.sub_order_id || '—' }}</span>
          <p class="text-[11.5px] text-sub truncate max-w-[170px]">
            {{ row.product_name || row.ticket_ref || CLAIM_TYPES[row.type] }}
          </p>
        </div>
      </template>

      <template #cell-type="{ row }">
        <span class="text-[12.5px]">{{ CLAIM_TYPES[row.type] || row.type }}</span>
      </template>

      <template #cell-amount="{ row }">
        <span class="num">{{ inr(row.amount) }}</span>
      </template>

      <template #cell-recovered="{ row }">
        <span v-if="row.recovered !== null && row.recovered !== undefined" class="num text-teal-deep font-medium">
          {{ inr(row.recovered) }}
        </span>
        <span v-else class="text-sub">—</span>
      </template>

      <template #cell-deadline="{ row }">
        <!-- The date and the badge sit flush; the gap is the Chip's ml-1.5. -->
        <span class="num"
          >{{ dtFull(row.deadline)
          }}<Chip v-if="isOverdue(row)" tone="bad" class="ml-1.5">Overdue</Chip></span
        >
      </template>

      <template #cell-status="{ row }">
        <StatusChip :meta="CLAIM_STATUS" :value="row.status" />
      </template>

      <template #empty>
        <Empty
          :icon="ShieldQuestion"
          title="No claims yet"
          body="When a return goes missing or comes back wrong, raise a claim from the Returns page — or create one manually here."
        />
      </template>

      <template #footer>
        <Pager :page="page" :limit="25" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- create modal -->
    <Modal :open="creating" title="New claim" @close="creating = false">
      <div class="space-y-4">
        <div class="grid grid-cols-2 gap-3">
          <Field label="Type">
            <Select v-model="createForm.type" :options="TYPE_OPTIONS" />
          </Field>
          <Field label="Amount (₹)">
            <input v-model="createForm.amount" type="number" min="1" class="field num" />
          </Field>
        </div>
        <Field label="Sub-order ID (optional)" hint="If it matches an order, the claim links to it automatically.">
          <input v-model="createForm.sub_order_id" class="field num" placeholder="MSH…" />
        </Field>
        <div class="grid grid-cols-2 gap-3">
          <Field label="Deadline">
            <DateField v-model="createForm.deadline" class="field num" />
          </Field>
          <Field label="Ticket ref">
            <input v-model="createForm.ticket_ref" class="field" placeholder="Marketplace ticket #" />
          </Field>
        </div>
        <Field label="Notes">
          <textarea v-model="createForm.notes" class="field" :rows="2" />
        </Field>
      </div>
      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="creating = false">Cancel</Button>
        <Button
          :busy="busy"
          @click="
            act(
              () =>
                api.post('/claims', {
                  type: createForm.type,
                  amount: Number(createForm.amount),
                  sub_order_id: createForm.sub_order_id || undefined,
                  deadline: createForm.deadline || undefined,
                  ticket_ref: createForm.ticket_ref || undefined,
                  notes: createForm.notes || undefined,
                }),
              'Claim created',
            )
          "
        >
          Create claim
        </Button>
      </div>
    </Modal>

    <!-- edit drawer: fields + pipeline transitions -->
    <Drawer
      v-if="editing && editForm"
      :open="!!editing"
      :title="editing.sub_order_id || CLAIM_TYPES[editing.type]"
      :sub="`${CLAIM_TYPES[editing.type]} · created ${dtFull(editing.created_at)}`"
      @close="editing = null"
    >
      <div class="flex items-center gap-2 mb-4">
        <StatusChip :meta="CLAIM_STATUS" :value="editing.status" />
        <span v-if="editing.filed_at" class="text-[12px] text-sub">filed {{ dtFull(editing.filed_at) }}</span>
        <span v-if="editing.resolved_at" class="text-[12px] text-sub">
          resolved {{ dtFull(editing.resolved_at) }}
        </span>
      </div>

      <div v-if="transitions.length > 0" class="rounded-lg bg-teal-tint/60 border border-teal/20 p-3.5 mb-5">
        <p class="text-[12px] font-medium text-teal-deep mb-2">Move this claim forward</p>
        <div class="flex flex-wrap gap-2">
          <Button
            v-for="t in transitions"
            :key="t"
            size="sm"
            :kind="t === 'rejected' ? 'danger' : 'primary'"
            :icon="ArrowRight"
            :busy="busy"
            @click="
              act(
                () =>
                  api.patch(`/claims/${editing.id}`, {
                    status: t,
                    ...(t === 'paid' && editForm.recovered !== '' ? { recovered: Number(editForm.recovered) } : {}),
                  }),
                `Claim ${t}`,
                { close: false },
              )
            "
          >
            {{ NEXT_LABEL[t] }}
          </Button>
        </div>
        <p v-if="transitions.includes('paid')" class="text-[11.5px] text-sub mt-2">
          Tip: set the recovered amount below first if it differs from the claim.
        </p>
      </div>

      <div class="space-y-4">
        <div class="grid grid-cols-2 gap-3">
          <Field label="Amount (₹)">
            <input v-model="editForm.amount" type="number" class="field num" />
          </Field>
          <Field label="Recovered (₹)">
            <input v-model="editForm.recovered" type="number" class="field num" placeholder="On payout" />
          </Field>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <Field label="Deadline">
            <DateField v-model="editForm.deadline" class="field num" />
          </Field>
          <Field label="Ticket ref">
            <input v-model="editForm.ticket_ref" class="field" />
          </Field>
        </div>
        <Field label="Notes">
          <textarea v-model="editForm.notes" class="field" :rows="3" />
        </Field>
      </div>

      <template #footer>
        <div class="flex items-center justify-between gap-2">
          <Button
            v-if="editing.status === 'draft'"
            kind="danger"
            size="sm"
            :icon="Trash2"
            :busy="busy"
            @click="act(() => api.del(`/claims/${editing.id}`), 'Draft deleted')"
          >
            Delete draft
          </Button>
          <span v-else />
          <Button
            :busy="busy"
            @click="
              act(
                () =>
                  api.patch(`/claims/${editing.id}`, {
                    amount: editForm.amount === '' ? undefined : Number(editForm.amount),
                    recovered: editForm.recovered === '' ? undefined : Number(editForm.recovered),
                    deadline: editForm.deadline || undefined,
                    ticket_ref: editForm.ticket_ref || undefined,
                    notes: editForm.notes || undefined,
                  }),
                'Claim saved',
              )
            "
          >
            Save changes
          </Button>
        </div>
      </template>
    </Drawer>
  </div>
</template>
