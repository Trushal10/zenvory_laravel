<script setup>
import { computed, ref, watch } from 'vue';
import { UserRound, Building2, Gauge, CreditCard, Check } from 'lucide-vue-next';
import { api } from '../lib/api';
import { inr, num } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Field from '../components/ui/Field.vue';
import Loading from '../components/ui/Loading.vue';

const { user, workspace, can, setUser, setWorkspace } = useAuth();

const TABS = [
  { key: 'profile', label: 'Profile', icon: UserRound },
  { key: 'workspace', label: 'Business', icon: Building2 },
  { key: 'thresholds', label: 'Thresholds', icon: Gauge },
  { key: 'plan', label: 'Plan', icon: CreditCard },
];

const THRESHOLDS = [
  { key: 'low_stock_default', label: 'Low-stock line (units)', hint: 'Default reorder point for SKUs without their own. Drives low-stock alerts.' },
  { key: 'return_window_days', label: 'Return window (days)', hint: 'How long after the expected date before a return counts as missing.' },
  { key: 'claim_window_days', label: 'Claim window (days)', hint: 'Deadline given to new claims — you get alerted before it closes.' },
  { key: 'settle_wait_days', label: 'Settlement wait (days)', hint: 'Delivered + unpaid past this = a settlement-pending alert.' },
  { key: 'cover_days_target', label: 'Stock cover target (days)', hint: 'Restock suggestions aim to cover this many days of recent sales.' },
];

const tab = ref('profile');

const tabs = computed(() =>
  TABS.filter(
    (t) =>
      t.key === 'profile' ||
      (t.key === 'plan' ? can('manage_billing') || can('view') : can('manage_settings') || can('view')),
  ),
);

const editable = computed(() => can('manage_settings'));
const canBill = computed(() => can('manage_billing'));
const busy = ref(false);

/* ---- profile ---- */
const profile = ref({ name: user.value?.name || '', phone: user.value?.phone || '' });
const pw = ref({ current_password: '', new_password: '', confirm: '' });

async function saveProfile() {
  busy.value = true;
  try {
    const res = await api.patch('/auth/me', { name: profile.value.name, phone: profile.value.phone });
    setUser(res.user);
    toast.ok('Profile saved');
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

async function changePassword() {
  if (pw.value.new_password !== pw.value.confirm) {
    toast.err("New passwords don't match");
    return;
  }
  busy.value = true;
  try {
    await api.patch('/auth/me', {
      current_password: pw.value.current_password,
      new_password: pw.value.new_password,
    });
    pw.value = { current_password: '', new_password: '', confirm: '' };
    toast.ok('Password changed');
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

/* ---- business details ---- */
const biz = ref(null);

watch(
  workspace,
  (ws) => {
    if (ws) {
      biz.value = {
        name: ws.name || '',
        legal_name: ws.legal_name || '',
        gstin: ws.gstin || '',
        address: ws.address || '',
      };
    }
  },
  { immediate: true },
);

async function saveBiz() {
  busy.value = true;
  try {
    const res = await api.patch('/workspace', biz.value);
    setWorkspace(res.workspace);
    toast.ok('Business details saved');
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

/* ---- operational thresholds ---- */
const thresholds = ref(null);

watch(
  workspace,
  (ws) => {
    if (ws) {
      thresholds.value = Object.fromEntries(THRESHOLDS.map(({ key }) => [key, ws[key] ?? '']));
    }
  },
  { immediate: true },
);

async function saveThresholds() {
  busy.value = true;
  try {
    const res = await api.patch('/workspace', thresholds.value);
    setWorkspace(res.workspace);
    toast.ok('Thresholds saved');
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

/* ---- plan ---- */
const plans = ref(null);
const planBusy = ref(null);

api
  .get('/workspace')
  .then((d) => {
    plans.value = d.plans;
  })
  .catch((e) => toast.err(e.message));

async function choose(key) {
  planBusy.value = key;
  try {
    const res = await api.post('/workspace/plan', { plan: key });
    setWorkspace(res.workspace);
    toast.ok(`Switched to ${plans.value[key].label}`);
  } catch (e) {
    toast.err(e.message);
  } finally {
    planBusy.value = null;
  }
}
</script>

<template>
  <div>
    <PageHead
      eyebrow="Settings"
      title="Tune the workspace"
      sub="Your profile, business details, the thresholds behind alerts, and the plan that sets your limits."
    />

    <div class="flex items-center gap-1.5 flex-wrap mb-6">
      <button
        v-for="t in tabs"
        :key="t.key"
        :class="[
          'inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[12.5px] font-medium border transition',
          tab === t.key ? 'bg-ink text-paper border-ink' : 'bg-card text-sub hairline hover:text-ink',
        ]"
        @click="tab = t.key"
      >
        <component :is="t.icon" :size="13.5" /> {{ t.label }}
      </button>
    </div>

    <!-- profile -->
    <div v-if="tab === 'profile'" class="grid lg:grid-cols-2 gap-5 max-w-4xl">
      <div class="card p-5">
        <h3 class="font-display font-semibold text-[15px] mb-4">Your details</h3>
        <div class="space-y-4">
          <Field label="Name"><input v-model="profile.name" class="field" /></Field>
          <Field label="Phone"><input v-model="profile.phone" class="field num" /></Field>
          <Field label="Email" hint="Email is your sign-in and can't be changed here.">
            <input class="field opacity-60" :value="user?.email || ''" disabled />
          </Field>
        </div>
        <Button class="mt-5" :busy="busy" @click="saveProfile">Save profile</Button>
      </div>

      <div class="card p-5">
        <h3 class="font-display font-semibold text-[15px] mb-4">Change password</h3>
        <div class="space-y-4">
          <Field label="Current password">
            <input v-model="pw.current_password" type="password" class="field" />
          </Field>
          <Field label="New password" hint="8+ characters.">
            <input v-model="pw.new_password" type="password" class="field" />
          </Field>
          <Field label="Confirm new password">
            <input v-model="pw.confirm" type="password" class="field" />
          </Field>
        </div>
        <Button
          class="mt-5"
          kind="ghost"
          :busy="busy"
          :disabled="!pw.current_password || pw.new_password.length < 8"
          @click="changePassword"
        >
          Update password
        </Button>
      </div>
    </div>

    <!-- business details -->
    <template v-else-if="tab === 'workspace'">
      <Loading v-if="!biz" />
      <div v-else class="card p-5 max-w-2xl">
        <h3 class="font-display font-semibold text-[15px] mb-1">Business details</h3>
        <p class="text-[12.5px] text-sub mb-4">Used on exports and (in a full deployment) invoices.</p>
        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="Workspace name"><input v-model="biz.name" class="field" :disabled="!editable" /></Field>
          <Field label="Legal name"><input v-model="biz.legal_name" class="field" :disabled="!editable" /></Field>
          <Field label="GSTIN"><input v-model="biz.gstin" class="field num" :disabled="!editable" /></Field>
          <Field label="Address" class="sm:col-span-2">
            <textarea v-model="biz.address" class="field" :rows="2" :disabled="!editable" />
          </Field>
        </div>
        <Button v-if="editable" class="mt-5" :busy="busy" @click="saveBiz">Save details</Button>
        <p v-else class="text-[12px] text-sub mt-4">Only admins and the owner can edit these.</p>
      </div>
    </template>

    <!-- operational thresholds -->
    <template v-else-if="tab === 'thresholds'">
      <Loading v-if="!thresholds" />
      <div v-else class="card p-5 max-w-2xl">
        <h3 class="font-display font-semibold text-[15px] mb-1">Operational thresholds</h3>
        <p class="text-[12.5px] text-sub mb-4">
          These numbers decide when Zenvory speaks up. Tune them to how your operation actually runs.
        </p>
        <div class="space-y-4">
          <Field v-for="t in THRESHOLDS" :key="t.key" :label="t.label" :hint="t.hint">
            <input
              v-model="thresholds[t.key]"
              type="number"
              min="0"
              max="365"
              class="field num !w-32"
              :disabled="!editable"
            />
          </Field>
        </div>
        <Button v-if="editable" class="mt-5" :busy="busy" @click="saveThresholds">Save thresholds</Button>
        <p v-else class="text-[12px] text-sub mt-4">Only admins and the owner can edit these.</p>
      </div>
    </template>

    <!-- plan -->
    <template v-else-if="tab === 'plan'">
      <Loading v-if="!plans" />
      <div v-else>
        <p class="text-[12.5px] text-sub mb-4 max-w-xl">
          Billing here is a mock — switching plans just changes your limits so you can feel the guardrails. You currently
          use <span class="num font-medium text-ink">{{ num(workspace?.sku_count) }}</span> SKUs.
        </p>
        <p v-if="!canBill" class="text-[12.5px] text-gold mb-4">Only the owner can change the plan.</p>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div
            v-for="(p, key) in plans"
            :key="key"
            :class="['card p-5 flex flex-col', key === workspace?.plan ? 'border-teal shadow-lift' : '']"
          >
            <div class="flex items-center justify-between">
              <h3 class="font-display font-semibold text-[15px]">{{ p.label }}</h3>
              <Chip v-if="key === workspace?.plan" tone="good"><Check :size="11" /> Current</Chip>
            </div>
            <p class="num font-semibold text-[22px] mt-2">
              <template v-if="p.price === 0">Free</template>
              <template v-else>
                {{ inr(p.price) }}<span class="text-[12px] text-sub font-normal">/mo</span>
              </template>
            </p>
            <ul class="text-[12.5px] text-sub mt-3 space-y-1 flex-1">
              <li>· {{ num(p.skuLimit) }} SKUs</li>
              <li>· {{ p.seats }} team seats</li>
              <li>· All modules included</li>
            </ul>
            <Button
              class="mt-4"
              size="sm"
              :kind="key === workspace?.plan ? 'ghost' : 'primary'"
              :disabled="key === workspace?.plan || !canBill"
              :busy="planBusy === key"
              @click="choose(key)"
            >
              {{ key === workspace?.plan ? 'Your plan' : 'Switch' }}
            </Button>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
