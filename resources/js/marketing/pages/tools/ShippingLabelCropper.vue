<script setup>
/**
 * Zenvory — the shipping label cropper. Landing page and the tool itself.
 *
 * Everything on this page happens inside the tab. The sheet is opened by the
 * browser, detection reads pixels off a canvas, and the crops are written by
 * pdf-lib in memory. There is no fetch, no XHR and no beacon anywhere in this
 * feature — shipping labels carry customer names, phone numbers and addresses,
 * and none of that is ours to move.
 *
 * Every rect crossing a component boundary here is normalised — {x, y, w, h} as
 * fractions of the page, y running DOWN from the top edge, in reading order. The
 * UI never deals in pixels or points; `crop.js` is the only place that knows
 * about PDF points and the y-flip.
 *
 * THE STATE MACHINE, which is most of what this file is:
 *
 *   empty        nothing open yet — the dropzone
 *   loading      reading a file off the disk and opening it
 *   detecting    working out the crop boxes, page by page
 *   ready        the editor: preview, boxes, template, the Crop button
 *   processing   cutting the labels and drawing their previews
 *   success      the results grid
 *   empty-result parsed fine, found nothing — the editor, with the reason
 *   error        a specific, actionable message from the engine
 *
 * Long work yields to the event loop between pages so a 50-page sheet cannot
 * freeze the tab, canvases are released the moment they are finished with, and
 * every job carries a token so a cancelled or superseded run cannot land its
 * result on top of a newer one.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
  AlertTriangle, ArrowRight, Check, ChevronLeft, ChevronRight, Files, Lock,
  Printer, RotateCcw, Scissors, ShieldCheck,
} from 'lucide-vue-next';

import { useSeo } from '../../composables/useSeo';
import Container from '../../components/ui/Container.vue';
import Section from '../../components/ui/Section.vue';
import Eyebrow from '../../components/ui/Eyebrow.vue';
import SectionHead from '../../components/ui/SectionHead.vue';
import Button from '../../components/ui/Button.vue';
import Card from '../../components/ui/Card.vue';
import Chip from '../../components/ui/Chip.vue';
import Reveal from '../../components/ui/Reveal.vue';
import Accordion from '../../components/sections/Accordion.vue';

import LabelDropzone from '../../components/tools/LabelDropzone.vue';
import TemplatePicker from '../../components/tools/TemplatePicker.vue';
import LabelCanvas from '../../components/tools/LabelCanvas.vue';
import ProcessingState from '../../components/tools/ProcessingState.vue';
import ResultsGrid from '../../components/tools/ResultsGrid.vue';

import { loadFile, releaseCanvas, yieldToEventLoop } from '../../lib/labels/render';
import { analysePage, DETECT_REASONS } from '../../lib/labels/detect';
import {
  DEFAULT_TEMPLATE_ID, getTemplate, gridRects, isGridTemplate, labelsPerSheet, TEMPLATES,
} from '../../lib/labels/templates';
import { cropImageMany, cropPdfMany } from '../../lib/labels/crop';
import { baseNameFrom, labelFileName, zipFileName } from '../../lib/labels/zip';

/* ------------------------------------------------------------------ *
 * COPY
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const PATH = '/tools/shipping-label-cropper';

const SEO_TITLE = 'Shipping Label Cropper for Meesho, Flipkart — Zenvory';
/* 159 characters, which keeps it inside what a result actually shows. */
const SEO_DESCRIPTION =
  'Free shipping label cropper for Meesho, Flipkart and Amazon A4 sheets. Split a sheet into ' +
  'single labels in your browser — no upload, no signup, sharp barcodes.';

const STEPS = [
  {
    title: 'Drop the sheet in',
    body:
      'The label PDF you already downloaded from the seller panel, or a photo of a printed sheet. ' +
      'It opens in this tab. Nothing is sent anywhere.',
  },
  {
    title: 'Check the boxes',
    body:
      'A box is drawn around each label it finds. Drag one to move it, pull a corner to resize, ' +
      'delete what is wrong, draw a new box on empty space. Arrow keys nudge the selected box.',
  },
  {
    title: 'Download the labels',
    body:
      'One at a time, or all of them as a ZIP. A PDF sheet comes out as PDF pages, so the barcode ' +
      'prints exactly as sharp as the original.',
  },
];

const WHY = [
  {
    icon: Printer,
    title: 'A thermal printer wants one label per page',
    body:
      'Feed it an A4 with four labels on it and you get one label and a lot of wasted roll. Cut ' +
      'the sheet first and every packet gets its own page, at the right size.',
  },
  {
    icon: Scissors,
    title: 'Scissors take a bite out of the barcode',
    body:
      'A hand cut that strays a few millimetres into the bars is the one that fails the scan at ' +
      'pickup. A crop box does not slip, and you can see what is inside it before you export.',
  },
  {
    icon: Files,
    title: 'Cropping in Paint costs you the evening',
    body:
      'Four labels a sheet, a couple of minutes each, twenty sheets a day. That is an hour of ' +
      'packing time spent dragging a selection rectangle.',
  },
  {
    icon: Lock,
    title: 'Your buyer list is not a fair price for a free tool',
    body:
      'Most label croppers online upload your sheet to their server to do the work. Every name, ' +
      'phone number and address on it goes with it. This one does the work on your own machine.',
  },
];

/**
 * The FAQ. This single array both renders the accordion and generates the
 * FAQPage JSON-LD below, because schema that does not match the page is a manual
 * action waiting to happen. Edit here and both move together.
 */
const FAQS = [
  {
    q: 'Does this upload my label sheet anywhere?',
    a:
      'No. The file is opened by your browser and read inside this tab. There is no upload step, ' +
      'no copy on a server and no account, so the customer names, phone numbers and addresses on ' +
      'those labels stay on your own machine. If you want to confirm it, open your browser’s ' +
      'network tab, drop a sheet in, and watch that nothing leaves.',
  },
  {
    q: 'Does it work with Meesho and Flipkart label sheets?',
    a:
      'Yes. It reads the label PDF you have already downloaded from the seller panel — Meesho, ' +
      'Flipkart, Amazon, a courier panel, or a sheet you put together yourself. Auto detect ' +
      'handles most of them, and the marketplace presets are there for the rest. This tool is ' +
      'independent and is not affiliated with, endorsed by or partnered with any marketplace.',
  },
  {
    q: 'Will the barcode still scan after cropping?',
    a:
      'A PDF comes out as a PDF. The page is copied and its boundary moved in, so the barcode is ' +
      'never turned into a picture and it prints exactly as sharp as the original on a thermal ' +
      'or a laser printer. A JPG or PNG sheet is cropped from the full-resolution image and ' +
      'saved as PNG, which is lossless.',
  },
  {
    q: 'Can I use it on my phone?',
    a:
      'Yes. The crop boxes respond to touch, so you can drag and resize them with a finger. A ' +
      'phone has less memory than a laptop, so a very large scanned sheet may be slow there — ' +
      'split it into smaller files if it struggles.',
  },
  {
    q: 'Which file types can I drop in?',
    a:
      'PDF, JPG and PNG, up to 64 MB each, and you can drop several at once. Prefer the PDF where ' +
      'you have one: the output stays vector, which is what keeps the barcode crisp.',
  },
  {
    q: 'Is there a limit on how many pages I can crop?',
    a:
      'There is no fixed page limit. Pages are handled one at a time so the tab stays usable while ' +
      'it works, and a 50-page sheet is ordinary work for it. The real ceiling is your device’s ' +
      'memory, and if a file is past it the tool says so instead of freezing.',
  },
  {
    q: 'Why did it find the wrong number of labels?',
    a:
      'Auto detect works by finding the empty bands between labels. A printed border around the ' +
      'sheet, a grey edge from a scanner, or two labels sitting flush against each other can ' +
      'throw it off. Pick the template that matches your sheet, or fix the boxes by hand — the ' +
      'count updates as you drag, add and delete.',
  },
  {
    q: 'Does it cost anything, and do I need an account?',
    a:
      'No to both. There is no signup, no watermark and no daily limit. It is made by Zenvory, ' +
      'which sells something else entirely: post-sale reconciliation for marketplace sellers.',
  },
  {
    q: 'Can I crop a scanned or photographed sheet?',
    a:
      'Yes, though a scan is harder work than a PDF. Keep the sheet flat, fill the frame and keep ' +
      'the light even. A dark border from the scanner lid is trimmed before detection runs. If ' +
      'the photo is at an angle, straighten it first — this tool crops rectangles, it does not ' +
      'de-skew.',
  },
  {
    q: 'The label and the invoice are on the same page. Can I keep only the label?',
    a:
      'Yes. Move the box so it holds the label portion and leaves the invoice outside it, or ' +
      'delete that box and draw your own around exactly the part you want. What is inside the ' +
      'box is what you get.',
  },
  {
    q: 'What happens to my files when I close the tab?',
    a:
      'They are gone. The sheet, the previews and the cropped labels live in this tab’s memory ' +
      'only, so closing or reloading clears all of it. Save your downloads before you leave.',
  },
];

/* Formats table rows, derived from the engine's own presets so the page can
   never advertise a layout the tool does not actually carry. */
const FORMAT_ROWS = TEMPLATES.filter((t) => t.mode === 'grid').map((t) => ({
  id: t.id,
  marketplace: t.marketplace,
  label: t.label,
  sheet: t.sheet,
  perSheet: labelsPerSheet(t),
  description: t.description,
}));

const CROSS_SELL = [
  'Every sub-order matched to the settlement that paid for it',
  'RTO and customer returns kept apart, because they cost differently',
  'Claim windows tracked before they close',
];

useSeo({
  title: SEO_TITLE,
  description: SEO_DESCRIPTION,
  path: PATH,
  jsonLd: [
    {
      '@context': 'https://schema.org',
      '@type': 'SoftwareApplication',
      name: 'Zenvory Shipping Label Cropper',
      applicationCategory: 'UtilitiesApplication',
      operatingSystem: 'Any (browser)',
      url: `${SITE}${PATH}`,
      description:
        'A free browser tool that splits a Meesho, Flipkart or Amazon A4 shipping label sheet into ' +
        'single labels. Files are read in the browser and never uploaded.',
      inLanguage: 'en-IN',
      isAccessibleForFree: true,
      browserRequirements: 'Requires JavaScript.',
      featureList: [
        'Automatic label detection on A4 label sheets',
        'Marketplace grid templates with adjustable rows, columns, gutter and margin',
        'Draggable and resizable crop boxes with keyboard nudging',
        'PDF in, PDF out — barcodes stay vector',
        'Download labels individually or as a ZIP',
        'Runs entirely in the browser with no upload',
      ],
      offers: { '@type': 'Offer', price: '0', priceCurrency: 'INR' },
      publisher: { '@type': 'Organization', name: 'Zenvory', url: SITE },
    },
    {
      '@context': 'https://schema.org',
      '@type': 'FAQPage',
      mainEntity: FAQS.map((item) => ({
        '@type': 'Question',
        name: item.q,
        acceptedAnswer: { '@type': 'Answer', text: item.a },
      })),
    },
  ],
});

/* ------------------------------------------------------------------ *
 * TOOL PLUMBING
 * ------------------------------------------------------------------ */

/** Longest side of a page render used for detection and the on-screen preview. */
const PREVIEW_MAX_SIDE = 1500;

/** Longest side of the page render thumbnails are cut from. */
const THUMB_SHEET_SIDE = 900;

/** Longest side of a result thumbnail. */
const THUMB_MAX_SIDE = 260;

/** How many files one drop will open at once, so a folder drag cannot eat the tab. */
const MAX_FILES = 10;

/** Which pipeline step the progress panel shows before the first tick arrives. */
const FALLBACK_STEP = { loading: 'reading', detecting: 'detecting', processing: 'cropping' };

/** Page arrows, small enough to sit in the canvas toolbar next to its own tools. */
const PAGE_BTN =
  'inline-flex h-8 w-8 items-center justify-center rounded-full border border-ink/15 bg-card ' +
  'text-ink transition duration-200 hover:border-ink/30 focus-visible:outline-none ' +
  'focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 ' +
  'disabled:pointer-events-none disabled:opacity-40';

/**
 * Headlines for the error codes the engine raises. The message itself always
 * comes from the engine, which writes them for a person to read — this only
 * supplies the line above it. Codes are defined in render.js, crop.js and zip.js.
 */
const ERROR_TITLES = {
  UNSUPPORTED_TYPE: 'That file type will not open here',
  FILE_TOO_LARGE: 'That file is too large for a browser to hold',
  FILE_EMPTY: 'That file is empty',
  FILE_UNREADABLE: 'That file could not be read off the disk',
  PDF_CORRUPT: 'That PDF could not be read',
  PDF_PASSWORD: 'That PDF is password-protected',
  PDF_ENCRYPTED: 'That PDF is password-protected',
  PDF_EMPTY: 'That PDF has no pages in it',
  IMAGE_DECODE: 'That image could not be opened',
  RENDER_FAILED: 'That page could not be drawn',
  OUT_OF_MEMORY: 'This browser ran out of memory',
  RECT_INVALID: 'That crop box will not work',
  CROP_FAILED: 'That label could not be written out',
  ENCODE_FAILED: 'That label could not be saved',
};

function describeError(err) {
  return {
    title: ERROR_TITLES[err?.code] || 'That sheet could not be processed',
    message:
      err?.message ||
      'Download the label sheet from the marketplace again and drop the fresh copy in. If the ' +
        'same file keeps failing, it is damaged.',
  };
}

/** Total boxes across every page of every open file. */
function countRects(list) {
  return list.reduce((total, doc) => total + doc.pages.reduce((sum, page) => sum + page.rects.length, 0), 0);
}

/**
 * A small JPEG preview of one crop, cut from the page canvas.
 *
 * This is a THUMBNAIL and nothing else — the label the seller downloads is
 * produced by pdf-lib from the original page, never from these pixels. A data
 * URL rather than an object URL so a grid of two hundred previews carries no
 * revoke lifecycle to leak.
 */
function thumbFrom(canvas, rect) {
  if (!canvas || !canvas.width || !canvas.height) return '';

  const sx = Math.max(0, Math.round(rect.x * canvas.width));
  const sy = Math.max(0, Math.round(rect.y * canvas.height));
  const sw = Math.max(1, Math.min(Math.round(rect.w * canvas.width), canvas.width - sx));
  const sh = Math.max(1, Math.min(Math.round(rect.h * canvas.height), canvas.height - sy));

  const scale = Math.min(1, THUMB_MAX_SIDE / Math.max(sw, sh));
  const tw = Math.max(1, Math.round(sw * scale));
  const th = Math.max(1, Math.round(sh * scale));

  const thumb = document.createElement('canvas');
  thumb.width = tw;
  thumb.height = th;

  const ctx = thumb.getContext('2d');
  if (!ctx) return '';

  // Label artwork is drawn on transparency; paint the paper first or the preview
  // comes out black.
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, tw, th);
  ctx.drawImage(canvas, sx, sy, sw, sh, 0, 0, tw, th);

  const url = thumb.toDataURL('image/jpeg', 0.72);
  releaseCanvas(thumb);

  return url;
}

/* ------------------------------------------------------------------ *
 * THE TOOL
 * ------------------------------------------------------------------ */

/* empty | loading | detecting | ready | processing | success | empty-result | error */
const status = ref('empty');
const error = ref(null);
const notice = ref('');

const docs = ref([]);
const activeDoc = ref(0);
const activePage = ref(0);

const template = ref(getTemplate(DEFAULT_TEMPLATE_ID));
const imageFormat = ref('png');

const preview = ref(null);
const progress = ref(null);
const results = ref([]);
const failedCount = ref(0);

/* Loaded sources hold pdf.js documents, bitmaps and canvases. They live outside
   reactive state: they are not rendered, they must not trigger a re-render when
   they change, and they have to be destroyed by hand. */
const sources = new Map();

/* Bumped whenever the seller starts something new. Any async work still in
   flight compares its token against this and drops its result. */
let job = 0;
let live = true;

/* Lets the Stop control reach into the engine's batch loops, which check the
   signal between labels rather than after all of them. */
let abortController = null;

function releaseSources() {
  for (const source of sources.values()) {
    try {
      // pdf.js returns a promise here; an image source returns nothing.
      Promise.resolve(source.destroy()).catch(() => {});
    } catch {
      // A source that is already torn down is not worth reporting.
    }
  }
  sources.clear();
}

/** Swap the preview canvas, dropping the backing store of the one it replaces. */
function setPreviewCanvas(next) {
  const prev = preview.value;
  if (prev?.owned && prev.canvas !== next?.canvas) releaseCanvas(prev.canvas);
  preview.value = next;
}

onBeforeUnmount(() => {
  live = false;
  job += 1;
  if (preview.value?.owned) releaseCanvas(preview.value.canvas);
  preview.value = null;
  releaseSources();
});

function fail(err) {
  if (!live) return;
  error.value = describeError(err);
  progress.value = null;
  status.value = 'error';
}

/* ---------------- boxes ---------------- */

/**
 * Work out the crop boxes for every page of every open file.
 *
 * Auto mode renders each page to pixels and reads it; grid mode is pure
 * arithmetic over the page size, which is why page dimensions are cached on the
 * doc — a seller nudging the gutter should not restart pdf.js per keystroke.
 */
async function buildRects(list, tpl, token) {
  const auto = !isGridTemplate(tpl);
  const totalPages = list.reduce((sum, doc) => sum + doc.numPages, 0);
  const built = [];
  let done = 0;

  for (let d = 0; d < list.length; d += 1) {
    const doc = list[d];
    const source = sources.get(doc.id);
    if (!source) continue;

    const pages = [];

    for (let i = 0; i < doc.numPages; i += 1) {
      if (token !== job) return null;

      progress.value = {
        step: 'detecting',
        message: auto ? undefined : 'Laying the template grid over each page.',
        fileName: doc.name,
        fileIndex: d,
        fileCount: list.length,
        pageIndex: i,
        pageCount: doc.numPages,
        value: totalPages ? done / totalPages : 0,
      };

      const cached = doc.pages?.[i];
      let size = cached ? { width: cached.width, height: cached.height } : null;
      if (!size) {
        size =
          source.kind === 'pdf'
            ? await source.getPageInfo(i)
            : { width: source.width, height: source.height };
      }

      let rects = [];
      let reason = '';

      if (auto) {
        const imageData =
          source.kind === 'pdf'
            ? await source.renderPageImageData(i, { maxSide: PREVIEW_MAX_SIDE })
            : source.toImageData();
        const read = analysePage(imageData);
        rects = read.rects;
        reason = read.reason === DETECT_REASONS.OK ? '' : read.message;
      } else {
        rects = gridRects(tpl, {
          page: { width: size.width, height: size.height, unit: source.kind === 'pdf' ? 'pt' : 'px' },
        });
      }

      pages.push({ index: i, width: size.width, height: size.height, rects, reason });
      done += 1;
      await yieldToEventLoop();
    }

    built.push({ ...doc, pages });
  }

  return built;
}

function settle(built) {
  docs.value = built;
  progress.value = null;
  status.value = countRects(built) > 0 ? 'ready' : 'empty-result';
}

/* ---------------- opening files ---------------- */

async function handleFiles(input) {
  const all = Array.from(input || []);
  if (!all.length) return;

  const token = job + 1;
  job = token;

  releaseSources();
  setPreviewCanvas(null);
  // The previous batch's sources have just been destroyed, so its docs have to
  // go with them — nothing may hold a reference to a torn-down page.
  docs.value = [];
  results.value = [];
  failedCount.value = 0;
  error.value = null;
  activeDoc.value = 0;
  activePage.value = 0;
  status.value = 'loading';

  const files = all.slice(0, MAX_FILES);
  notice.value =
    all.length > MAX_FILES
      ? `Opened the first ${MAX_FILES} files. Drop the rest once these are downloaded.`
      : '';

  const opened = [];

  try {
    for (let i = 0; i < files.length; i += 1) {
      if (token !== job) return;

      progress.value = {
        step: 'reading',
        fileName: files[i].name,
        fileIndex: i,
        fileCount: files.length,
        value: i / files.length,
      };

      const source = await loadFile(files[i], { maxSide: PREVIEW_MAX_SIDE });
      const id = `${i}-${files[i].name}-${files[i].size}`;
      sources.set(id, source);

      opened.push({
        id,
        name: source.name,
        size: source.size,
        kind: source.kind,
        numPages: source.numPages,
        pages: [],
      });

      await yieldToEventLoop();
    }

    if (token !== job) return;

    status.value = 'detecting';
    const built = await buildRects(opened, template.value, token);
    if (!built || token !== job) return;
    settle(built);
  } catch (err) {
    if (token !== job) return;
    releaseSources();
    fail(err);
  }
}

/* ---------------- template changes ---------------- */

async function handleTemplate(next) {
  template.value = next;
  if (!docs.value.length) return;

  const token = job + 1;
  job = token;

  /* Nudging a gutter on a one-page sheet is pure arithmetic and lands in a tick
     or two. Throwing the progress panel up for that only makes the editor
     flicker under the seller's hands, so the swap happens in place and only real
     work gets a progress state. */
  const pages = docs.value.reduce((sum, item) => sum + item.numPages, 0);
  if (!isGridTemplate(next) || pages > 4) status.value = 'detecting';

  try {
    const built = await buildRects(docs.value, next, token);
    if (!built || token !== job) return;
    settle(built);
  } catch (err) {
    if (token !== job) return;
    fail(err);
  }
}

/* ---------------- the page preview ---------------- */

const doc = computed(() => docs.value[activeDoc.value] || null);
const pageData = computed(() => doc.value?.pages?.[activePage.value] || null);
const boxCount = computed(() => countRects(docs.value));
const busy = computed(() => ['loading', 'detecting', 'processing'].includes(status.value));
const editing = computed(() => status.value === 'ready' || status.value === 'empty-result');

let previewRun = 0;

watch(
  [() => doc.value?.id, activePage, status],
  async ([docId, pageIndex, currentStatus]) => {
    if (!docId) return;
    if (currentStatus !== 'ready' && currentStatus !== 'empty-result') return;

    const source = sources.get(docId);
    if (!source) return;

    const run = ++previewRun;

    if (source.kind === 'image') {
      setPreviewCanvas({
        canvas: source.canvas,
        width: source.canvas.width,
        height: source.canvas.height,
        owned: false,
      });
      return;
    }

    try {
      const rendered = await source.renderPage(pageIndex, { maxSide: PREVIEW_MAX_SIDE, readable: false });
      if (run !== previewRun || !live) {
        releaseCanvas(rendered.canvas);
        return;
      }
      setPreviewCanvas({
        canvas: rendered.canvas,
        width: rendered.width,
        height: rendered.height,
        owned: true,
      });
    } catch (err) {
      // A cancelled render is the expected outcome of paging quickly.
      if (run === previewRun && err?.name !== 'RenderingCancelledException') fail(err);
    }
  },
  { immediate: true },
);

/* ---------------- editing ---------------- */

function handleRects(nextRects) {
  docs.value = docs.value.map((item, d) =>
    d !== activeDoc.value
      ? item
      : {
          ...item,
          pages: item.pages.map((page) =>
            page.index !== activePage.value ? page : { ...page, rects: nextRects, reason: '' },
          ),
        },
  );
}

/* ---------------- cutting ---------------- */

/** Cut the thumbnails for one file, a page at a time, releasing as it goes. */
async function attachThumbs(source, entries, token) {
  const byPage = new Map();
  for (const entry of entries) {
    const list = byPage.get(entry.pageIndex) || [];
    list.push(entry);
    byPage.set(entry.pageIndex, list);
  }

  for (const [pageIndex, list] of byPage) {
    if (token !== job) return;

    let canvas = null;
    let owned = false;

    try {
      if (source.kind === 'pdf') {
        const rendered = await source.renderPage(pageIndex, { maxSide: THUMB_SHEET_SIDE, readable: false });
        canvas = rendered.canvas;
        owned = true;
      } else {
        canvas = source.canvas;
      }

      for (const entry of list) entry.thumbUrl = thumbFrom(canvas, entry.rect);
    } catch {
      // A missing thumbnail is cosmetic. The label itself is already cut.
    } finally {
      if (owned) releaseCanvas(canvas);
    }

    await yieldToEventLoop();
  }
}

async function handleProcess() {
  const token = job + 1;
  job = token;

  const controller = new AbortController();
  abortController = controller;
  const { signal } = controller;

  status.value = 'processing';
  results.value = [];
  failedCount.value = 0;
  error.value = null;

  const totalItems = countRects(docs.value);
  const out = [];
  let done = 0;
  let failed = 0;

  try {
    for (let d = 0; d < docs.value.length; d += 1) {
      const item = docs.value[d];
      const source = sources.get(item.id);
      if (!source) continue;

      const items = [];
      for (const page of item.pages) {
        for (const rect of page.rects) items.push({ pageIndex: page.index, rect });
      }
      if (!items.length) continue;

      const before = done;
      const onProgress = (n) => {
        if (!live) return;
        progress.value = {
          step: 'cropping',
          fileName: item.name,
          fileIndex: d,
          fileCount: docs.value.length,
          value: totalItems ? (before + n) / totalItems : 0,
        };
      };

      const isPdf = item.kind === 'pdf';
      const cropped = isPdf
        ? await cropPdfMany(source.bytes, items, { onProgress, signal })
        : await cropImageMany(source.bitmap, items.map((entry) => entry.rect), {
            format: imageFormat.value,
            onProgress,
            signal,
          });

      if (token !== job) return;

      const jpeg = !isPdf && imageFormat.value === 'jpeg';
      const ext = isPdf ? 'pdf' : jpeg ? 'jpg' : 'png';
      const mime = isPdf ? 'application/pdf' : jpeg ? 'image/jpeg' : 'image/png';
      const base = baseNameFrom(item.name);
      const entries = [];

      cropped.forEach((entry, i) => {
        if (entry.error || (!entry.data && !entry.blob)) {
          failed += 1;
          return;
        }

        const blob = entry.blob instanceof Blob ? entry.blob : new Blob([entry.data], { type: mime });
        const pageNumber = items[i].pageIndex + 1;

        entries.push({
          id: `${item.id}-${i}`,
          name: labelFileName({
            base,
            index: out.length + entries.length,
            total: totalItems,
            ext,
            page: item.numPages > 1 ? pageNumber : undefined,
          }),
          blob,
          size: blob.size,
          page: item.numPages > 1 ? pageNumber : null,
          kind: ext,
          pageIndex: items[i].pageIndex,
          rect: items[i].rect,
          thumbUrl: '',
        });
      });

      progress.value = {
        step: 'rendering',
        message: 'Drawing a preview of each label that was cut.',
        fileName: item.name,
        fileIndex: d,
        fileCount: docs.value.length,
        value: totalItems ? (before + items.length) / totalItems : 0,
      };

      await attachThumbs(source, entries, token);
      if (token !== job) return;

      out.push(...entries);
      done = before + items.length;
    }
  } catch (err) {
    abortController = null;
    if (token !== job) return;
    fail(err);
    return;
  }

  abortController = null;
  if (token !== job || !live) return;

  progress.value = null;
  failedCount.value = failed;

  if (!out.length) {
    fail({
      code: 'CROP_FAILED',
      message:
        'None of the boxes could be cut from this sheet. Check that each box sits inside the ' +
        'page and is bigger than a postage stamp, then try again.',
    });
    return;
  }

  results.value = out;
  status.value = 'success';
}

/* ---------------- stopping and starting over ---------------- */

/**
 * Stop whatever is running. The token bump makes any in-flight work drop its
 * result on the way back; the abort signal stops the engine's own loops from
 * grinding through the rest of a batch first.
 */
function cancelJob() {
  job += 1;
  abortController?.abort();
  abortController = null;
  progress.value = null;

  if (!docs.value.length) {
    releaseSources();
    status.value = 'empty';
    return;
  }

  status.value = countRects(docs.value) > 0 ? 'ready' : 'empty-result';
}

/* Back to the boxes with the file still open — the usual reason is one label
   that came out cut wrong, and re-opening the sheet to fix it is a waste. */
function backToBoxes() {
  results.value = [];
  failedCount.value = 0;
  status.value = countRects(docs.value) > 0 ? 'ready' : 'empty-result';
}

function reset() {
  job += 1;
  abortController?.abort();
  abortController = null;
  releaseSources();
  setPreviewCanvas(null);
  docs.value = [];
  results.value = [];
  failedCount.value = 0;
  error.value = null;
  notice.value = '';
  progress.value = null;
  activeDoc.value = 0;
  activePage.value = 0;
  status.value = 'empty';
}

const zipName = computed(() => zipFileName(docs.value.length === 1 ? docs.value[0]?.name : undefined));

const pageLabel = computed(() =>
  doc.value && doc.value.numPages > 1 ? `Page ${activePage.value + 1} of ${doc.value.numPages}` : '',
);
</script>

<template>
  <!-- ---------- hero: short on purpose, the tool is the point ---------- -->
  <section class="border-b border-ink/10 bg-paper pb-8 pt-16 sm:pt-20">
    <Container>
      <Eyebrow>Free tool · no signup</Eyebrow>

      <h1 class="mt-5 max-w-3xl font-display text-pageTitle font-semibold text-balance text-ink">
        Shipping label cropper for Meesho, Flipkart and Amazon sheets
      </h1>

      <p class="mt-4 max-w-2xl text-lede text-sub">
        Drop the A4 label sheet you already downloaded. The tool finds each label, you check the boxes, and every label
        comes out as its own file.
      </p>

      <p
        class="mt-5 flex max-w-2xl items-start gap-2.5 border-l-2 border-teal-500 bg-teal-50 px-4 py-3 text-[0.9375rem] leading-relaxed text-ink"
      >
        <ShieldCheck :size="20" :stroke-width="1.75" aria-hidden="true" class="mt-0.5 shrink-0 text-teal-500" />
        <span>
          Nothing is uploaded. Your sheet is read inside this tab, so the customer names, phone numbers and addresses
          printed on it never reach a server — ours or anyone else’s.
        </span>
      </p>
    </Container>
  </section>

  <!-- ---------- the tool ---------- -->
  <section id="tool" class="border-b border-ink/10 bg-paper py-8 sm:py-10">
    <Container>
      <h2 class="sr-only">Crop your label sheet</h2>

      <div class="rounded-xl3 border border-ink/10 bg-card p-4 shadow-lift sm:p-6 lg:p-8">
        <!-- ---------- the promise, kept where the file is dropped ---------- -->
        <div class="mb-5 flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-ink/10 pb-5">
          <span class="inline-flex items-center gap-2 text-[0.8125rem] font-medium text-teal-700">
            <ShieldCheck :size="18" :stroke-width="1.75" aria-hidden="true" />
            Runs in your browser
          </span>
          <span aria-hidden="true" class="hidden h-4 w-px bg-ink/15 sm:block" />
          <span class="text-[0.8125rem] text-sub">No upload, no signup, no copy kept anywhere.</span>
        </div>

        <p
          v-if="notice"
          class="mb-5 rounded-xl2 border border-gold-500/30 bg-gold-100/60 px-4 py-3 text-[0.875rem] leading-relaxed text-ink"
        >
          {{ notice }}
        </p>

        <!-- ---------- empty ---------- -->
        <div v-if="status === 'empty'">
          <LabelDropzone :busy="busy" @files="handleFiles" />
          <p class="mt-4 text-[0.875rem] leading-relaxed text-sub">
            Drop the label sheet you downloaded from the seller panel — a PDF, or a JPG or PNG of a printed sheet.
            Several files at once is fine.
          </p>
        </div>

        <!-- ---------- loading / detecting / processing ---------- -->
        <ProcessingState
          v-if="busy"
          :step="progress?.step || FALLBACK_STEP[status]"
          :message="progress?.message"
          :file-name="progress?.fileName"
          :file-index="progress?.fileIndex"
          :file-count="progress?.fileCount"
          :page-index="progress?.pageIndex"
          :page-count="progress?.pageCount"
          :value="progress?.value"
          :indeterminate="!progress"
          @cancel="cancelJob"
        />

        <!-- ---------- ready / empty-result ---------- -->
        <div v-if="editing && doc" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_19rem]">
          <div class="min-w-0">
            <div v-if="docs.length > 1" class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Open files">
              <button
                v-for="(item, i) in docs"
                :key="item.id"
                type="button"
                :aria-current="i === activeDoc ? 'true' : undefined"
                :class="[
                  'max-w-[14rem] truncate rounded-full border px-3 py-1.5 font-mono text-[0.75rem] transition duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2',
                  i === activeDoc
                    ? 'border-teal-500/40 bg-teal-50 text-teal-700'
                    : 'border-ink/15 bg-paper text-sub hover:border-ink/30',
                ]"
                @click="
                  () => {
                    activeDoc = i;
                    activePage = 0;
                  }
                "
              >
                {{ item.name }}
              </button>
            </div>

            <LabelCanvas
              :page="preview"
              :rects="pageData?.rects || []"
              :page-label="pageLabel"
              :busy="!preview"
              @change="handleRects"
            >
              <template v-if="doc.numPages > 1" #actions>
                <span class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    :disabled="activePage === 0"
                    :class="PAGE_BTN"
                    @click="activePage = Math.max(0, activePage - 1)"
                  >
                    <ChevronLeft :size="16" :stroke-width="1.75" aria-hidden="true" />
                    <span class="sr-only">Previous page</span>
                  </button>

                  <span class="font-mono text-[0.75rem] tabular-nums text-sub">
                    {{ activePage + 1 }}/{{ doc.numPages }}
                  </span>

                  <button
                    type="button"
                    :disabled="activePage >= doc.numPages - 1"
                    :class="PAGE_BTN"
                    @click="activePage = Math.min(doc.numPages - 1, activePage + 1)"
                  >
                    <ChevronRight :size="16" :stroke-width="1.75" aria-hidden="true" />
                    <span class="sr-only">Next page</span>
                  </button>
                </span>
              </template>
            </LabelCanvas>
          </div>

          <!-- ---------- the side rail ---------- -->
          <div class="lg:border-l lg:border-ink/10 lg:pl-6">
            <TemplatePicker
              :value="template"
              :disabled="busy"
              :detected-count="pageData ? pageData.rects.length : null"
              @change="handleTemplate"
            />

            <fieldset v-if="doc.kind !== 'pdf'" class="mt-6">
              <legend class="font-mono text-[11px] uppercase tracking-[0.18em] text-sub">Image output</legend>
              <div class="mt-3 flex gap-2">
                <label
                  v-for="option in [
                    { id: 'png', label: 'PNG', hint: 'Lossless' },
                    { id: 'jpeg', label: 'JPG', hint: 'Smaller' },
                  ]"
                  :key="option.id"
                  :class="[
                    'flex flex-1 cursor-pointer flex-col rounded-xl2 border px-3 py-2.5 transition duration-200 focus-within:ring-2 focus-within:ring-teal-500 focus-within:ring-offset-2',
                    imageFormat === option.id ? 'border-teal-500/40 bg-teal-50' : 'border-ink/15 bg-paper hover:border-ink/30',
                  ]"
                >
                  <input
                    type="radio"
                    name="image-format"
                    :value="option.id"
                    :checked="imageFormat === option.id"
                    class="sr-only"
                    @change="imageFormat = option.id"
                  />
                  <span class="font-mono text-[0.8125rem] text-ink">{{ option.label }}</span>
                  <span class="mt-0.5 text-[0.75rem] text-sub">{{ option.hint }}</span>
                </label>
              </div>
            </fieldset>

            <!-- Tied to the page on screen rather than to the batch: a sheet can
                 detect fine on page 1 and find nothing on page 7, and the note
                 belongs where the seller is actually looking. -->
            <div
              v-if="pageData && pageData.rects.length === 0"
              class="mt-6 rounded-xl2 border border-gold-500/30 bg-gold-100/60 p-4"
            >
              <p class="flex items-start gap-2.5 text-[0.875rem] font-medium leading-relaxed text-ink">
                <AlertTriangle :size="18" :stroke-width="1.75" aria-hidden="true" class="mt-px shrink-0 text-gold-700" />
                No labels found on this page
              </p>
              <p class="mt-2 text-[0.8125rem] leading-relaxed text-sub">
                {{ pageData?.reason || 'Nothing on this page is shaped like a label.' }} Pick the template that matches
                your sheet, or draw the boxes yourself on the preview.
              </p>
            </div>

            <div class="mt-6 border-t border-ink/10 pt-5">
              <p class="text-[0.875rem] text-sub">
                <span class="font-mono tabular-nums text-ink">{{ boxCount }}</span>
                {{ boxCount === 1 ? ' box' : ' boxes' }} across
                <span class="font-mono tabular-nums text-ink">{{ docs.length }}</span>
                {{ docs.length === 1 ? ' file' : ' files' }}
              </p>

              <button
                type="button"
                :disabled="boxCount === 0"
                class="mt-3 inline-flex h-11 w-full items-center justify-center gap-2 rounded-full bg-teal-500 px-5 font-medium text-white shadow-hair transition duration-200 ease-spring hover:-translate-y-px hover:bg-teal-600 hover:shadow-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 active:scale-[0.985] disabled:pointer-events-none disabled:opacity-50"
                @click="handleProcess"
              >
                <Scissors :size="18" :stroke-width="1.75" aria-hidden="true" />
                <template v-if="boxCount === 1">Crop the label</template>
                <template v-else>
                  Crop <span class="font-mono tabular-nums">{{ boxCount }}</span> labels
                </template>
              </button>

              <button
                type="button"
                class="mt-3 inline-flex h-10 w-full items-center justify-center gap-2 rounded-full border border-ink/15 bg-paper px-4 text-[0.875rem] text-ink transition duration-200 hover:border-ink/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ink/40 focus-visible:ring-offset-2"
                @click="reset"
              >
                <RotateCcw :size="16" :stroke-width="1.75" aria-hidden="true" />
                Use a different sheet
              </button>
            </div>
          </div>
        </div>

        <!-- ---------- success ---------- -->
        <ResultsGrid
          v-if="status === 'success'"
          :items="results"
          :zip-name="zipName"
          :failed-count="failedCount"
          @adjust="backToBoxes"
          @start-over="reset"
        />

        <!-- ---------- error ---------- -->
        <div v-if="status === 'error' && error" role="alert" class="rounded-xl2 border border-loss-500/25 bg-loss-100/60 p-5 sm:p-6">
          <p class="flex items-start gap-2.5 font-display text-h3 font-semibold text-ink">
            <AlertTriangle :size="22" :stroke-width="1.75" aria-hidden="true" class="mt-0.5 shrink-0 text-loss-700" />
            {{ error.title }}
          </p>
          <p class="mt-3 max-w-[62ch] text-[0.9375rem] leading-relaxed text-sub">{{ error.message }}</p>
          <button
            type="button"
            class="mt-5 inline-flex h-11 items-center justify-center gap-2 rounded-full bg-teal-500 px-5 font-medium text-white shadow-hair transition duration-200 ease-spring hover:-translate-y-px hover:bg-teal-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2"
            @click="reset"
          >
            <RotateCcw :size="18" :stroke-width="1.75" aria-hidden="true" />
            Try another file
          </button>
        </div>
      </div>
    </Container>
  </section>

  <!-- ---------- how it works ---------- -->
  <Section id="how" tone="paper">
    <SectionHead
      eyebrow="How it works"
      title="Three steps, all of them on your machine"
      lede="No account, no queue, no waiting for a server to hand the file back."
    />

    <ol class="grid gap-5 sm:grid-cols-3 sm:gap-6">
      <Reveal v-for="(step, i) in STEPS" :key="step.title" as="li" :delay="i * 0.06">
        <Card class="h-full p-6">
          <span class="font-mono text-[0.75rem] tabular-nums tracking-[0.18em] text-teal-500">
            {{ String(i + 1).padStart(2, '0') }}
          </span>
          <h3 class="mt-4 font-display text-h3 font-semibold text-ink">{{ step.title }}</h3>
          <p class="mt-3 text-[0.9375rem] leading-relaxed text-sub">{{ step.body }}</p>
        </Card>
      </Reveal>
    </ol>
  </Section>

  <!-- ---------- supported formats ---------- -->
  <Section id="formats" tone="tint">
    <SectionHead
      eyebrow="Sheet layouts"
      title="What it reads well"
      lede="Auto detect is the starting point and handles most sheets on its own. These presets are here for the ones it does not, and every number in them can be adjusted."
    />

    <Reveal>
      <div class="overflow-x-auto rounded-xl2 border border-ink/10 bg-card shadow-hair">
        <table class="w-full min-w-[38rem] border-collapse text-left">
          <caption class="sr-only">
            Common shipping label sheet layouts this tool handles, with the number of labels on each sheet.
          </caption>
          <thead>
            <tr class="border-b border-ink/10">
              <th
                v-for="head in ['Marketplace', 'Sheet', 'Labels', 'What it cuts']"
                :key="head"
                scope="col"
                class="px-5 py-3.5 font-mono text-[11px] uppercase tracking-[0.14em] text-sub"
              >
                {{ head }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in FORMAT_ROWS" :key="row.id" class="border-b border-ink/10 last:border-b-0">
              <th scope="row" class="px-5 py-4 align-top text-[0.9375rem] font-medium text-ink">
                {{ row.marketplace }}
              </th>
              <td class="px-5 py-4 align-top text-[0.9375rem] text-sub">{{ row.sheet }}</td>
              <td class="px-5 py-4 align-top font-mono text-[0.9375rem] tabular-nums text-ink">{{ row.perSheet }}</td>
              <td class="px-5 py-4 align-top text-[0.9375rem] text-sub">{{ row.description }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </Reveal>

    <p class="mt-6 max-w-[68ch] text-[0.875rem] leading-relaxed text-sub">
      These are common layouts, not certified formats. Marketplaces change their sheets without telling anyone, so treat
      every preset as a starting point and move the boxes until they match what is actually on your page. Zenvory is
      independent — not affiliated with, endorsed by or partnered with Meesho, Flipkart, Amazon or any other
      marketplace. The tool only reads a file you have already downloaded yourself.
    </p>
  </Section>

  <!-- ---------- why bother ---------- -->
  <Section id="why" tone="paper">
    <SectionHead
      eyebrow="Why crop at all"
      title="One sheet, four packets"
      lede="The marketplace prints four labels on one page because it saves paper. Your packing table does not work that way."
    />

    <div class="grid gap-5 sm:grid-cols-2 sm:gap-6">
      <Reveal v-for="(item, i) in WHY" :key="item.title" :delay="i * 0.06">
        <Card class="h-full p-6">
          <span class="grid h-10 w-10 place-items-center rounded-[0.625rem] bg-teal-50 text-teal-500">
            <component :is="item.icon" :size="20" :stroke-width="1.75" aria-hidden="true" />
          </span>
          <h3 class="mt-4 font-display text-h3 font-semibold text-ink">{{ item.title }}</h3>
          <p class="mt-3 text-[0.9375rem] leading-relaxed text-sub">{{ item.body }}</p>
        </Card>
      </Reveal>
    </div>
  </Section>

  <!-- ---------- FAQ ---------- -->
  <Section id="faq" tone="paper">
    <div class="grid lg:grid-cols-12 lg:gap-x-10">
      <div class="lg:col-span-5 xl:col-span-4">
        <SectionHead
          eyebrow="Questions"
          title="What sellers ask before they drop a file"
          lede="Mostly about privacy, and rightly so — a label sheet is a list of your customers."
        />
      </div>

      <Reveal class="lg:col-span-7 xl:col-span-8">
        <Accordion :items="FAQS" />
      </Reveal>
    </div>
  </Section>

  <!-- ---------- the quiet cross-sell ---------- -->
  <Section tone="paper">
    <Reveal>
      <Card tone="tint" class="p-7 sm:p-10">
        <div class="grid gap-7 lg:grid-cols-[1.4fr_1fr] lg:items-center lg:gap-10">
          <div>
            <Chip tone="teal">From the people who built this</Chip>

            <h2 class="mt-5 max-w-xl font-display text-[clamp(1.5rem,2.4vw,2rem)] font-bold tracking-tight text-ink">
              Cropping labels is the easy part of the day
            </h2>

            <p class="mt-4 max-w-xl text-[0.9375rem] leading-relaxed text-sub">
              The harder part lands later — the payment report that does not match the orders, the return that came back
              short, the claim window that closed while you were packing. Zenvory reads the report files you already
              download and shows what actually reached your bank against what the order said it would.
            </p>

            <div class="mt-7 flex flex-wrap gap-3">
              <Button to="/" variant="primary">See what Zenvory does</Button>
              <Button to="/pricing" variant="link" :icon="ArrowRight">Pricing</Button>
            </div>
          </div>

          <ul class="space-y-3">
            <li v-for="line in CROSS_SELL" :key="line" class="flex items-start gap-2.5 text-[0.9375rem] text-ink">
              <Check :size="18" :stroke-width="1.75" aria-hidden="true" class="mt-0.5 shrink-0 text-teal-500" />
              {{ line }}
            </li>
          </ul>
        </div>
      </Card>
    </Reveal>
  </Section>
</template>
