<script setup>
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { Bell, CheckCheck, Radar, AlertTriangle, Info, Flame } from 'lucide-vue-next';
import { api, qs } from '../lib/api';
import { ago } from '../lib/format';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Empty from '../components/ui/Empty.vue';
import Loading from '../components/ui/Loading.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';

const router = useRouter();

const SEV_PILLS = [
  { value: '', label: 'All' },
  { value: 'critical', label: 'Critical' },
  { value: 'warn', label: 'Warning' },
  { value: 'info', label: 'Info' },
];

const SEV_META = {
  critical: { icon: Flame, cls: 'text-loss bg-loss/10' },
  warn: { icon: AlertTriangle, cls: 'text-gold bg-gold/12' },
  info: { icon: Info, cls: 'text-info bg-info/10' },
};

/* alert type → where clicking should take you */
const TYPE_LINK = {
  missing_return: '/admin/returns?status=missing',
  claim_window: '/admin/claims',
  settlement_pending: '/admin/orders?payment=pending',
  orphan_settlement: '/admin/import',
  loss_sku: '/admin/pnl',
  low_stock: '/admin/inventory?stock=low',
  import_done: '/admin/import',
  plan_limit: '/admin/settings',
  buffer: '/admin/inventory?stock=low',
};

const data = ref(null);
const loading = ref(true);
const page = ref(1);
const severity = ref('');
const unreadOnly = ref(false);
const scanning = ref(false);

const filters = computed(() => ({
  page: page.value,
  limit: 20,
  severity: severity.value,
  unread: unreadOnly.value ? '1' : '',
}));

function load() {
  loading.value = true;
  api
    .get('/alerts' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

async function markRead(id) {
  try {
    await api.post('/alerts/read', id ? { id } : {});
    load();
  } catch (e) {
    toast.err(e.message);
  }
}

async function scan() {
  scanning.value = true;
  try {
    const res = await api.post('/alerts/scan');
    const raised = Object.values(res.results || {}).reduce((a, b) => a + b, 0);
    toast.ok(raised ? `Scan done — ${raised} thing(s) flagged` : 'Scan done — all clear');
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    scanning.value = false;
  }
}

function open(a) {
  if (!a.read) markRead(a.id);
  const to = TYPE_LINK[a.type];
  if (to) router.push(to);
}

const meta = (a) => SEV_META[a.severity] || SEV_META.info;
</script>

<template>
  <div>
    <PageHead
      eyebrow="Alerts"
      title="What needs your attention"
      sub="Zenvory reconciles orders, payments, and returns after every import — and flags whatever doesn't add up."
    >
      <template #actions>
        <Button kind="ghost" :icon="Radar" :busy="scanning" @click="scan">Run scan now</Button>
        <Button v-if="data?.unread > 0" kind="soft" :icon="CheckCheck" @click="markRead()">Mark all read</Button>
      </template>
    </PageHead>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <Pills
        :options="SEV_PILLS"
        :model-value="severity"
        @update:model-value="
          (v) => {
            severity = v;
            page = 1;
          }
        "
      />
      <label class="flex items-center gap-1.5 text-[12.5px] text-sub cursor-pointer">
        <input
          type="checkbox"
          class="accent-[rgb(var(--teal))]"
          :checked="unreadOnly"
          @change="
            (e) => {
              unreadOnly = e.target.checked;
              page = 1;
            }
          "
        />
        Unread only {{ data ? `(${data.unread})` : '' }}
      </label>
    </div>

    <Loading v-if="loading && !data" />

    <Empty
      v-else-if="data?.items?.length === 0"
      :icon="Bell"
      title="Nothing flagged"
      body="No alerts match. Run a scan after big imports, or just carry on — quiet is good."
    />

    <div v-else class="card overflow-hidden">
      <button
        v-for="a in data.items"
        :key="a.id"
        :class="[
          'w-full flex items-start gap-3 px-4 py-3.5 text-left border-b hairline last:border-0 transition hover:bg-ink/[.03]',
          a.read ? 'opacity-65' : '',
        ]"
        @click="open(a)"
      >
        <span :class="['w-8 h-8 rounded-lg flex items-center justify-center shrink-0', meta(a).cls]">
          <component :is="meta(a).icon" :size="15" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="flex items-center gap-2">
            <span class="text-[13.5px] font-medium truncate">{{ a.title }}</span>
            <span v-if="!a.read" class="w-1.5 h-1.5 rounded-full bg-teal pulse-dot shrink-0" />
          </span>
          <span v-if="a.body" class="block text-[12.5px] text-sub mt-0.5">{{ a.body }}</span>
          <span class="block text-[11.5px] text-sub/70 mt-1">
            {{ ago(a.created_at) }}{{ TYPE_LINK[a.type] ? ' · tap to open' : '' }}
          </span>
        </span>
        <Chip v-if="a.severity !== 'info'" :tone="a.severity === 'critical' ? 'bad' : 'warn'" class="shrink-0 capitalize">
          {{ a.severity }}
        </Chip>
      </button>

      <div class="px-4 py-3 border-t hairline">
        <Pager :page="page" :limit="20" :total="data.total" @page="(p) => (page = p)" />
      </div>
    </div>
  </div>
</template>
