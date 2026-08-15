<script setup>
import { computed, ref } from 'vue';
import { Download, FileBarChart2, Lock } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Field from '../components/ui/Field.vue';
import Select from '../components/ui/Select.vue';
import DateField from '../components/ui/DateField.vue';
import Loading from '../components/ui/Loading.vue';

const { can } = useAuth();
const allowed = computed(() => can('export_reports'));

/* param → input renderer. Anything not listed renders as plain text. */
const PARAM_DEFS = {
  from: { label: 'From', type: 'date' },
  to: { label: 'To', type: 'date' },
  status: { label: 'Status', type: 'text', placeholder: 'e.g. delivered' },
  payment: { label: 'Payment', type: 'select', options: ['', 'pending', 'settled'] },
  type: { label: 'Type', type: 'text', placeholder: 'e.g. rto' },
  stock: { label: 'Stock', type: 'select', options: ['', 'low', 'out'] },
  sku: { label: 'SKU', type: 'text' },
  q: { label: 'Search', type: 'text' },
};

const catalog = ref(null);
const values = ref({}); // { reportKey: { param: value } }
const busy = ref(null);

api
  .get('/reports')
  .then((d) => {
    catalog.value = d.items;
  })
  .catch((e) => toast.err(e.message));

const def = (p) => PARAM_DEFS[p] || { label: p, type: 'text' };

const valueOf = (key, param) => values.value[key]?.[param] ?? '';

/* The catalog gives bare strings; '' is the 'no filter' row, labelled Any. */
const optionsOf = (p) => def(p).options.map((o) => ({ value: o, label: o || 'Any' }));

function setVal(key, param, v) {
  values.value = { ...values.value, [key]: { ...values.value[key], [param]: v } };
}

async function download(report) {
  busy.value = report.key;
  try {
    const params = values.value[report.key] || {};
    // paths in the catalog are absolute (/api/v1/…); downloadCSV prefixes /api/v1
    const rel = report.path.replace(/^\/api\/v1/, '');
    await downloadCSV(rel + qs(params), `${report.key}.csv`);
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = null;
  }
}
</script>

<template>
  <div>
    <PageHead
      eyebrow="Reports"
      title="Take the numbers with you"
      sub="Every export is a clean CSV that opens straight in Excel or Sheets — filtered exactly how you set it here."
    />

    <div
      v-if="!allowed"
      class="rounded-lg border border-gold/40 bg-gold/10 px-4 py-3 text-[13px] mb-5 flex items-center gap-2"
    >
      <Lock :size="14" /> Your role can't export reports. Ask an admin to change your role if you need these.
    </div>

    <Loading v-if="!catalog" />

    <div v-else class="grid md:grid-cols-2 gap-4">
      <div v-for="r in catalog" :key="r.key" class="card p-5">
        <div class="flex items-start gap-3">
          <div class="w-9 h-9 rounded-lg bg-teal-tint text-teal-deep flex items-center justify-center shrink-0">
            <FileBarChart2 :size="16" />
          </div>
          <div class="min-w-0">
            <h3 class="font-display font-semibold text-[15px]">{{ r.title }}</h3>
            <p class="text-[12.5px] text-sub mt-0.5">{{ r.desc }}</p>
          </div>
        </div>

        <div v-if="r.params?.length > 0" class="grid grid-cols-2 gap-2.5 mt-4">
          <Field v-for="p in r.params" :key="p" :label="def(p).label">
            <Select
              v-if="def(p).type === 'select'"
              class="text-[13px]"
              :model-value="valueOf(r.key, p)"
              :options="optionsOf(p)"
              :aria-label="def(p).label"
              @update:model-value="(v) => setVal(r.key, p, v)"
            />
            <DateField
              v-else-if="def(p).type === 'date'"
              class="field num text-[13px]"
              :model-value="valueOf(r.key, p)"
              :aria-label="def(p).label"
              @update:model-value="(v) => setVal(r.key, p, v)"
            />
            <input
              v-else
              :type="def(p).type"
              class="field text-[13px]"
              :placeholder="def(p).placeholder"
              :value="valueOf(r.key, p)"
              @input="(e) => setVal(r.key, p, e.target.value)"
            />
          </Field>
        </div>

        <Button
          class="mt-4"
          kind="soft"
          :icon="Download"
          :busy="busy === r.key"
          :disabled="!allowed"
          @click="download(r)"
        >
          Download CSV
        </Button>
      </div>
    </div>
  </div>
</template>
