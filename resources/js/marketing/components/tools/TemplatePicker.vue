<script setup>
/**
 * Zenvory — shipping label cropper: THE TEMPLATE PICKER.
 *
 * Two ways to say where the labels are: let the tool look at the page, or lay a
 * grid over it. Auto detection is first because it is right most of the time; a
 * template is the answer when the sheet has no whitespace to read, or when
 * detection came back with five boxes instead of four.
 *
 * The numbers are EDITABLE and the copy says so. `templates.js` is honest about
 * where they came from — sheets measured at 100% and rounded to the millimetre —
 * and a marketplace can re-flow its export whenever it likes. So rows, columns,
 * gap and margin are number inputs, not fixed facts, and every change is pushed
 * straight up so the boxes move on the preview while the seller types.
 *
 * Every value that leaves here has been through `clampTemplate`, which is what
 * stops an empty input (NaN) becoming a page of invisible boxes.
 *
 * Radios, not buttons: this is a single choice from a known set, so the native
 * control is correct — arrow keys move through the group, the label is read out
 * with the choice, and the browser handles the rest.
 */
import { computed, ref, useId, watch } from 'vue';
import { RotateCcw, ScanLine } from 'lucide-vue-next';
import {
  AUTO_TEMPLATE_ID,
  TEMPLATES,
  TEMPLATE_LIMITS,
  clampTemplate,
  getTemplate,
} from '../../lib/labels/templates';

const props = defineProps({
  value: { type: [Object, String], default: AUTO_TEMPLATE_ID },
  disabled: { type: Boolean, default: false },
  detectedCount: { type: Number, default: null },
});

const emit = defineEmits(['change']);

const uid = useId();

/** The editable numbers, in the order a seller thinks about them. */
const FIELDS = [
  { key: 'rows', label: 'Rows', hint: 'down the page', integer: true },
  { key: 'cols', label: 'Columns', hint: 'across the page', integer: true },
  { key: 'gutter', label: 'Gap', hint: 'mm between labels', integer: false },
  { key: 'margin', label: 'Margin', hint: 'mm around the edge', integer: false },
];

const template = computed(() => clampTemplate(props.value) || clampTemplate(AUTO_TEMPLATE_ID));
const grid = computed(() => template.value.mode === 'grid');
const perSheet = computed(() => (grid.value ? template.value.rows * template.value.cols : null));

/**
 * Margins may be one number or one per side. Every shipped template uses a
 * single number and the editor offers a single field, so an object margin is
 * read from its top edge and written back as a scalar.
 */
function marginValue(margin) {
  if (margin && typeof margin === 'object') return Number(margin.top) || 0;

  return Number(margin) || 0;
}

/** Has the seller moved this template off its shipped numbers? */
const edited = computed(() => {
  if (!grid.value) return false;

  const base = clampTemplate(getTemplate(template.value.id));
  if (!base || base.mode !== 'grid') return false;

  return (
    base.rows !== template.value.rows ||
    base.cols !== template.value.cols ||
    base.gutter !== template.value.gutter ||
    marginValue(base.margin) !== marginValue(template.value.margin)
  );
});

/**
 * Half-typed field values, keyed by field name. A number input has to be allowed
 * to be empty for a moment while it is being retyped, and an empty input parses
 * as NaN — so the raw string lives here and the clamped number lives in the
 * template. Cleared whenever the template itself changes.
 */
const typing = ref({});

watch(() => template.value.id, () => {
  typing.value = {};
});

const shownValue = (field) => {
  if (field.key in typing.value) return typing.value[field.key];
  const current = field.key === 'margin' ? marginValue(template.value.margin) : template.value[field.key];

  return String(current);
};

function editField(key, raw) {
  typing.value = { ...typing.value, [key]: raw };

  if (raw.trim() === '') return; // wait for a number before moving the boxes

  const parsed = Number(raw);
  if (!Number.isFinite(parsed)) return;

  emit('change', clampTemplate({ ...template.value, [key]: parsed }));
}

/** Drop the raw string on blur so the field snaps to the clamped value. */
function settleField(key) {
  if (!(key in typing.value)) return;
  const next = { ...typing.value };
  delete next[key];
  typing.value = next;
}

function pick(id) {
  const chosen = clampTemplate(getTemplate(id));
  if (!chosen) return;

  // Also covers Reset, which re-picks the template already selected.
  typing.value = {};
  emit('change', chosen);
}
</script>

<template>
  <div class="w-full">
    <fieldset :disabled="disabled" class="min-w-0">
      <legend class="mb-4 font-mono text-[11px] uppercase leading-none tracking-[0.18em] text-sub">
        Sheet layout
      </legend>

      <div class="grid gap-3 sm:grid-cols-2">
        <label v-for="option in TEMPLATES" :key="option.id" class="relative block">
          <input
            type="radio"
            :name="`${uid}-template`"
            :value="option.id"
            :checked="option.id === template.id"
            class="peer sr-only"
            @change="pick(option.id)"
          />

          <span
            :class="[
              'flex h-full cursor-pointer flex-col gap-1.5 rounded-xl2 border p-4 transition duration-200 ease-spring',
              'peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2',
              'peer-focus-visible:outline-teal-500',
              option.id === template.id
                ? 'border-teal-500 bg-teal-50 shadow-hair'
                : 'border-ink/10 bg-card shadow-hair hover:border-ink/25',
              disabled ? 'cursor-not-allowed opacity-60' : '',
            ]"
          >
            <span class="flex items-start justify-between gap-3">
              <span class="flex items-center gap-2 font-display text-[1rem] font-semibold leading-snug text-ink">
                <ScanLine
                  v-if="option.mode === 'auto'"
                  :size="18"
                  :stroke-width="1.75"
                  aria-hidden="true"
                  class="shrink-0 text-teal-500"
                />
                {{ option.label }}
              </span>

              <span
                v-if="option.mode === 'grid'"
                class="shrink-0 font-mono text-[11px] leading-none tabular-nums text-sub"
              >
                {{ option.rows }} × {{ option.cols }}
              </span>
            </span>

            <span class="text-[0.8125rem] leading-relaxed text-sub">{{ option.description }}</span>

            <span
              v-if="option.mode === 'auto' && Number.isFinite(detectedCount)"
              class="mt-1 font-mono text-[11px] uppercase leading-none tracking-[0.14em] tabular-nums text-teal-700"
            >
              Found {{ String(detectedCount).padStart(2, '0') }} on this page
            </span>
          </span>
        </label>
      </div>

      <div v-if="grid" class="mt-5 rounded-xl2 border border-ink/10 bg-paper p-4 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
          <p class="font-mono text-[11px] uppercase leading-none tracking-[0.18em] text-sub">
            Adjust to match your sheet
          </p>

          <button
            v-if="edited"
            type="button"
            class="group inline-flex items-center gap-1.5 rounded-sm text-[0.8125rem] text-teal-500 hover:text-teal-600"
            @click="pick(template.id)"
          >
            <RotateCcw :size="14" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
            <span class="underline decoration-teal-500/35 underline-offset-4 group-hover:decoration-teal-500">
              Reset this template
            </span>
          </button>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div v-for="field in FIELDS" :key="field.key" class="min-w-0">
            <label :for="`${uid}-${field.key}`" class="block text-[0.8125rem] font-medium text-ink">
              {{ field.label }}
            </label>

            <input
              :id="`${uid}-${field.key}`"
              type="number"
              :inputmode="field.integer ? 'numeric' : 'decimal'"
              :min="TEMPLATE_LIMITS[field.key].min"
              :max="TEMPLATE_LIMITS[field.key].max"
              :step="TEMPLATE_LIMITS[field.key].step"
              :value="shownValue(field)"
              class="mt-1.5 h-11 w-full rounded-xl2 border border-ink/15 bg-card px-3 font-mono text-[0.9375rem] tabular-nums text-ink shadow-hair disabled:cursor-not-allowed disabled:bg-ink/[0.035] disabled:text-sub"
              @input="editField(field.key, $event.target.value)"
              @blur="settleField(field.key)"
              @wheel="$event.currentTarget.blur()"
            />

            <span class="mt-1.5 block text-[0.75rem] leading-snug text-sub">{{ field.hint }}</span>
          </div>
        </div>

        <p class="mt-4 border-t border-ink/10 pt-4 text-[0.8125rem] leading-relaxed text-sub">
          <span class="font-mono tabular-nums text-ink">{{ template.rows }} × {{ template.cols }}</span>
          =
          <span class="font-mono tabular-nums text-ink">{{ String(perSheet).padStart(2, '0') }}</span>
          labels per sheet. These numbers were measured off real downloads and rounded — nudge them until the boxes sit
          on your labels. Zenvory is not affiliated with any marketplace.
        </p>
      </div>
    </fieldset>
  </div>
</template>
