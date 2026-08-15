<script setup>
import { computed, ref, watch } from 'vue';
import {
  UploadCloud, FileSpreadsheet, IndianRupee, Undo2, CheckCircle2,
  AlertTriangle, ChevronDown, ChevronUp, History,
} from 'lucide-vue-next';
import { api, qs } from '../lib/api';
import { num, ago, dtFull } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Empty from '../components/ui/Empty.vue';
import Loading from '../components/ui/Loading.vue';
import Pager from '../components/ui/Pager.vue';

const { can } = useAuth();
const canImport = computed(() => can('import_data'));

const KINDS = [
  {
    kind: 'orders', icon: FileSpreadsheet, title: 'Orders report',
    desc: 'Order lines with SKU, qty, price, and status. New SKUs are created automatically (within your plan).',
    needs: 'Needs: sub-order ID, SKU',
  },
  {
    kind: 'payments', icon: IndianRupee, title: 'Payments report',
    desc: 'Settlement amounts and dates. Matched to orders by sub-order ID — profit switches from estimated to actual.',
    needs: 'Needs: sub-order ID, settlement amount',
  },
  {
    kind: 'returns', icon: Undo2, title: 'Returns report',
    desc: 'Customer returns and RTOs with AWB and expected dates. Flips matched orders to return/RTO status.',
    needs: 'Needs: sub-order ID',
  },
];

const staged = ref(null);
const committed = ref(null);
const busyKind = ref(null);
const committing = ref(false);
const history = ref(null);
const page = ref(1);
const openRow = ref(null);
const fileRefs = ref({});

function loadHistory() {
  api
    .get('/uploads' + qs({ page: page.value, limit: 10 }))
    .then((d) => {
      history.value = d;
    })
    .catch(() => {});
}

watch(page, loadHistory, { immediate: true });

async function stage(kind, file) {
  if (!file) return;

  busyKind.value = kind;
  staged.value = null;
  committed.value = null;

  try {
    const form = new FormData();
    form.append('kind', kind);
    form.append('file', file);
    staged.value = await api.upload('/uploads', form);
  } catch (e) {
    toast.err(
      e.details?.headers
        ? `${e.message}. Found columns: ${e.details.headers.slice(0, 8).join(', ')}…`
        : e.message,
    );
  } finally {
    busyKind.value = null;
    Object.values(fileRefs.value).forEach((el) => el && (el.value = ''));
  }
}

async function commit() {
  committing.value = true;
  try {
    committed.value = await api.post(`/uploads/${staged.value.uploadId}/commit`);
    staged.value = null;
    toast.ok('Import committed');
    loadHistory();
  } catch (e) {
    toast.err(e.message);
  } finally {
    committing.value = false;
  }
}

function toggleRow(u) {
  if (openRow.value?.id === u.id) {
    openRow.value = null;
    return;
  }
  api
    .get(`/uploads/${u.id}`)
    .then((d) => {
      openRow.value = d.item;
    })
    .catch(() => {});
}

const sampleKeys = computed(() =>
  staged.value?.sample?.length ? Object.keys(staged.value.sample[0]).slice(0, 8) : [],
);

const reconTotal = computed(() =>
  committed.value?.reconciliation
    ? Object.values(committed.value.reconciliation).reduce((a, b) => a + b, 0)
    : 0,
);

const historyTone = (u) => (u.status === 'committed' ? 'good' : u.status === 'staged' ? 'warn' : 'mute');
</script>

<template>
  <div>
    <PageHead
      eyebrow="Import Center"
      title="Feed it your reports"
      sub="Download the CSV or Excel reports from your marketplace panel and drop them here — columns are matched automatically, and nothing is saved until you commit."
    />

    <div v-if="!canImport" class="rounded-lg border border-gold/40 bg-gold/10 px-4 py-3 text-[13px] mb-5">
      Your role can view import history but can't upload files. Ask a manager or admin to run imports.
    </div>

    <!-- kind cards -->
    <div class="grid sm:grid-cols-3 gap-4 mb-6">
      <div v-for="k in KINDS" :key="k.kind" class="card card-hover p-5 flex flex-col">
        <div class="w-9 h-9 rounded-lg bg-teal-tint text-teal-deep flex items-center justify-center mb-3">
          <component :is="k.icon" :size="17" />
        </div>
        <h3 class="font-display font-semibold text-[15px]">{{ k.title }}</h3>
        <p class="text-[12.5px] text-sub mt-1 flex-1">{{ k.desc }}</p>
        <p class="text-[11px] text-sub/80 num mt-2">{{ k.needs }}</p>
        <input
          :ref="(el) => (fileRefs[k.kind] = el)"
          type="file"
          accept=".csv,.xlsx,.xls"
          class="hidden"
          @change="(e) => stage(k.kind, e.target.files?.[0])"
        />
        <Button
          class="mt-3"
          kind="soft"
          :icon="UploadCloud"
          :busy="busyKind === k.kind"
          :disabled="!canImport"
          @click="fileRefs[k.kind]?.click()"
        >
          Choose file
        </Button>
      </div>
    </div>

    <!-- staging preview -->
    <div v-if="staged" class="card p-5 mb-6 rise">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <span class="stub">Staged · {{ staged.kind }}</span>
          <h3 class="font-display font-semibold text-[16px] mt-1">{{ staged.filename }}</h3>
          <p class="text-[12.5px] text-sub mt-0.5">
            <span class="num text-teal-deep font-medium">{{ num(staged.rowsValid) }}</span> rows ready ·
            <span :class="['num font-medium', staged.rowsFailed ? 'text-loss' : 'text-sub']">
              {{ num(staged.rowsFailed) }}
            </span>
            skipped · {{ num(staged.rowsTotal) }} in file
          </p>
        </div>
        <div class="flex gap-2">
          <Button kind="ghost" @click="staged = null">Discard</Button>
          <Button :icon="CheckCircle2" :busy="committing" @click="commit">
            Commit {{ num(staged.rowsValid) }} rows
          </Button>
        </div>
      </div>

      <!-- column mapping -->
      <div class="mt-4">
        <p class="text-[11.5px] font-semibold uppercase tracking-wide text-sub mb-1.5">Column mapping</p>
        <div class="flex flex-wrap gap-1.5">
          <Chip v-for="(col, field) in staged.mapping" :key="field" tone="info" class="!text-[11.5px]">
            <span class="opacity-70">{{ col }}</span>&nbsp;→&nbsp;{{ field }}
          </Chip>
        </div>
      </div>

      <!-- row errors -->
      <div v-if="staged.errors?.length > 0" class="mt-4 rounded-lg border border-loss/25 bg-loss/[.06] p-3.5">
        <p class="text-[12.5px] font-medium text-loss flex items-center gap-1.5 mb-2">
          <AlertTriangle :size="14" /> Skipped rows (first {{ staged.errors.length }})
        </p>
        <div class="space-y-1">
          <p v-for="(e, i) in staged.errors" :key="i" class="text-[12px] text-sub">
            <span class="num text-ink">Line {{ e.line }}</span> — {{ e.error }}
          </p>
        </div>
      </div>

      <!-- sample rows -->
      <div v-if="staged.sample?.length > 0" class="mt-4 overflow-x-auto scroll-slim">
        <p class="text-[11.5px] font-semibold uppercase tracking-wide text-sub mb-1.5">Preview</p>
        <table class="tbl min-w-full">
          <thead>
            <tr>
              <th v-for="k in sampleKeys" :key="k">{{ k }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, i) in staged.sample" :key="i">
              <td v-for="k in sampleKeys" :key="k" class="num text-[12px]">{{ String(row[k] ?? '—') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- commit result -->
    <div v-if="committed" class="card p-5 mb-6 rise border-teal/30">
      <div class="flex items-center gap-2 mb-2">
        <CheckCircle2 :size="17" class="text-teal-deep" />
        <h3 class="font-display font-semibold text-[15px]">Imported</h3>
      </div>
      <p class="text-[13px] text-sub">
        <span class="num text-ink font-medium">{{ num(committed.imported) }}</span> new ·
        <span class="num text-ink font-medium">{{ num(committed.updated) }}</span> updated
        <template v-if="committed.skipped > 0"> · <span class="num">{{ num(committed.skipped) }}</span> unmatched</template>
        <template v-if="committed.skuCapped > 0">
          · <span class="num text-gold font-medium">{{ num(committed.skuCapped) }}</span> hit your SKU cap
        </template>
      </p>
      <p v-if="committed.reconciliation" class="text-[12.5px] text-sub mt-1.5">
        Reconciliation ran automatically — {{ num(reconTotal) }} thing(s) flagged. Check the bell.
      </p>
    </div>

    <!-- history -->
    <div class="flex items-center gap-1.5 mb-3 text-sub">
      <History :size="14" />
      <span class="stub">Import history</span>
    </div>

    <Loading v-if="!history" />

    <Empty
      v-else-if="history.items.length === 0"
      :icon="UploadCloud"
      title="No imports yet"
      body="Your uploads will be listed here with their outcomes."
    />

    <div v-else class="card overflow-hidden">
      <div v-for="u in history.items" :key="u.id" class="border-b hairline last:border-0">
        <button
          class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left hover:bg-ink/[.03]"
          @click="toggleRow(u)"
        >
          <div class="min-w-0">
            <p class="text-[13px] font-medium truncate">{{ u.filename }}</p>
            <p class="text-[11.5px] text-sub">
              {{ u.kind }} · {{ u.uploaded_by_name || 'someone' }} · {{ ago(u.created_at) }}
            </p>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <span v-if="u.status === 'committed'" class="num text-[12px] text-sub hidden sm:inline">
              {{ num(u.rows_imported) }} new · {{ num(u.rows_updated) }} updated
              <span v-if="u.rows_failed > 0" class="text-loss"> · {{ num(u.rows_failed) }} failed</span>
            </span>
            <Chip :tone="historyTone(u)" class="capitalize">{{ u.status }}</Chip>
            <ChevronUp v-if="openRow?.id === u.id" :size="15" class="text-sub" />
            <ChevronDown v-else :size="15" class="text-sub" />
          </div>
        </button>

        <div v-if="openRow?.id === u.id" class="px-4 pb-4 text-[12.5px]">
          <p class="text-sub">
            {{ num(openRow.rows_total) }} rows in file · committed
            {{ openRow.committed_at ? dtFull(openRow.committed_at) : '—' }}
          </p>
          <div v-if="Object.keys(openRow.mapping || {}).length > 0" class="flex flex-wrap gap-1.5 mt-2">
            <Chip v-for="(c, f) in openRow.mapping" :key="f" class="!text-[11px]">
              <span class="opacity-70">{{ c }}</span>&nbsp;→&nbsp;{{ f }}
            </Chip>
          </div>
          <div v-if="openRow.errors?.length > 0" class="mt-2 space-y-0.5">
            <p v-for="(e, i) in openRow.errors.slice(0, 10)" :key="i" class="text-sub">
              <span class="num text-ink">Line {{ e.line }}</span> — {{ e.error }}
            </p>
            <p v-if="openRow.errors.length > 10" class="text-sub/70">
              …and {{ openRow.errors.length - 10 }} more
            </p>
          </div>
        </div>
      </div>

      <div class="px-4 py-3 border-t hairline">
        <Pager :page="page" :limit="10" :total="history.total" @page="(p) => (page = p)" />
      </div>
    </div>
  </div>
</template>
