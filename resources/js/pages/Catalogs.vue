<script setup>
import { computed, ref, watch } from 'vue';
import { Download, Plus, LayoutGrid, Trash2, Pencil } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, dtFull, CATALOG_STATUS } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Select from '../components/ui/Select.vue';
import Modal from '../components/ui/Modal.vue';
import Drawer from '../components/ui/Drawer.vue';
import Field from '../components/ui/Field.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';
import Loading from '../components/ui/Loading.vue';

const { can } = useAuth();

/* Twelve fills the 3-column grid exactly four rows deep, so the page never ends
   on a ragged half row the way 25 (the list default) would. */
const LIMIT = 12;

const STATUS_PILLS = [
  { value: '', label: 'All' },
  { value: 'active', label: 'Active' },
  { value: 'draft', label: 'Draft' },
  { value: 'archived', label: 'Archived' },
];

const STATUS_OPTIONS = STATUS_PILLS.slice(1);

/* Mirrors MARKETPLACES in config/zenvory.php — the slugs are validated there. */
const CHANNELS = [
  { value: 'meesho', label: 'Meesho' },
  { value: 'flipkart', label: 'Flipkart' },
  { value: 'amazon', label: 'Amazon' },
  { value: 'myntra', label: 'Myntra' },
  { value: 'ajio', label: 'Ajio' },
  { value: 'own_website', label: 'Own website' },
  { value: 'other', label: 'Other' },
];
const CHANNEL_FILTER_OPTIONS = [{ value: '', label: 'Any channel' }, ...CHANNELS];
const channelLabel = (slug) => CHANNELS.find((c) => c.value === slug)?.label || slug;

/* The quality ring. r = 15.5 inside a 36-unit viewBox, so the dash array is in
   the same user units and the circumference is a plain number the template
   multiplies — no getTotalLength(), no layout read. */
const RING_R = 15.5;
const RING_C = 2 * Math.PI * RING_R;
const ringDash = (q) => `${(Math.max(0, Math.min(100, q || 0)) / 100) * RING_C} ${RING_C}`;

/* Three bands, drawn with currentColor so one class colours ring and number
   together. `loss` is this palette's red — the tone Chip already uses for
   `bad` — so nothing new enters the colour set. */
const ringTone = (q) => (q >= 75 ? 'text-teal' : q >= 50 ? 'text-gold' : 'text-loss');

const data = ref(null);
const loading = ref(true);

/* `busy` locks every mutating control while one write is in flight; `pending`
   names the control that should actually spin — a variant id, 'add', 'catalog'.
   Without the second one a single variant link spins the delete button on every
   row, the add button and both footer buttons at once. Same split Mapping.vue
   and Team.vue use. */
const busy = ref(false);
const pending = ref('');

const page = ref(1);
const status = ref('');
const channel = ref('');
const query = ref('');

const filters = computed(() => ({
  page: page.value,
  limit: LIMIT,
  status: status.value,
  channel_code: channel.value,
  q: query.value,
}));

/** Is the grid narrowed by anything? The empty state reads differently if so. */
const narrowed = computed(() => !!(status.value || channel.value || query.value));

function load() {
  loading.value = true;
  api
    .get('/catalogs' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

/**
 * Run one mutation. Returns the response on success and null on failure, so a
 * caller can decide what to refresh without a second try/catch of its own.
 * `key` is the control that spins while it runs.
 */
async function run(fn, okMsg, key = '') {
  busy.value = true;
  pending.value = key;
  try {
    const out = await fn();
    toast.ok(okMsg);
    return out;
  } catch (e) {
    toast.err(e.message);
    return null;
  } finally {
    busy.value = false;
    pending.value = '';
  }
}

const exportCsv = () =>
  downloadCSV(
    '/catalogs/export' + qs({ status: status.value, channel_code: channel.value, q: query.value }),
    'catalogs.csv',
  ).catch((e) => toast.err(e.message));

/* ---- detail drawer ---- */
const openId = ref(null);
const detail = ref(null);
const detailLoading = ref(false);
const products = ref([]);

const productOptions = computed(() => [
  { value: '', label: 'Not linked' },
  ...products.value.map((p) => ({ value: p.id, label: `${p.sku} — ${p.name}` })),
]);

/**
 * The picker is fed the first 200 SKUs (see loadProducts). A variant already
 * linked to a product outside that window would render as a BLANK control —
 * Select falls back to its placeholder when no option matches its value — which
 * reads as broken and is indistinguishable from "Not linked". The row already
 * carries the joined product_sku/product_name, so that one option is appended
 * for exactly this case.
 */
function optionsFor(variant) {
  const base = productOptions.value;
  if (!variant.product_id || base.some((o) => o.value === variant.product_id)) return base;

  return [...base, { value: variant.product_id, label: `${variant.product_sku} — ${variant.product_name}` }];
}

/* The internal SKU list is the same for every catalog, so it is fetched once
   for the session rather than on each drawer open. */
function loadProducts() {
  if (products.value.length > 0) return;
  api
    .get('/products' + qs({ limit: 200, sort: 'sku', dir: 'asc' }))
    .then((d) => {
      products.value = d.items;
    })
    .catch((e) => toast.err(e.message));
}

async function loadDetail() {
  if (!openId.value) return;
  detailLoading.value = true;
  try {
    detail.value = await api.get(`/catalogs/${openId.value}`);
  } catch (e) {
    toast.err(e.message);
    openId.value = null;
  } finally {
    detailLoading.value = false;
  }
}

const blankVariant = () => ({ sku: '', size: '', colour: '', price: '' });
const newVariant = ref(blankVariant());

watch(openId, (id) => {
  detail.value = null;
  newVariant.value = blankVariant();
  if (!id) return;
  loadProducts();
  loadDetail();
});

/* Every variant write moves the parent's quality score, so the drawer and the
   grid behind it are both refreshed. */
async function afterVariantChange() {
  await loadDetail();
  load();
}

async function addVariant() {
  const v = newVariant.value;
  const out = await run(
    () =>
      api.post(`/catalogs/${openId.value}/variants`, {
        sku: v.sku,
        size: v.size || undefined,
        colour: v.colour || undefined,
        price: v.price === '' ? undefined : Number(v.price),
      }),
    'Variant added',
    'add',
  );
  if (!out) return;
  newVariant.value = blankVariant();
  afterVariantChange();
}

async function linkVariant(variant, productId) {
  if ((variant.product_id || '') === productId) return;
  const out = await run(
    () => api.patch(`/catalogs/${openId.value}/variants/${variant.id}`, { product_id: productId }),
    productId ? 'Variant linked' : 'Variant unlinked',
    variant.id,
  );
  if (!out) return;
  afterVariantChange();
}

async function removeVariant(variant) {
  if (!window.confirm(`Remove variant ${variant.sku} from this catalog?`)) return;
  const out = await run(
    () => api.del(`/catalogs/${openId.value}/variants/${variant.id}`),
    'Variant removed',
    variant.id,
  );
  if (!out) return;
  afterVariantChange();
}

async function removeCatalog() {
  const c = detail.value?.catalog;
  if (!c) return;
  if (!window.confirm(`Delete "${c.name}"? Its variants go with it and this can't be undone.`)) return;

  const out = await run(() => api.del(`/catalogs/${c.id}`), 'Catalog deleted', 'catalog');
  if (!out) return;
  openId.value = null;
  load();
}

/* ---- create / edit modal ---- */
const blankForm = () => ({
  name: '',
  catalog_ref: '',
  channel_code: 'meesho',
  price: '',
  image_count: 0,
  status: 'active',
  description: '',
});

const formOpen = ref(false);
const formId = ref(null); // null => creating
const form = ref(blankForm());

function openCreate() {
  formId.value = null;
  form.value = blankForm();
  formOpen.value = true;
}

function openEdit(c) {
  formId.value = c.id;
  form.value = {
    name: c.name,
    catalog_ref: c.catalog_ref || '',
    channel_code: c.channel_code,
    price: c.price ?? '',
    image_count: c.image_count ?? 0,
    status: c.status,
    description: c.description || '',
  };
  formOpen.value = true;
}

async function saveCatalog() {
  const f = form.value;
  const body = {
    name: f.name.trim(),
    // Sent even when blank: the server reads the key's presence, so an emptied
    // ref or description clears the column instead of silently keeping the old one.
    catalog_ref: f.catalog_ref.trim(),
    description: f.description.trim(),
    channel_code: f.channel_code,
    status: f.status,
    image_count: Number(f.image_count || 0),
    price: f.price === '' ? undefined : Number(f.price),
  };

  const out = formId.value
    ? await run(() => api.patch(`/catalogs/${formId.value}`, body), 'Catalog saved', 'form')
    : await run(() => api.post('/catalogs', body), 'Catalog created', 'form');
  if (!out) return;

  formOpen.value = false;
  if (openId.value) await loadDetail();
  load();
}
</script>

<template>
  <div>
    <PageHead
      eyebrow="Listings"
      title="Catalogs"
      sub="Your marketplace listings and their variants — and how much of each one is actually finished. Link a variant to an internal SKU and orders carrying that variant's code import against the real product, with its real cost price."
    >
      <template #actions>
        <Button v-if="can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">Export</Button>
        <Button v-if="can('manage_catalogs')" :icon="Plus" @click="openCreate">New catalog</Button>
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
          :model-value="channel"
          :options="CHANNEL_FILTER_OPTIONS"
          aria-label="Filter by channel"
          @update:model-value="
            (v) => {
              channel = v;
              page = 1;
            }
          "
        />
        <input
          class="field !w-48 text-[13px]"
          placeholder="Search name, ref…"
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

    <div v-if="loading" class="card">
      <Loading label="Loading catalogs" />
    </div>

    <div v-else-if="!data?.items?.length" class="card">
      <!-- Two different empties: a workspace with no listings at all needs the
           pitch, one that has simply filtered them out needs to be told that. -->
      <Empty
        :icon="LayoutGrid"
        :title="narrowed ? 'No catalogs match' : 'No catalogs here'"
        :body="
          narrowed
            ? 'Nothing on this channel, status or search. Clear the filters to see the rest of your listings.'
            : 'Add the listings you run on each marketplace, then link their variants to your internal SKUs so every order lands on a known cost price.'
        "
      >
        <template v-if="can('manage_catalogs') && !narrowed" #action>
          <Button :icon="Plus" @click="openCreate">New catalog</Button>
        </template>
      </Empty>
    </div>

    <template v-else>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <button
          v-for="c in data.items"
          :key="c.id"
          class="card card-hover p-4 text-left"
          @click="openId = c.id"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="font-medium text-[13.5px] truncate">{{ c.name }}</p>
              <p class="num text-[11.5px] text-sub truncate">
                {{ c.catalog_ref || 'No ref' }} · {{ channelLabel(c.channel_code) }}
              </p>
            </div>

            <!-- completeness ring: description, images, price, linked variants -->
            <svg
              viewBox="0 0 36 36"
              class="w-11 h-11 shrink-0"
              :class="ringTone(c.quality)"
              role="img"
              :aria-label="`Listing quality ${c.quality} out of 100`"
            >
              <circle
                cx="18"
                cy="18"
                :r="RING_R"
                fill="none"
                stroke="currentColor"
                stroke-width="3"
                class="opacity-[.15]"
              />
              <circle
                cx="18"
                cy="18"
                :r="RING_R"
                fill="none"
                stroke="currentColor"
                stroke-width="3"
                stroke-linecap="round"
                :stroke-dasharray="ringDash(c.quality)"
                transform="rotate(-90 18 18)"
              />
              <text
                x="18"
                y="18"
                text-anchor="middle"
                dominant-baseline="central"
                font-size="11"
                class="fill-current font-mono"
              >
                {{ c.quality }}
              </text>
            </svg>
          </div>

          <div class="flex items-center justify-between gap-2 mt-3">
            <StatusChip :meta="CATALOG_STATUS" :value="c.status" />
            <span class="num text-[13px]">{{ inr(c.price) }}</span>
          </div>

          <div class="flex items-center gap-2 mt-2.5 text-[11.5px] text-sub">
            <Chip :tone="c.variant_count > 0 && c.linked_count === c.variant_count ? 'good' : 'warn'">
              {{ num(c.linked_count) }}/{{ num(c.variant_count) }} linked
            </Chip>
            <span>{{ num(c.image_count) }} image{{ c.image_count === 1 ? '' : 's' }}</span>
          </div>
        </button>
      </div>

      <div class="mt-4 px-1">
        <Pager :page="page" :limit="LIMIT" :total="data?.total || 0" @page="(p) => (page = p)" />
      </div>
    </template>

    <!-- detail drawer -->
    <Drawer
      :open="!!openId"
      :title="detail?.catalog?.name || 'Catalog'"
      :sub="
        detail?.catalog
          ? `${detail.catalog.catalog_ref || 'No ref'} · ${channelLabel(detail.catalog.channel_code)} · added ${dtFull(detail.catalog.created_at)}`
          : ''
      "
      @close="openId = null"
    >
      <Loading v-if="detailLoading && !detail" label="Loading catalog" />

      <template v-else-if="detail">
        <div class="flex items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <StatusChip :meta="CATALOG_STATUS" :value="detail.catalog.status" />
            <span class="num text-[13px]">{{ inr(detail.catalog.price) }}</span>
          </div>
          <span :class="['text-[12px] font-medium', ringTone(detail.catalog.quality)]">
            {{ detail.catalog.quality }}% complete
          </span>
        </div>

        <p v-if="detail.catalog.description" class="text-[13px] text-sub mt-3">
          {{ detail.catalog.description }}
        </p>
        <p v-else class="text-[13px] text-sub mt-3">
          No description yet — writing one is worth 25 points of the score.
        </p>

        <div class="flex items-center gap-1.5 mt-3">
          <Chip :tone="detail.catalog.image_count >= 3 ? 'good' : 'warn'">
            {{ num(detail.catalog.image_count) }} image{{ detail.catalog.image_count === 1 ? '' : 's' }}
          </Chip>
          <Chip
            :tone="
              detail.catalog.variant_count > 0 && detail.catalog.linked_count === detail.catalog.variant_count
                ? 'good'
                : 'warn'
            "
          >
            {{ num(detail.catalog.linked_count) }}/{{ num(detail.catalog.variant_count) }} linked
          </Chip>
        </div>

        <div class="flex items-center justify-between gap-2 mt-5 mb-2">
          <span class="stub">Variants</span>
          <span class="text-[11.5px] text-sub">Link each one to an internal SKU</span>
        </div>

        <div v-if="detail.variants.length === 0" class="rounded-lg border hairline p-3.5 text-[12.5px] text-sub">
          No variants on this catalog yet.
        </div>

        <div v-else class="space-y-2">
          <div v-for="v in detail.variants" :key="v.id" class="rounded-lg border hairline p-3">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="num text-[13px] font-medium truncate">{{ v.sku }}</p>
                <p class="text-[11.5px] text-sub">
                  {{ [v.size, v.colour].filter(Boolean).join(' · ') || 'No size or colour' }}
                </p>
              </div>
              <div class="flex items-center gap-1 shrink-0">
                <span class="num text-[12.5px]">{{ inr(v.price) }}</span>
                <Button
                  v-if="can('manage_catalogs')"
                  kind="bare"
                  size="sm"
                  :icon="Trash2"
                  title="Remove variant"
                  :busy="pending === v.id"
                  :disabled="busy"
                  @click="removeVariant(v)"
                />
              </div>
            </div>

            <div class="mt-2">
              <Select
                v-if="can('manage_catalogs')"
                class="text-[12.5px]"
                :model-value="v.product_id || ''"
                :options="optionsFor(v)"
                :disabled="busy"
                :aria-label="`Internal SKU for ${v.sku}`"
                @update:model-value="(pid) => linkVariant(v, pid)"
              />
              <p v-else class="text-[12px] text-sub">
                {{ v.product_sku ? `${v.product_sku} — ${v.product_name}` : 'Not linked' }}
              </p>
            </div>
          </div>
        </div>

        <!-- add a variant -->
        <div v-if="can('manage_catalogs')" class="rounded-lg border hairline p-3 mt-3">
          <span class="stub mb-2">Add a variant</span>
          <div class="grid sm:grid-cols-2 gap-2">
            <input v-model="newVariant.sku" class="field num text-[13px]" placeholder="Marketplace SKU" />
            <input v-model="newVariant.size" class="field text-[13px]" placeholder="Size" />
            <input v-model="newVariant.colour" class="field text-[13px]" placeholder="Colour" />
            <input v-model="newVariant.price" type="number" min="0" class="field num text-[13px]" placeholder="Price" />
          </div>
          <div class="flex justify-end mt-2">
            <Button
              kind="soft"
              size="sm"
              :icon="Plus"
              :busy="pending === 'add'"
              :disabled="busy || !newVariant.sku.trim()"
              @click="addVariant"
            >
              Add variant
            </Button>
          </div>
        </div>
      </template>

      <template #footer>
        <div class="flex items-center justify-between gap-2">
          <!-- "Read-only access" is for someone who genuinely lacks the
               permission — not for a manager whose drawer is still loading. -->
          <Button
            v-if="can('manage_catalogs') && detail"
            kind="danger"
            size="sm"
            :icon="Trash2"
            :busy="pending === 'catalog'"
            :disabled="busy"
            @click="removeCatalog"
          >
            Delete catalog
          </Button>
          <span v-else-if="!can('manage_catalogs')" class="text-[12px] text-sub">Read-only access</span>
          <span v-else />
          <Button
            v-if="can('manage_catalogs') && detail"
            :icon="Pencil"
            :disabled="busy"
            @click="openEdit(detail.catalog)"
          >
            Edit details
          </Button>
        </div>
      </template>
    </Drawer>

    <!-- create / edit modal -->
    <Modal :open="formOpen" :title="formId ? 'Edit catalog' : 'New catalog'" wide @close="formOpen = false">
      <div class="grid sm:grid-cols-2 gap-4">
        <Field label="Catalog name" class="sm:col-span-2">
          <input v-model="form.name" class="field" placeholder="Rayon kurti set — festive" autofocus />
        </Field>
        <Field label="Catalog ref" hint="The number the marketplace panel shows. One per workspace.">
          <input v-model="form.catalog_ref" class="field num" placeholder="MSH-84021" />
        </Field>
        <Field label="Channel">
          <Select v-model="form.channel_code" :options="CHANNELS" />
        </Field>
        <Field label="Price (₹)">
          <input v-model="form.price" type="number" min="0" class="field num" />
        </Field>
        <Field label="Images on the listing" hint="Three or more earns a quarter of the score.">
          <input v-model="form.image_count" type="number" min="0" class="field num" />
        </Field>
        <Field label="Status">
          <Select v-model="form.status" :options="STATUS_OPTIONS" />
        </Field>
        <Field label="Description" class="sm:col-span-2">
          <textarea v-model="form.description" class="field" :rows="3" placeholder="What the listing sells, in the words the marketplace shows." />
        </Field>
      </div>

      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" :disabled="busy" @click="formOpen = false">Cancel</Button>
        <Button :busy="pending === 'form'" :disabled="busy || !form.name.trim()" @click="saveCatalog">
          {{ formId ? 'Save changes' : 'Create catalog' }}
        </Button>
      </div>
    </Modal>
  </div>
</template>
