<script setup>
/**
 * Zenvory — shipping label cropper: THE DROPZONE.
 *
 * The empty state of the whole tool, and the first thing a seller touches. Two
 * things it has to get right:
 *
 *   ACCESSIBILITY. This is a real `<input type="file">` inside a `<label>`, not a
 *   div with a click handler. That single choice is what makes it reachable by
 *   Tab, operable with Enter, announced properly by a screen reader and handled
 *   correctly by every mobile browser's file picker. The input is `sr-only`
 *   rather than `display:none`, because a hidden input is not focusable.
 *
 *   THE STRAY DROP. Drop a PDF anywhere on a web page and the browser navigates
 *   away from it — the seller loses their work with no warning and no undo. So
 *   while this component is mounted it cancels the default drag-and-drop on the
 *   window as well as on the zone itself.
 *
 * Rejection copy comes from `checkFile` in the engine, which names the file and
 * says what IS accepted rather than telling the seller they did it wrong. This
 * component never reads a file's contents and never sends anything anywhere; it
 * hands `File` objects up to its parent and stops there.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { AlertTriangle, ShieldCheck, UploadCloud } from 'lucide-vue-next';
import { ACCEPTED_LABEL, ACCEPT_ATTR, MAX_FILE_BYTES, checkFile } from '../../lib/labels/render';

const props = defineProps({
  multiple: { type: Boolean, default: true },
  disabled: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  label: { type: String, default: 'Drop your label sheet here' },
});

const emit = defineEmits(['files', 'reject']);

const inputId = useId();
const noteId = `${inputId}-note`;
const zoneRef = ref(null);

const over = ref(false);
const nearby = ref(false);
const ringed = ref(false);
const rejections = ref([]);

const locked = computed(() => props.disabled || props.busy);
const active = computed(() => over.value && !locked.value);

/** The size ceiling, in whole megabytes, for the caption. */
const MAX_MB = Math.round(MAX_FILE_BYTES / (1024 * 1024));

/**
 * Does this drag actually carry files? Dragging selected text across the page
 * fires the same events, and lighting the zone up for it is noise.
 */
function carriesFiles(event) {
  const types = event.dataTransfer?.types;
  if (!types) return false;

  return Array.prototype.indexOf.call(types, 'Files') !== -1;
}

/**
 * Was this focus reached by keyboard? The input is visually hidden, so a click
 * on the label focuses it too — drawing the ring for that would put a focus
 * outline around the zone on every mouse click.
 */
function isKeyboardFocus(element) {
  try {
    return element.matches(':focus-visible');
  } catch {
    // A browser without :focus-visible: show the ring rather than hide it.
    return true;
  }
}

/** Pre-flight every file, pass the good ones up, keep the bad ones on screen. */
function takeFiles(list) {
  const files = Array.from(list || []);
  if (files.length === 0) return;

  const wanted = props.multiple ? files : files.slice(0, 1);
  const accepted = [];
  const refused = [];

  for (const file of wanted) {
    const verdict = checkFile(file);
    if (verdict.ok) accepted.push(file);
    else refused.push({ name: file.name, code: verdict.code, message: verdict.message });
  }

  rejections.value = refused;
  if (refused.length) emit('reject', refused);
  if (accepted.length) emit('files', accepted);
}

/* The window-level guard. Without these listeners a file dropped a few pixels
   outside the zone opens in the tab and the seller loses the page. */
let depth = 0;

const onWindowDragEnter = (event) => {
  if (!carriesFiles(event)) return;
  depth += 1;
  nearby.value = true;
};

const onWindowDragOver = (event) => {
  if (!carriesFiles(event)) return;
  event.preventDefault();
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
};

const onWindowDragLeave = (event) => {
  if (!carriesFiles(event)) return;
  depth = Math.max(0, depth - 1);
  if (depth === 0) nearby.value = false;
};

const onWindowDrop = (event) => {
  event.preventDefault();
  depth = 0;
  nearby.value = false;
};

onMounted(() => {
  window.addEventListener('dragenter', onWindowDragEnter);
  window.addEventListener('dragover', onWindowDragOver);
  window.addEventListener('dragleave', onWindowDragLeave);
  window.addEventListener('drop', onWindowDrop);
});

onBeforeUnmount(() => {
  window.removeEventListener('dragenter', onWindowDragEnter);
  window.removeEventListener('dragover', onWindowDragOver);
  window.removeEventListener('dragleave', onWindowDragLeave);
  window.removeEventListener('drop', onWindowDrop);
});

function onDragEnter(event) {
  if (locked.value || !carriesFiles(event)) return;
  event.preventDefault();
  over.value = true;
}

function onDragOver(event) {
  if (locked.value || !carriesFiles(event)) return;
  event.preventDefault();
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
  if (!over.value) over.value = true;
}

// Containment check rather than a counter: moving the pointer across a child
// fires dragleave on the parent, and a naive handler makes the zone flicker.
function onDragLeave(event) {
  if (!over.value) return;
  const next = event.relatedTarget;
  if (next instanceof Node && zoneRef.value?.contains(next)) return;
  over.value = false;
}

function onDrop(event) {
  event.preventDefault();
  over.value = false;
  if (locked.value) return;
  takeFiles(event.dataTransfer?.files);
}

function onChange(event) {
  takeFiles(event.target.files);
  // Clearing the value lets the seller pick the SAME file again after fixing it
  // — without this, re-selecting an identical path fires no change event.
  event.target.value = '';
}
</script>

<template>
  <div class="w-full">
    <label
      ref="zoneRef"
      :for="inputId"
      :class="[
        'group relative flex w-full flex-col items-center justify-center gap-4 rounded-xl3 border-2',
        'border-dashed px-5 py-10 text-center transition duration-200 ease-spring sm:px-8 sm:py-14',
        locked
          ? 'cursor-not-allowed border-ink/15 bg-ink/[0.02]'
          : 'cursor-pointer border-ink/20 bg-card hover:border-teal-500/50 hover:bg-teal-50/40',
        active ? 'border-teal-500 bg-teal-50 shadow-lift' : '',
        !active && nearby && !locked ? 'border-teal-500/45 bg-teal-50/50' : '',
        ringed ? 'outline outline-2 outline-offset-2 outline-teal-500' : '',
      ]"
      @dragenter="onDragEnter"
      @dragover="onDragOver"
      @dragleave="onDragLeave"
      @drop="onDrop"
    >
      <input
        :id="inputId"
        type="file"
        :accept="ACCEPT_ATTR"
        :multiple="multiple"
        :disabled="locked"
        :aria-label="`${label}, or browse your files`"
        :aria-describedby="noteId"
        class="sr-only"
        @change="onChange"
        @focus="(e) => (ringed = isKeyboardFocus(e.target))"
        @blur="ringed = false"
      />

      <span
        aria-hidden="true"
        :class="[
          'flex h-14 w-14 items-center justify-center rounded-full border transition duration-200 ease-spring',
          active ? 'border-teal-500/35 bg-white text-teal-500' : 'border-ink/10 bg-teal-50 text-teal-500',
        ]"
      >
        <UploadCloud :size="24" :stroke-width="1.75" />
      </span>

      <span class="flex flex-col items-center gap-2">
        <span class="font-display text-h3 font-semibold text-ink">
          {{ active ? 'Let go to open it' : label }}
        </span>

        <span class="text-[0.9375rem] leading-relaxed text-sub">
          Drag the file in, or
          <span
            :class="[
              'font-medium text-teal-500 underline decoration-teal-500/35 underline-offset-4',
              !locked ? 'group-hover:decoration-teal-500' : '',
            ]"
          >
            browse your files
          </span>
        </span>
      </span>

      <span :id="noteId" class="max-w-[46ch] text-[0.8125rem] leading-relaxed text-sub">
        {{ ACCEPTED_LABEL }} files, up to <span class="font-mono tabular-nums">{{ MAX_MB }}</span> MB each.
        <template v-if="multiple"> Several sheets at once is fine.</template>
      </span>

      <span
        class="mt-1 inline-flex items-center gap-2 rounded-full border border-teal-500/25 bg-teal-50 px-3 py-1.5 text-[0.8125rem] text-teal-700"
      >
        <ShieldCheck :size="16" :stroke-width="1.75" aria-hidden="true" />
        Opened in this browser. Nothing is uploaded.
      </span>
    </label>

    <div v-if="rejections.length > 0" role="alert" class="mt-4 flex flex-col gap-2">
      <p
        v-for="item in rejections"
        :key="`${item.name}-${item.code}`"
        class="flex items-start gap-2.5 rounded-xl2 border border-loss-500/25 bg-loss-100/60 px-4 py-3 text-[0.875rem] leading-relaxed text-loss-700"
      >
        <AlertTriangle :size="18" :stroke-width="1.75" aria-hidden="true" class="mt-0.5 shrink-0" />
        <span>{{ item.message }}</span>
      </p>
    </div>
  </div>
</template>
