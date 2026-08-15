<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowLeft, ArrowRight, Building2, Check, LogOut, ShieldCheck, SlidersHorizontal, Store } from 'lucide-vue-next';
import { api } from '../lib/api';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import Button from '../components/ui/Button.vue';
import Loading from '../components/ui/Loading.vue';
import WizardRow from '../components/setup/WizardRow.vue';
import WizardStepper from '../components/setup/WizardStepper.vue';

const { user, workspace, setWorkspace, signOut, can } = useAuth();
const router = useRouter();

/* Mirrors MARKETPLACES in config/zenvory.php — the slugs are validated there. */
const MARKETPLACES = [
  { slug: 'meesho', label: 'Meesho' },
  { slug: 'flipkart', label: 'Flipkart' },
  { slug: 'amazon', label: 'Amazon' },
  { slug: 'myntra', label: 'Myntra' },
  { slug: 'ajio', label: 'Ajio' },
  { slug: 'own_website', label: 'Own website' },
  { slug: 'other', label: 'Other' },
];

/* The real 15-character GSTIN, same pattern the server checks against. */
const GSTIN_RE = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/;

const MAX_FEE_PCT = 60;
const DEFAULT_FEE_PCT = '22';

const STEPS = [
  {
    key: 'identity', short: 'Business', title: 'Your business', icon: Building2,
    intro: 'Exports, invoices and claim letters all carry these details. Fill them in once here.',
  },
  {
    key: 'channels', short: 'Channels', title: 'Where you sell', icon: Store,
    intro: 'Your channels decide which report formats Zenvory expects, and the fee rate lets it show profit before the payment report lands.',
  },
  {
    key: 'operations', short: 'Operations', title: 'How you run', icon: SlidersHorizontal,
    intro: 'These three numbers decide when Zenvory speaks up — a return gone missing, a claim about to close, stock running thin.',
  },
];

/* Whole-number fields on step 3, matching the server's bounds. */
const NUMBERS = {
  return_window_days: { label: 'Return window', min: 1, max: 365 },
  claim_window_days: { label: 'Claim window', min: 1, max: 365 },
  low_stock_default: { label: 'Low-stock point', min: 1, max: 10000 },
};

/* Which step owns which field, in the order they appear on screen — the error
   summary follows this order, and it is how the wizard knows which step to jump
   back to when the server rejects a field. */
const STEP_OF_FIELD = {
  legal_name: 1, gstin: 1, city: 1, state: 1, address: 1,
  marketplaces: 2, fee_pct: 2,
  return_window_days: 3, claim_window_days: 3, low_stock_default: 3,
};
const FIELD_ORDER = Object.keys(STEP_OF_FIELD);

/* The server names the rate; the wizard shows a percentage. */
const SERVER_FIELD = { est_fee_rate: 'fee_pct' };

const fieldId = (name) => `zv-${name}`;
const focusField = (name) => document.getElementById(fieldId(name))?.focus();
const clampStep = (n) => Math.min(3, Math.max(1, Number(n) || 1));
const pctToRate = (pct) => Math.round(Number(pct) * 100) / 10000;

const rateToPct = (rate) => {
  const n = Number(rate);
  if (rate === null || rate === undefined || rate === '' || !Number.isFinite(n)) return DEFAULT_FEE_PCT;

  return String(Math.round(n * 10000) / 100);
};

function initialForm(ws) {
  const known = new Set(MARKETPLACES.map((m) => m.slug));

  return {
    legal_name: ws.legal_name || ws.name || '',
    gstin: ws.gstin || '',
    address: ws.address || '',
    city: ws.city || '',
    state: ws.state || '',
    marketplaces: Array.isArray(ws.marketplaces) ? ws.marketplaces.filter((s) => known.has(s)) : [],
    fee_pct: rateToPct(ws.est_fee_rate),
    return_window_days: String(ws.return_window_days ?? ''),
    claim_window_days: String(ws.claim_window_days ?? ''),
    low_stock_default: String(ws.low_stock_default ?? ''),
  };
}

function validateStep(step, f) {
  const e = {};

  if (step === 1) {
    const legal = f.legal_name.trim();
    if (!legal) e.legal_name = 'Enter the name your business is registered under';
    else if (legal.length > 191) e.legal_name = 'Keep the legal name under 191 characters';

    const gstin = f.gstin.trim();
    if (gstin && !GSTIN_RE.test(gstin)) e.gstin = 'A GSTIN is 15 characters, like 24ABCDE1234F1Z5';
    if (f.address.trim().length > 2000) e.address = 'Keep the address under 2000 characters';
    if (f.city.trim().length > 96) e.city = 'Keep the city under 96 characters';
    if (f.state.trim().length > 96) e.state = 'Keep the state under 96 characters';
  }

  if (step === 2) {
    if (!f.marketplaces.length) e.marketplaces = 'Pick at least one place you sell';

    const pct = Number(f.fee_pct);
    if (!String(f.fee_pct).trim() || !Number.isFinite(pct)) e.fee_pct = 'Enter the fee as a number, like 22';
    else if (pct < 0 || pct > MAX_FEE_PCT) e.fee_pct = `The fee rate has to be between 0% and ${MAX_FEE_PCT}%`;
  }

  if (step === 3) {
    for (const [key, rule] of Object.entries(NUMBERS)) {
      const raw = String(f[key]).trim();
      const n = Number(raw);
      if (!raw) e[key] = `${rule.label} is needed`;
      else if (!Number.isInteger(n)) e[key] = `${rule.label} has to be a whole number`;
      else if (n < rule.min || n > rule.max) e[key] = `${rule.label} has to be between ${rule.min} and ${rule.max}`;
    }
  }

  return e;
}

function stepPayload(step, f) {
  if (step === 1) {
    return {
      legal_name: f.legal_name.trim(),
      gstin: f.gstin.trim(),
      address: f.address.trim(),
      city: f.city.trim(),
      state: f.state.trim(),
    };
  }
  if (step === 2) return { marketplaces: f.marketplaces, est_fee_rate: pctToRate(f.fee_pct) };

  return {
    return_window_days: Number(f.return_window_days),
    claim_window_days: Number(f.claim_window_days),
    low_stock_default: Number(f.low_stock_default),
  };
}

/* Server errors arrive keyed by column; the wizard keys them by input name. */
const toClientErrors = (errors = {}) =>
  Object.fromEntries(Object.entries(errors).map(([k, v]) => [SERVER_FIELD[k] || k, v]));

/* ---------------- state ---------------- */

const form = ref(workspace.value ? initialForm(workspace.value) : null);
const step = ref(clampStep(workspace.value?.setup_step));
const errors = ref({});
const formError = ref(null);
const saveNote = ref(null);
const phase = ref('idle'); // idle | saving | error | done
const finished = ref(null);
const seeded = ref(!!workspace.value);

/* The session can land a beat after the first render — seed the form once. */
watch(workspace, (ws) => {
  if (seeded.value || !ws) return;
  seeded.value = true;
  form.value = initialForm(ws);
  step.value = clampStep(ws.setup_step);
});

/* Success holds for a moment so the seller sees it, then the app opens. */
watch(phase, (p) => {
  if (p !== 'done') return;
  setTimeout(() => {
    if (finished.value) setWorkspace(finished.value);
    router.replace('/admin');
  }, 700);
});

const meta = computed(() => STEPS[step.value - 1]);
const saving = computed(() => phase.value === 'saving');
const busy = computed(() => saving.value || phase.value === 'done');

const errorList = computed(() =>
  FIELD_ORDER.filter((name) => errors.value[name] && STEP_OF_FIELD[name] === step.value).map((name) => [
    name,
    errors.value[name],
  ]),
);

function setGstin(v) {
  form.value.gstin = v.replace(/\s+/g, '').toUpperCase().slice(0, 15);
}

function toggleMarketplace(slug) {
  const list = form.value.marketplaces;
  form.value.marketplaces = list.includes(slug) ? list.filter((s) => s !== slug) : [...list, slug];
}

/** Show a set of errors, jump to the step that owns the first one, focus it. */
async function showErrors(found, message) {
  errors.value = found;
  formError.value = message || null;
  phase.value = 'error';

  const first = FIELD_ORDER.find((name) => found[name]);
  if (first) {
    step.value = STEP_OF_FIELD[first];
    // Wait for the step to render — the field may be on a step just jumped back to.
    await nextTick();
    focusField(first);
  }
}

/* The server may reject a field the wizard let through (it is the authority). */
async function handleServerError(err) {
  if (err.status === 409) {
    // Setup was finished elsewhere — re-read the session and open the app.
    try {
      const d = await api.get('/auth/me');
      setWorkspace(d.workspace);
    } catch {
      /* a 401 already signs the user out */
    }
    router.replace('/admin');
    return true;
  }

  if (err.errors && Object.keys(err.errors).length) {
    await showErrors(toClientErrors(err.errors), err.message);
    return true;
  }

  return false;
}

async function goNext() {
  const found = validateStep(step.value, form.value);
  if (Object.keys(found).length) return showErrors(found);

  const target = step.value + 1;
  errors.value = {};
  formError.value = null;
  saveNote.value = null;
  phase.value = 'saving';

  try {
    const res = await api.patch('/workspace/setup/progress', {
      ...stepPayload(step.value, form.value),
      step: target,
    });
    setWorkspace(res.workspace);
  } catch (err) {
    if (await handleServerError(err)) return;
    // A failed save is not a reason to trap anyone on this screen.
    saveNote.value = 'Your progress could not be saved just now. Carry on — the details on screen are still here.';
  }

  phase.value = 'idle';
  step.value = target;
  window.scrollTo(0, 0);
}

function goBack() {
  errors.value = {};
  formError.value = null;
  phase.value = 'idle';
  step.value = Math.max(1, step.value - 1);
  window.scrollTo(0, 0);
}

async function finish() {
  const f = form.value;
  const found = { ...validateStep(1, f), ...validateStep(2, f), ...validateStep(3, f) };
  if (Object.keys(found).length) return showErrors(found);

  errors.value = {};
  formError.value = null;
  saveNote.value = null;
  phase.value = 'saving';

  try {
    const res = await api.post('/workspace/setup', {
      ...stepPayload(1, f),
      ...stepPayload(2, f),
      ...stepPayload(3, f),
    });
    finished.value = res.workspace;
    phase.value = 'done';
    toast.ok('Business setup saved');
  } catch (err) {
    if (await handleServerError(err)) return;
    formError.value = err.message;
    phase.value = 'error';
  }
}

const onSubmit = () => (step.value === STEPS.length ? finish() : goNext());
</script>

<template>
  <div v-if="!workspace || !form" class="min-h-screen grid place-items-center bg-paper">
    <Loading label="Opening your workspace" />
  </div>

  <div v-else class="min-h-screen bg-paper">
    <header class="border-b hairline bg-card/60">
      <div class="mx-auto flex max-w-[760px] items-center gap-3 px-4 py-3.5 sm:px-6">
        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-teal text-white">
          <svg
            viewBox="0 0 24 24"
            width="17"
            height="17"
            fill="none"
            stroke="currentColor"
            stroke-width="2.4"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M4 16l4.2-7.5L11.5 14l2.6-3.5L18 16" />
          </svg>
        </span>
        <div class="min-w-0">
          <p class="text-[11px] leading-none text-sub">Setting up</p>
          <p class="truncate font-display text-[15px] font-semibold leading-tight">{{ workspace.name }}</p>
        </div>
        <button
          type="button"
          class="ml-auto inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-[12.5px] text-sub hover:bg-ink/[.05] hover:text-ink"
          @click="signOut"
        >
          <LogOut :size="15" /> Sign out
        </button>
      </div>
    </header>

    <main class="mx-auto w-full max-w-[760px] px-4 py-7 sm:px-6 sm:py-10">
      <template v-if="can('manage_settings')">
        <span class="stub mb-2">Business setup</span>
        <h1 class="font-display text-[24px] font-bold leading-tight tracking-tight sm:text-[27px]">
          Three short steps, then your workspace opens
        </h1>
        <p class="mt-1.5 max-w-xl text-[13.5px] text-sub">
          {{ user?.name ? `${user.name.split(' ')[0]}, this` : 'This' }} is the one-time part. Everything here can be
          changed later in Settings.
        </p>

        <div class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-2">
          <WizardStepper :step="step" :steps="STEPS" />
          <p class="num text-[12px] text-sub">Step {{ step }} of {{ STEPS.length }}</p>
        </div>

        <div class="rise card mt-4 p-5 sm:p-6">
          <div v-if="phase === 'done'" class="py-8 text-center">
            <div class="mx-auto mb-3 grid h-11 w-11 place-items-center rounded-xl bg-teal-tint text-teal-deep">
              <ShieldCheck :size="21" />
            </div>
            <p class="font-display text-[16px] font-semibold">Setup done</p>
            <p class="mx-auto mt-1 max-w-sm text-[13px] text-sub">
              {{ workspace.name }} is ready. Opening your dashboard.
            </p>
          </div>

          <form v-else novalidate @submit.prevent="onSubmit">
            <div class="flex items-start gap-3">
              <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-teal-tint text-teal-deep">
                <component :is="meta.icon" :size="17" />
              </span>
              <div class="min-w-0">
                <h2 class="font-display text-[16px] font-semibold leading-tight">{{ meta.title }}</h2>
                <p class="mt-1 text-[12.5px] text-sub">{{ meta.intro }}</p>
              </div>
            </div>

            <div v-if="errorList.length > 0 || formError" role="alert" class="mt-5 rounded-lg border border-loss/35 bg-loss/[.07] p-3.5">
              <p class="text-[13px] font-semibold text-loss">
                {{ formError || 'Check these before you continue' }}
              </p>
              <ul v-if="errorList.length > 0" class="mt-1.5 space-y-1">
                <li v-for="[name, msg] in errorList" :key="name">
                  <button
                    type="button"
                    class="text-left text-[12.5px] text-loss underline underline-offset-2"
                    @click="focusField(name)"
                  >
                    {{ msg }}
                  </button>
                </li>
              </ul>
            </div>

            <div class="mt-5">
              <!-- step 1: business identity -->
              <div v-if="step === 1" class="grid gap-4 sm:grid-cols-2">
                <WizardRow
                  v-model="form.legal_name"
                  name="legal_name"
                  label="Legal name"
                  hint="The name on your GST certificate or current account. Often the same as your store name."
                  :error="errors.legal_name"
                  :maxlength="191"
                  autocomplete="organization"
                  row-class="sm:col-span-2"
                />
                <WizardRow
                  :model-value="form.gstin"
                  name="gstin"
                  label="GSTIN"
                  optional
                  hint="15 characters, like 24ABCDE1234F1Z5. Leave it blank if you are not registered — Settings takes it later."
                  :error="errors.gstin"
                  :maxlength="15"
                  spellcheck="false"
                  autocapitalize="characters"
                  input-class="num uppercase"
                  @update:model-value="setGstin"
                />
                <WizardRow
                  v-model="form.city"
                  name="city"
                  label="City"
                  optional
                  :error="errors.city"
                  :maxlength="96"
                  autocomplete="address-level2"
                />
                <WizardRow
                  v-model="form.state"
                  name="state"
                  label="State"
                  optional
                  :error="errors.state"
                  :maxlength="96"
                  autocomplete="address-level1"
                />
                <WizardRow
                  v-model="form.address"
                  name="address"
                  as="textarea"
                  :rows="2"
                  label="Pickup address"
                  optional
                  hint="Where your stock sits. It prints on exports and helps when you file a claim."
                  :error="errors.address"
                  row-class="sm:col-span-2"
                />
              </div>

              <!-- step 2: where you sell -->
              <div v-else-if="step === 2" class="space-y-5">
                <fieldset>
                  <legend class="label">Marketplaces you sell on</legend>
                  <div class="flex flex-wrap gap-2">
                    <button
                      v-for="(m, i) in MARKETPLACES"
                      :id="i === 0 ? 'zv-marketplaces' : undefined"
                      :key="m.slug"
                      type="button"
                      :aria-pressed="form.marketplaces.includes(m.slug)"
                      :class="[
                        'inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-[12.5px] font-medium transition',
                        form.marketplaces.includes(m.slug)
                          ? 'border-teal bg-teal-tint text-teal-deep'
                          : 'hairline bg-card text-sub hover:text-ink',
                      ]"
                      @click="toggleMarketplace(m.slug)"
                    >
                      <Check v-if="form.marketplaces.includes(m.slug)" :size="13" :stroke-width="3" />
                      {{ m.label }}
                    </button>
                  </div>
                  <p id="zv-marketplaces-hint" class="mt-1.5 text-[12px] text-sub">
                    Pick every place you sell today. You can add more later.
                  </p>
                  <p v-if="errors.marketplaces" id="zv-marketplaces-error" class="mt-1.5 text-[12px] font-medium text-loss">
                    {{ errors.marketplaces }}
                  </p>
                </fieldset>

                <WizardRow
                  v-model="form.fee_pct"
                  name="fee_pct"
                  label="Typical marketplace fee"
                  hint="Commission, shipping and the rest, as a share of the sale. Zenvory uses it to estimate profit until the payment report lands, then switches to the real settled figure. 22% suits most sellers."
                  :error="errors.fee_pct"
                  type="number"
                  inputmode="decimal"
                  min="0"
                  :max="MAX_FEE_PCT"
                  step="0.5"
                  suffix="%"
                  box-class="w-32"
                  input-class="num"
                />
              </div>

              <!-- step 3: operations -->
              <div v-else-if="step === 3" class="space-y-4">
                <WizardRow
                  v-model="form.return_window_days"
                  name="return_window_days"
                  label="Return window (days)"
                  hint="How long a return can stay in transit before Zenvory treats it as missing and worth chasing."
                  :error="errors.return_window_days"
                  type="number"
                  inputmode="numeric"
                  :min="NUMBERS.return_window_days.min"
                  :max="NUMBERS.return_window_days.max"
                  box-class="w-32"
                  input-class="num"
                />
                <WizardRow
                  v-model="form.claim_window_days"
                  name="claim_window_days"
                  label="Claim window (days)"
                  hint="Days you get to file a claim after an issue shows up. You are warned before the window closes."
                  :error="errors.claim_window_days"
                  type="number"
                  inputmode="numeric"
                  :min="NUMBERS.claim_window_days.min"
                  :max="NUMBERS.claim_window_days.max"
                  box-class="w-32"
                  input-class="num"
                />
                <WizardRow
                  v-model="form.low_stock_default"
                  name="low_stock_default"
                  label="Low-stock point (units)"
                  hint="Units left at which a SKU is flagged low, for every SKU that does not carry its own line."
                  :error="errors.low_stock_default"
                  type="number"
                  inputmode="numeric"
                  :min="NUMBERS.low_stock_default.min"
                  :max="NUMBERS.low_stock_default.max"
                  box-class="w-32"
                  input-class="num"
                />
              </div>
            </div>

            <div class="mt-7 flex flex-wrap items-center gap-2 border-t hairline pt-5">
              <Button v-if="step > 1" type="button" kind="ghost" :icon="ArrowLeft" :disabled="busy" @click="goBack">
                Back
              </Button>
              <Button
                v-if="step < STEPS.length"
                type="submit"
                class="ml-auto"
                :icon="ArrowRight"
                :busy="saving"
                :disabled="busy"
              >
                {{ saving ? 'Saving' : 'Next' }}
              </Button>
              <Button v-else type="submit" class="ml-auto" :icon="Check" :busy="saving" :disabled="busy">
                {{ saving ? 'Saving' : 'Finish setup' }}
              </Button>
            </div>

            <p v-if="saveNote" class="mt-3 text-[12px] text-gold">{{ saveNote }}</p>
          </form>
        </div>

        <p class="mt-4 text-[12px] text-sub">
          Your answers only shape defaults and estimates. Nothing here is locked in.
        </p>
      </template>

      <div v-else class="card p-6">
        <span class="stub mb-2">Business setup</span>
        <h1 class="font-display text-[20px] font-bold leading-tight">Waiting on the owner</h1>
        <p class="mt-2 max-w-md text-[13.5px] text-sub">
          {{ workspace.name }} has not finished its business setup, so the rest of Zenvory is closed for now. Ask the
          owner or an admin to sign in and complete it — it takes a couple of minutes.
        </p>
        <Button class="mt-5" kind="ghost" :icon="LogOut" @click="signOut">Sign out</Button>
      </div>
    </main>
  </div>
</template>
