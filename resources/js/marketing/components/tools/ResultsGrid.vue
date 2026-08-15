<script setup>
/**
 * Zenvory — shipping label cropper: THE RESULTS.
 *
 * What the seller came for: every cut label, one per card, with a download on
 * each and one button that takes the lot.
 *
 * Nothing here goes near the network. `saveBlob` hands the browser a Blob
 * through an object URL and a programmatic <a download>, then revokes that URL
 * on a later tick — revoking in the same frame cancels the save in some
 * browsers, and never revoking pins hundreds of megabytes of label crops in
 * memory for the life of the tab.
 *
 * `adjust` is optional and takes the seller back to the crop boxes with the
 * sheet still open — the usual reason being one label that came out wrong.
 * `start-over` closes the file and clears everything.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import { AlertTriangle, Crop, Download, FileArchive, FileText, Loader2, RotateCcw } from 'lucide-vue-next';
import { useReducedMotion } from 'motion-v';
import { formatBytes, saveBlob, totalBytes, zipFiles } from '../../lib/labels/zip';

const props = defineProps({
  items: { type: Array, default: () => [] },
  zipName: { type: String, default: 'labels.zip' },
  failedCount: { type: Number, default: 0 },
  canAdjust: { type: Boolean, default: true },
  canStartOver: { type: Boolean, default: true },
});

const emit = defineEmits(['adjust', 'start-over']);

const reduceMotion = useReducedMotion();

const zipping = ref(false);
const percent = ref(0);
const error = ref(null);

// A seller can hit "start over" mid-ZIP; without this the async tail would set
// state on a component that is already gone.
let live = true;
onBeforeUnmount(() => {
  live = false;
});

const pad2 = (n) => String(n).padStart(2, '0');

const bytes = computed(() => totalBytes(props.items));
const single = computed(() => props.items.length === 1);

/** Buttons are hand-rolled rather than <Button>, which has no small size. */
const BTN_BASE =
  'inline-flex select-none items-center justify-center gap-2 rounded-full font-medium ' +
  'transition duration-200 ease-spring focus-visible:outline-none focus-visible:ring-2 ' +
  'focus-visible:ring-offset-2 focus-visible:ring-offset-paper active:scale-[0.985] ' +
  'disabled:pointer-events-none disabled:opacity-60';

const SECONDARY = `${BTN_BASE} h-11 border border-ink/15 bg-card px-5 text-[0.9375rem] text-ink shadow-hair hover:border-ink/30 hover:shadow-lift focus-visible:ring-ink/40`;

function downloadOne(item) {
  if (!item?.blob) return;
  saveBlob(item.blob, item.name);
}

async function downloadAll() {
  if (!props.items.length) return;

  // One label is not an archive. Hand over the file itself.
  if (props.items.length === 1) {
    saveBlob(props.items[0].blob, props.items[0].name);
    return;
  }

  error.value = null;
  zipping.value = true;
  percent.value = 0;

  try {
    const blob = await zipFiles(
      props.items.map((item) => ({ name: item.name, data: item.blob })),
      {
        onProgress: (value) => {
          if (live) percent.value = value;
        },
      },
    );
    saveBlob(blob, props.zipName);
  } catch (err) {
    // zip.js writes these messages for a person to read; do not paraphrase.
    if (live) error.value = err?.message || 'The ZIP could not be built. Download the labels one at a time.';
  } finally {
    if (live) {
      zipping.value = false;
      percent.value = 0;
    }
  }
}
</script>

<template>
  <div v-if="items.length">
    <!-- ---------- the tally and the big button ---------- -->
    <div class="flex flex-col gap-5 border-b border-ink/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h3 class="font-display text-h3 font-semibold text-ink">
          {{ single ? 'Your label is ready' : 'Your labels are ready' }}
        </h3>

        <!-- The word carries its own leading space (" label") and the dots carry
             px-2, so the markup adds none of its own — as in the JSX. -->
        <p class="mt-2 text-[0.9375rem] text-sub"
          ><span class="font-mono tabular-nums text-ink">{{ items.length }}</span
          >{{ items.length === 1 ? ' label' : ' labels'
          }}<span aria-hidden="true" class="px-2 text-mute">·</span
          ><span class="font-mono tabular-nums text-ink">{{ formatBytes(bytes) }}</span
          ><span aria-hidden="true" class="px-2 text-mute">·</span
          >still only in this tab</p
        >
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <button v-if="canAdjust" type="button" :disabled="zipping" :class="SECONDARY" @click="emit('adjust')">
          <Crop :size="18" :stroke-width="1.75" aria-hidden="true" />
          Back to the boxes
        </button>

        <button v-if="canStartOver" type="button" :disabled="zipping" :class="SECONDARY" @click="emit('start-over')">
          <RotateCcw :size="18" :stroke-width="1.75" aria-hidden="true" />
          Crop another sheet
        </button>

        <button
          type="button"
          :disabled="zipping"
          :aria-busy="zipping || undefined"
          :class="[
            BTN_BASE,
            'h-11 bg-teal-500 px-5 text-[0.9375rem] text-white shadow-hair',
            'hover:bg-teal-600 hover:shadow-lift focus-visible:ring-teal-500',
          ]"
          @click="downloadAll"
        >
          <template v-if="zipping">
            <Loader2
              :size="18"
              :stroke-width="1.75"
              aria-hidden="true"
              :class="reduceMotion ? undefined : 'animate-spin'"
            />
            Building the ZIP
            <span class="font-mono tabular-nums">{{ Math.round(percent) }}%</span>
          </template>
          <template v-else>
            <Download v-if="single" :size="18" :stroke-width="1.75" aria-hidden="true" />
            <FileArchive v-else :size="18" :stroke-width="1.75" aria-hidden="true" />
            {{ single ? 'Download the label' : 'Download all as ZIP' }}
          </template>
        </button>
      </div>
    </div>

    <!-- ---------- what did not make it ---------- -->
    <p
      v-if="failedCount > 0"
      class="mt-5 flex items-start gap-2.5 rounded-xl2 border border-gold-500/30 bg-gold-100/60 px-4 py-3 text-[0.875rem] leading-relaxed text-ink"
    >
      <AlertTriangle :size="18" :stroke-width="1.75" aria-hidden="true" class="mt-px shrink-0 text-gold-700" />
      <span>
        <span class="font-mono tabular-nums">{{ failedCount }}</span>
        {{ failedCount === 1 ? ' box' : ' boxes' }} could not be cut and
        {{ failedCount === 1 ? 'is' : 'are' }} not in this list. The rest came through — check the sheet for a box that
        was too small or sitting off the page.
      </span>
    </p>

    <p
      v-if="error"
      role="alert"
      class="mt-5 flex items-start gap-2.5 rounded-xl2 border border-loss-500/25 bg-loss-100/70 px-4 py-3 text-[0.875rem] leading-relaxed text-ink"
    >
      <AlertTriangle :size="18" :stroke-width="1.75" aria-hidden="true" class="mt-px shrink-0 text-loss-700" />
      <span>{{ error }}</span>
    </p>

    <!-- ---------- the labels ---------- -->
    <ul class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
      <li v-for="(item, i) in items" :key="item.id ?? item.name">
        <article
          class="flex h-full flex-col overflow-hidden rounded-xl2 border border-ink/10 bg-card shadow-hair transition duration-200 ease-spring hover:shadow-lift focus-within:shadow-lift"
        >
          <!-- The preview is a picture of the seller's own customer address. It
               carries no alt text on purpose: there is nothing useful to
               announce, and the card already says which label this is. -->
          <div class="relative grid h-36 place-items-center border-b border-ink/10 bg-ink/[0.035] p-2 sm:h-40">
            <img
              v-if="item.thumbUrl"
              :src="item.thumbUrl"
              alt=""
              loading="lazy"
              decoding="async"
              class="max-h-full max-w-full object-contain"
            />
            <FileText v-else :size="28" :stroke-width="1.5" aria-hidden="true" class="text-mute" />

            <span
              class="absolute left-2 top-2 rounded-full bg-ink/85 px-2 py-0.5 font-mono text-[10px] leading-none tabular-nums text-paper"
            >
              {{ pad2(i + 1) }}
            </span>

            <span
              v-if="item.page"
              class="absolute right-2 top-2 rounded-full border border-ink/10 bg-paper/90 px-2 py-0.5 font-mono text-[10px] leading-none tabular-nums text-sub"
            >
              p{{ item.page }}
            </span>
          </div>

          <div class="flex flex-1 flex-col gap-3 p-3">
            <div class="min-w-0">
              <p class="truncate font-mono text-[0.75rem] text-ink" :title="item.name">{{ item.name }}</p>
              <p class="mt-1 font-mono text-[0.75rem] tabular-nums text-mute">{{ formatBytes(item.size) }}</p>
            </div>

            <button
              type="button"
              :class="[
                BTN_BASE,
                'mt-auto h-9 w-full border border-ink/15 bg-paper px-3 text-[0.8125rem] text-ink',
                'hover:border-teal-500/40 hover:text-teal-700 focus-visible:ring-teal-500',
              ]"
              @click="downloadOne(item)"
            >
              <Download :size="16" :stroke-width="1.75" aria-hidden="true" />
              Download
              <span class="sr-only"> label {{ i + 1 }}</span>
            </button>
          </div>
        </article>
      </li>
    </ul>
  </div>
</template>
