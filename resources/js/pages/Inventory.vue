<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { Download, Plus, Boxes, SlidersHorizontal, Archive, PackagePlus } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { inr, num, ago } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import DataTable from '../components/DataTable.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Select from '../components/ui/Select.vue';
import Modal from '../components/ui/Modal.vue';
import Drawer from '../components/ui/Drawer.vue';
import Field from '../components/ui/Field.vue';
import Pager from '../components/ui/Pager.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';

const { can, workspace } = useAuth();
const route = useRoute();

const STOCK_PILLS = [
  { value: '', label: 'All stock' },
  { value: 'low', label: 'Low' },
  { value: 'out', label: 'Out' },
];

const MOVE_LABEL = {
  opening: 'Opening stock',
  adjust: 'Manual adjust',
  order_out: 'Order shipped',
  return_in: 'Return restocked',
  jobwork_out: 'Sent to job work',
  jobwork_in: 'Back from job work',
};

const columns = [
  { key: 'sku', label: 'SKU / product', sortKey: 'sku' },
  { key: 'category', label: 'Category', sortKey: 'category' },
  { key: 'stock_qty', label: 'Stock', sortKey: 'stock_qty', className: 'text-right' },
  { key: 'sold_30d', label: 'Sold 30d', className: 'text-right' },
  { key: 'cost_price', label: 'Cost', sortKey: 'cost_price', className: 'text-right' },
  { key: 'actions', label: '', className: 'text-right' },
];

const data = ref(null);
const loading = ref(true);
const page = ref(1);
const sort = ref({ sort: 'created_at', dir: 'desc' });
const stock = ref(route.query.stock || '');
const category = ref('');
const showArchived = ref(false);
const query = ref('');
const editing = ref(null); // null | {} | product
const adjusting = ref(null);
const detail = ref(null); // { item, movements }
const busy = ref(false);

const filters = computed(() => ({
  page: page.value,
  limit: 25,
  sort: sort.value.sort,
  dir: sort.value.dir,
  stock: stock.value,
  category: category.value,
  q: query.value,
  status: showArchived.value ? 'all' : 'active',
}));

function load() {
  loading.value = true;
  api
    .get('/products' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

const onSort = (key) => {
  sort.value = { sort: key, dir: sort.value.sort === key && sort.value.dir === 'desc' ? 'asc' : 'desc' };
};

async function act(fn, okMsg) {
  busy.value = true;
  try {
    await fn();
    toast.ok(okMsg);
    editing.value = null;
    adjusting.value = null;
    detail.value = null;
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

const categoryOptions = computed(() => [
  { value: '', label: 'All categories' },
  ...(data.value?.categories || []).map((c) => ({ value: c, label: c })),
]);

const lowLine = (p) => p.reorder_point ?? workspace.value?.low_stock_default ?? 5;

const usage = computed(() => data.value?.sku_usage);
const nearCap = computed(() => usage.value && usage.value.used / usage.value.limit >= 0.85);

const exportCsv = () =>
  downloadCSV('/products/export' + qs({ stock: stock.value, category: category.value, q: query.value }), 'inventory.csv')
    .catch((e) => toast.err(e.message));

function openDetail(p) {
  api
    .get(`/products/${p.id}`)
    .then((d) => {
      detail.value = d;
    })
    .catch((e) => toast.err(e.message));
}

/* ---- create / edit modal ---- */
const productForm = ref(null);
const isEdit = computed(() => !!editing.value?.id);

watch(editing, (p) => {
  productForm.value = p
    ? {
        sku: p.sku || '',
        name: p.name || '',
        category: p.category || '',
        cost_price: p.cost_price ?? '',
        packaging_cost: p.packaging_cost ?? '',
        gst_rate: p.gst_rate ?? 5,
        barcode: p.barcode || '',
        batch_no: p.batch_no || '',
        reorder_point: p.reorder_point ?? '',
        opening_stock: '',
      }
    : null;
});

function submitProduct() {
  const f = productForm.value;
  const body = {
    ...(isEdit.value
      ? {}
      : { sku: f.sku, opening_stock: f.opening_stock === '' ? undefined : Number(f.opening_stock) }),
    name: f.name,
    category: f.category || undefined,
    cost_price: f.cost_price === '' ? undefined : Number(f.cost_price),
    packaging_cost: f.packaging_cost === '' ? undefined : Number(f.packaging_cost),
    gst_rate: f.gst_rate === '' ? undefined : Number(f.gst_rate),
    barcode: f.barcode || undefined,
    batch_no: f.batch_no || undefined,
    reorder_point: f.reorder_point,
  };

  return isEdit.value
    ? act(() => api.patch(`/products/${editing.value.id}`, body), 'Product saved')
    : act(() => api.post('/products', body), 'Product added');
}

/* ---- adjust modal ---- */
const adjQty = ref('');
const adjNote = ref('');

watch(adjusting, (p) => {
  if (p) {
    adjQty.value = '';
    adjNote.value = '';
  }
});

const adjPreview = computed(() => (adjusting.value?.stock_qty ?? 0) + (parseInt(adjQty.value) || 0));
</script>

<template>
  <div>
    <PageHead
      eyebrow="Inventory"
      title="Your catalogue, counted"
      sub="Costs and stock per SKU — this is what powers profit math and the low-stock nudges."
    >
      <template #actions>
        <Button v-if="can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">Export</Button>
        <Button v-if="can('manage_products')" :icon="Plus" @click="editing = {}">Add product</Button>
      </template>
    </PageHead>

    <div
      v-if="usage"
      :class="[
        'flex items-center justify-between gap-3 rounded-lg border px-4 py-2.5 mb-5',
        nearCap ? 'border-gold/40 bg-gold/10' : 'hairline bg-card',
      ]"
    >
      <span class="text-[12.5px]">
        <span class="num font-semibold">{{ usage.used }}</span>
        <span class="text-sub">
          of {{ num(usage.limit) }} SKUs used on the {{ workspace?.plan_info?.label }} plan
        </span>
      </span>
      <div class="h-1.5 w-36 rounded-full bg-ink/10 overflow-hidden">
        <div
          :class="['h-full rounded-full', nearCap ? 'bg-gold' : 'bg-teal']"
          :style="{ width: `${Math.min(100, (usage.used / usage.limit) * 100)}%` }"
        />
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <Pills
        :options="STOCK_PILLS"
        :model-value="stock"
        @update:model-value="
          (v) => {
            stock = v;
            page = 1;
          }
        "
      />
      <div class="flex items-center gap-2">
        <Select
          class="!w-auto text-[13px]"
          :model-value="category"
          :options="categoryOptions"
          aria-label="Filter by category"
          @update:model-value="
            (v) => {
              category = v;
              page = 1;
            }
          "
        />
        <label class="flex items-center gap-1.5 text-[12.5px] text-sub cursor-pointer">
          <input
            type="checkbox"
            class="accent-[rgb(var(--teal))]"
            :checked="showArchived"
            @change="
              (e) => {
                showArchived = e.target.checked;
                page = 1;
              }
            "
          />
          Archived
        </label>
        <input
          class="field !w-48 text-[13px]"
          placeholder="Search SKU, name…"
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
      :sort="sort"
      sortable
      clickable-rows
      @sort="onSort"
      @row="openDetail"
    >
      <template #cell-sku="{ row }">
        <div>
          <span class="num font-medium text-[12.5px]">{{ row.sku }}</span>
          <p class="text-[12.5px] truncate max-w-[210px]">{{ row.name }}</p>
          <Chip v-if="row.auto_created" tone="warn" class="mt-0.5 !text-[10.5px]">Auto-created — add costs</Chip>
        </div>
      </template>

      <template #cell-category="{ row }">
        <span class="text-[12.5px] text-sub">{{ row.category || '—' }}</span>
      </template>

      <template #cell-stock_qty="{ row }">
        <div class="flex items-center justify-end gap-1.5">
          <span
            :class="[
              'num font-medium',
              row.stock_qty <= 0 ? 'text-loss' : row.stock_qty <= lowLine(row) ? 'text-gold' : '',
            ]"
          >
            {{ num(row.stock_qty) }}
          </span>
          <Chip v-if="row.stock_qty <= 0" tone="bad">Out</Chip>
          <Chip v-else-if="row.stock_qty <= lowLine(row)" tone="warn">Low</Chip>
        </div>
      </template>

      <template #cell-sold_30d="{ row }">
        <span class="num text-sub">{{ num(row.sold_30d) }}</span>
      </template>

      <template #cell-cost_price="{ row }">
        <span class="num">{{ inr(row.cost_price) }}</span>
      </template>

      <template #cell-actions="{ row }">
        <div class="flex items-center justify-end gap-1" @click.stop>
          <Chip v-if="row.status === 'archived'">Archived</Chip>
          <Button
            v-if="can('adjust_stock') && row.status === 'active'"
            kind="soft"
            size="sm"
            :icon="SlidersHorizontal"
            @click="adjusting = row"
          >
            Adjust
          </Button>
        </div>
      </template>

      <template #empty>
        <Empty
          :icon="Boxes"
          title="No products found"
          body="Add your first product, or import an orders report — unknown SKUs are created automatically."
        />
      </template>

      <template #footer>
        <Pager :page="page" :limit="25" :total="data?.total || 0" @page="(p) => (page = p)" />
      </template>
    </DataTable>

    <!-- create / edit modal -->
    <Modal
      v-if="editing && productForm"
      :open="!!editing"
      :title="isEdit ? `Edit ${editing.sku}` : 'Add product'"
      wide
      @close="editing = null"
    >
      <div class="grid sm:grid-cols-2 gap-4">
        <Field
          label="SKU"
          :hint="
            isEdit
              ? `SKU can't change once orders reference it.`
              : 'Must match the SKU in your marketplace reports.'
          "
        >
          <input v-model="productForm.sku" class="field num" :disabled="isEdit" />
        </Field>
        <Field label="Product name">
          <input v-model="productForm.name" class="field" />
        </Field>
        <Field label="Category">
          <input v-model="productForm.category" class="field" placeholder="Sarees, Kurtis…" />
        </Field>
        <Field label="GST rate (%)">
          <input v-model="productForm.gst_rate" type="number" class="field num" />
        </Field>
        <Field label="Cost price (₹)" hint="Per unit — drives profit math.">
          <input v-model="productForm.cost_price" type="number" class="field num" />
        </Field>
        <Field label="Packaging cost (₹)">
          <input v-model="productForm.packaging_cost" type="number" class="field num" />
        </Field>
        <Field label="Barcode">
          <input v-model="productForm.barcode" class="field num" />
        </Field>
        <Field label="Batch no.">
          <input v-model="productForm.batch_no" class="field" />
        </Field>
        <Field label="Reorder point" hint="Blank = workspace default.">
          <input v-model="productForm.reorder_point" type="number" class="field num" />
        </Field>
        <Field v-if="!isEdit" label="Opening stock">
          <input v-model="productForm.opening_stock" type="number" class="field num" />
        </Field>
      </div>
      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="editing = null">Cancel</Button>
        <Button :busy="busy" :icon="isEdit ? null : PackagePlus" @click="submitProduct">
          {{ isEdit ? 'Save product' : 'Add product' }}
        </Button>
      </div>
    </Modal>

    <!-- adjust stock modal -->
    <Modal
      v-if="adjusting"
      :open="!!adjusting"
      :title="`Adjust stock · ${adjusting.sku}`"
      @close="adjusting = null"
    >
      <p class="text-[13px] text-sub mb-4">
        Current stock: <span class="num font-medium text-ink">{{ num(adjusting.stock_qty) }}</span>
      </p>
      <div class="space-y-4">
        <Field label="Change" hint="Positive adds, negative deducts. Stock can't go below zero.">
          <input v-model="adjQty" type="number" class="field num" placeholder="e.g. 12 or -3" autofocus />
        </Field>
        <Field label="Note">
          <input v-model="adjNote" class="field" placeholder="Physical count, damage, sample…" />
        </Field>
        <p v-if="adjQty !== ''" class="text-[12.5px]">
          New stock will be
          <span :class="['num font-semibold', adjPreview < 0 ? 'text-loss' : 'text-teal-deep']">
            {{ num(adjPreview) }}
          </span>
        </p>
      </div>
      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="adjusting = null">Cancel</Button>
        <Button
          :busy="busy"
          :disabled="!adjQty || adjPreview < 0"
          @click="
            act(
              () =>
                api.post(`/products/${adjusting.id}/adjust`, {
                  qty: parseInt(adjQty),
                  note: adjNote || undefined,
                }),
              'Stock adjusted',
            )
          "
        >
          Apply
        </Button>
      </div>
    </Modal>

    <!-- product detail drawer -->
    <Drawer
      v-if="detail"
      :open="!!detail"
      :title="detail.item.name"
      :sub="`${detail.item.sku}${detail.item.category ? ' · ' + detail.item.category : ''}`"
      @close="detail = null"
    >
      <div class="grid grid-cols-2 gap-3 mb-5">
        <div
          v-for="s in [
            { label: 'In stock', value: num(detail.item.stock_qty) },
            { label: 'Cost / unit', value: inr(detail.item.cost_price) },
            { label: 'Packaging', value: inr(detail.item.packaging_cost) },
            { label: 'GST', value: `${detail.item.gst_rate}%` },
          ]"
          :key="s.label"
          class="rounded-lg border hairline p-3"
        >
          <p class="text-[11px] text-sub uppercase tracking-wide font-medium">{{ s.label }}</p>
          <p class="num font-semibold text-[16px] mt-0.5">{{ s.value }}</p>
        </div>
      </div>

      <p v-if="detail.item.barcode || detail.item.batch_no" class="text-[12.5px] text-sub mb-5">
        <template v-if="detail.item.barcode">
          Barcode <span class="num text-ink">{{ detail.item.barcode }}</span>
        </template>
        <template v-if="detail.item.barcode && detail.item.batch_no"> · </template>
        <template v-if="detail.item.batch_no">
          Batch <span class="num text-ink">{{ detail.item.batch_no }}</span>
        </template>
      </p>

      <span class="stub mb-2">Stock movements</span>
      <p v-if="detail.movements.length === 0" class="text-[12.5px] text-sub mt-2">No movements recorded yet.</p>
      <div class="mt-2 space-y-0">
        <div
          v-for="m in detail.movements"
          :key="m.id"
          class="flex items-center justify-between py-2 border-b hairline last:border-0"
        >
          <div>
            <p class="text-[13px]">{{ MOVE_LABEL[m.type] || m.type }}</p>
            <p class="text-[11.5px] text-sub">
              {{ m.note || m.ref || '' }}{{ m.user_name ? ` · ${m.user_name}` : '' }} · {{ ago(m.created_at) }}
            </p>
          </div>
          <span :class="['num font-medium', m.qty < 0 ? 'text-loss' : 'text-teal-deep']">
            {{ m.qty > 0 ? '+' : '' }}{{ m.qty }}
          </span>
        </div>
      </div>

      <template v-if="can('manage_products')" #footer>
        <div class="flex items-center justify-between">
          <Button
            v-if="detail.item.status === 'active'"
            kind="danger"
            size="sm"
            :icon="Archive"
            :busy="busy"
            @click="act(() => api.del(`/products/${detail.item.id}`), 'Product archived')"
          >
            Archive
          </Button>
          <Chip v-else>Archived</Chip>
          <Button
            size="sm"
            @click="
              () => {
                const p = detail.item;
                detail = null;
                editing = p;
              }
            "
          >
            Edit product
          </Button>
        </div>
      </template>
    </Drawer>
  </div>
</template>
