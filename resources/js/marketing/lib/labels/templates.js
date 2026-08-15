/**
 * Zenvory — shipping label cropper: SHEET TEMPLATES.
 *
 * A template is a starting point for cutting a label sheet by grid rather than
 * by detection: "this A4 has four labels, two across and two down, with roughly
 * this much space around them". The seller adjusts the numbers in the UI and
 * watches the boxes move on the preview, so nothing here has to be exact — it
 * only has to be close enough that two nudges finish the job.
 *
 * WHERE THE NUMBERS CAME FROM
 * ---------------------------
 * They were taken off label sheets that sellers download from each marketplace
 * dashboard, measured on the page at 100% and rounded to the nearest millimetre
 * or half. That is all they are. Marketplaces change these layouts whenever they
 * like, panels and courier partners re-flow them, and a sheet printed through a
 * third-party shipping panel may look nothing like the one below. Every value is
 * therefore editable and every template says so.
 *
 * Zenvory is not affiliated with Meesho, Flipkart, Amazon or any other
 * marketplace, and none of these layouts is an official or sanctioned format.
 * The tool reads a sheet the seller already downloaded; the marketplace names
 * are here so a seller can find the right starting point quickly.
 *
 * UNITS
 * -----
 * `gutter` and `margin` are MILLIMETRES, because that is the only unit a seller
 * can check with a ruler. `gridRects` converts them against the real page size
 * and returns NORMALISED rects — `{x, y, w, h}` as fractions of the page, y
 * running DOWN from the top edge — which is the coordinate contract every module
 * in this folder speaks. `crop.js` owns the conversion to PDF points and the
 * y-flip that goes with it; nothing here needs to know about either.
 *
 * No React, no DOM, no network. This file is plain data and arithmetic.
 */

/* ------------------------------------------------------------------ *
 * Page sizes
 * ------------------------------------------------------------------ */

/** Points per millimetre, the PDF unit being 1/72 inch. */
const MM_PER_POINT = 25.4 / 72;

/** Assumed screen density when a caller hands us pixels with no DPI. */
const DEFAULT_DPI = 96;

/**
 * The paper a label sheet actually arrives on. `a4` covers nearly everything;
 * the 4x6 entries are the thermal roll sizes that single-label exports use.
 * @type {Readonly<Record<string, Readonly<{id:string,label:string,widthMm:number,heightMm:number}>>>}
 */
export const PAGE_SIZES = Object.freeze({
  a4: Object.freeze({ id: 'a4', label: 'A4 portrait', widthMm: 210, heightMm: 297 }),
  a4Landscape: Object.freeze({
    id: 'a4Landscape',
    label: 'A4 landscape',
    widthMm: 297,
    heightMm: 210,
  }),
  letter: Object.freeze({ id: 'letter', label: 'US Letter', widthMm: 215.9, heightMm: 279.4 }),
  thermal4x6: Object.freeze({
    id: 'thermal4x6',
    label: '4 × 6 in thermal',
    widthMm: 101.6,
    heightMm: 152.4,
  }),
});

/* ------------------------------------------------------------------ *
 * The templates
 * ------------------------------------------------------------------ */

/** Id of the pseudo-template that runs detection instead of a grid. */
export const AUTO_TEMPLATE_ID = 'auto';

/** What the picker should land on before the seller chooses anything. */
export const DEFAULT_TEMPLATE_ID = AUTO_TEMPLATE_ID;

/**
 * @typedef {Object} LabelTemplate
 * @property {string}  id           Stable key, safe to persist.
 * @property {string}  label        Shown in the picker.
 * @property {string}  marketplace  Grouping label; 'Any' for the neutral grids.
 * @property {string}  sheet        Human description of the paper, for the formats table.
 * @property {string}  description  One plain sentence about what this cuts.
 * @property {'grid'|'auto'} mode   'auto' runs detection; 'grid' uses the numbers below.
 * @property {number|null} rows     Cells down the page. Null in auto mode.
 * @property {number|null} cols     Cells across the page. Null in auto mode.
 * @property {number|null} gutter   Millimetres between cells. Null in auto mode.
 * @property {number|{top:number,right:number,bottom:number,left:number}|null} margin
 *   Millimetres from the page edge — one number for all four sides, or per side.
 * @property {string|null} page     Key into PAGE_SIZES, used when the real page
 *   size is unknown. The actual page always wins if the caller passes it.
 */

/**
 * Starting points, ordered the way the picker shows them: detection first,
 * then by how often Indian sellers hit each sheet, then the neutral grids.
 * @type {ReadonlyArray<Readonly<LabelTemplate>>}
 */
export const TEMPLATES = Object.freeze([
  Object.freeze({
    id: AUTO_TEMPLATE_ID,
    label: 'Auto detect',
    marketplace: 'Any',
    sheet: 'Any page',
    description:
      'Finds the labels by looking at the page. Start here — it handles most sheets, and you can '
      + 'still drag any box afterwards.',
    mode: 'auto',
    rows: null,
    cols: null,
    gutter: null,
    margin: null,
    page: null,
  }),

  // Meesho's A4 export puts four labels on the page in a 2 x 2 block with a
  // narrow band down the middle and a slightly wider band across it. Sellers
  // print these on a normal inkjet and cut with scissors, so the numbers below
  // sit a shade inside the printed rule to avoid clipping the barcode.
  Object.freeze({
    id: 'meesho-a4-4up',
    label: 'Meesho A4 — 4 labels',
    marketplace: 'Meesho',
    sheet: 'A4 portrait',
    description: 'Four labels arranged two across and two down on one A4 page.',
    mode: 'grid',
    rows: 2,
    cols: 2,
    gutter: 5,
    margin: 7,
    page: 'a4',
  }),

  // The "thermal" download: one label per page on a 4 x 6 in roll, already
  // trimmed. There is almost nothing to cut off, so the margin is a hair only.
  Object.freeze({
    id: 'meesho-single',
    label: 'Meesho single label',
    marketplace: 'Meesho',
    sheet: '4 × 6 in thermal',
    description: 'One label per page, as the thermal-printer download produces it.',
    mode: 'grid',
    rows: 1,
    cols: 1,
    gutter: 0,
    margin: 2,
    page: 'thermal4x6',
  }),

  // Flipkart's A4 sheet stacks two labels, one above the other, each roughly a
  // landscape half of the page. The band between them is wider than Meesho's.
  Object.freeze({
    id: 'flipkart-a4-2up',
    label: 'Flipkart A4 — 2 labels',
    marketplace: 'Flipkart',
    sheet: 'A4 portrait',
    description: 'Two labels stacked one above the other on one A4 page.',
    mode: 'grid',
    rows: 2,
    cols: 1,
    gutter: 8,
    margin: 8,
    page: 'a4',
  }),

  Object.freeze({
    id: 'flipkart-single',
    label: 'Flipkart single label',
    marketplace: 'Flipkart',
    sheet: '4 × 6 in thermal',
    description: 'One label per page, as the thermal download produces it.',
    mode: 'grid',
    rows: 1,
    cols: 1,
    gutter: 0,
    margin: 2,
    page: 'thermal4x6',
  }),

  // Amazon's Easy Ship / Seller Flex A4 sheet is another 2 x 2, drawn tighter
  // to the paper edge than Meesho's with an even band both ways.
  Object.freeze({
    id: 'amazon-a4-4up',
    label: 'Amazon A4 — 4 labels',
    marketplace: 'Amazon',
    sheet: 'A4 portrait',
    description: 'Four labels arranged two across and two down on one A4 page.',
    mode: 'grid',
    rows: 2,
    cols: 2,
    gutter: 5,
    margin: 5,
    page: 'a4',
  }),

  // Neutral grids for everything else — courier panels, aggregators, a sheet a
  // seller assembled themselves. Round numbers, deliberately, because these are
  // meant to be edited rather than trusted.
  Object.freeze({
    id: 'generic-2x2',
    label: 'Generic 2 × 2',
    marketplace: 'Any',
    sheet: 'A4 portrait',
    description: 'Four equal cells on a page. Adjust the spacing to match your sheet.',
    mode: 'grid',
    rows: 2,
    cols: 2,
    gutter: 8,
    margin: 10,
    page: 'a4',
  }),

  Object.freeze({
    id: 'generic-1x2',
    label: 'Generic 1 × 2 (side by side)',
    marketplace: 'Any',
    sheet: 'A4 portrait',
    description: 'Two tall cells side by side. Adjust the spacing to match your sheet.',
    mode: 'grid',
    rows: 1,
    cols: 2,
    gutter: 8,
    margin: 10,
    page: 'a4',
  }),
]);

/**
 * Ranges the UI's number inputs should enforce, and that `clampTemplate` holds
 * everything to. The ceilings are generous rather than realistic: 12 rows is
 * absurd for a shipping label, but refusing to let someone type it is worse.
 */
export const TEMPLATE_LIMITS = Object.freeze({
  rows: Object.freeze({ min: 1, max: 12, step: 1 }),
  cols: Object.freeze({ min: 1, max: 8, step: 1 }),
  gutter: Object.freeze({ min: 0, max: 40, step: 0.5 }),
  margin: Object.freeze({ min: 0, max: 40, step: 0.5 }),
});

/** Numbers a grid template falls back to when a field is missing or unusable. */
const GRID_FALLBACKS = Object.freeze({ rows: 2, cols: 2, gutter: 5, margin: 8 });

/* ------------------------------------------------------------------ *
 * Lookups
 * ------------------------------------------------------------------ */

/**
 * Find a template by id.
 * @param {string} id
 * @returns {Readonly<LabelTemplate>|null} Null for an unknown id — callers
 *   should fall back to auto detection rather than guessing a grid.
 */
export function getTemplate(id) {
  if (typeof id !== 'string') return null;
  return TEMPLATES.find((t) => t.id === id) || null;
}

/**
 * Does this template lay out a grid, or does it run detection?
 * @param {LabelTemplate|string|null|undefined} template
 * @returns {boolean}
 */
export function isGridTemplate(template) {
  const t = typeof template === 'string' ? getTemplate(template) : template;
  return Boolean(t && t.mode === 'grid');
}

/**
 * How many labels this template cuts from one page.
 * @param {LabelTemplate|string|null|undefined} template
 * @returns {number|null} Null in auto mode, where the count depends on the page.
 */
export function labelsPerSheet(template) {
  const t = clampTemplate(template);
  if (!t || t.mode !== 'grid') return null;
  return t.rows * t.cols;
}

/* ------------------------------------------------------------------ *
 * Sanitising user input
 * ------------------------------------------------------------------ */

/**
 * Hold a number inside a limit, falling back when it is not a number at all.
 * @param {unknown} value
 * @param {{min:number,max:number}} limit
 * @param {number} fallback
 * @param {boolean} [integer=false]
 * @returns {number}
 */
function clampNumber(value, limit, fallback, integer = false) {
  const n = typeof value === 'number' ? value : Number(value);
  if (!Number.isFinite(n)) return fallback;
  const held = Math.min(Math.max(n, limit.min), limit.max);
  return integer ? Math.round(held) : Math.round(held * 100) / 100;
}

/**
 * Clamp a margin, keeping whichever shape it arrived in: one number for all
 * four sides, or an object naming them.
 * @param {unknown} margin
 * @returns {number|{top:number,right:number,bottom:number,left:number}}
 */
function clampMargin(margin) {
  const limit = TEMPLATE_LIMITS.margin;
  if (margin && typeof margin === 'object') {
    return {
      top: clampNumber(margin.top, limit, GRID_FALLBACKS.margin),
      right: clampNumber(margin.right, limit, GRID_FALLBACKS.margin),
      bottom: clampNumber(margin.bottom, limit, GRID_FALLBACKS.margin),
      left: clampNumber(margin.left, limit, GRID_FALLBACKS.margin),
    };
  }
  return clampNumber(margin, limit, GRID_FALLBACKS.margin);
}

/**
 * Return a safe copy of a template with every editable number held inside its
 * limit. Run every value that came from a number input through this before it
 * reaches `gridRects`: an empty input reads as NaN, and NaN silently produces a
 * page of invisible boxes.
 *
 * Accepts an id string, a template object, or a template object the seller has
 * already edited. Never mutates its argument.
 *
 * @param {LabelTemplate|string|null|undefined} input
 * @returns {LabelTemplate|null} Null only when there was nothing to work with.
 */
export function clampTemplate(input) {
  const base = typeof input === 'string' ? getTemplate(input) : input;
  if (!base || typeof base !== 'object') return null;

  if (base.mode !== 'grid') {
    return { ...base, mode: 'auto', rows: null, cols: null, gutter: null, margin: null };
  }

  return {
    ...base,
    mode: 'grid',
    rows: clampNumber(base.rows, TEMPLATE_LIMITS.rows, GRID_FALLBACKS.rows, true),
    cols: clampNumber(base.cols, TEMPLATE_LIMITS.cols, GRID_FALLBACKS.cols, true),
    gutter: clampNumber(base.gutter, TEMPLATE_LIMITS.gutter, GRID_FALLBACKS.gutter),
    margin: clampMargin(base.margin),
  };
}

/* ------------------------------------------------------------------ *
 * Page size resolution
 * ------------------------------------------------------------------ */

/**
 * Convert whatever the caller knows about the page into millimetres.
 *
 * The real page size matters because the margins here are physical. pdf.js hands
 * back points, an image hands back pixels, and a seller thinks in millimetres;
 * all three arrive here and leave in the same unit.
 *
 * @param {null|undefined|string|{width:number,height:number,unit?:'pt'|'mm'|'cm'|'in'|'px',dpi?:number}} page
 *   A PAGE_SIZES key, or measured dimensions with their unit ('pt' by default,
 *   since that is what pdf.js reports).
 * @returns {{widthMm:number,heightMm:number}|null}
 */
export function pageSizeToMm(page) {
  if (!page) return null;

  if (typeof page === 'string') {
    const known = PAGE_SIZES[page];
    return known ? { widthMm: known.widthMm, heightMm: known.heightMm } : null;
  }

  const width = Number(page.width);
  const height = Number(page.height);
  if (!Number.isFinite(width) || !Number.isFinite(height) || width <= 0 || height <= 0) return null;

  const dpi = Number.isFinite(Number(page.dpi)) && Number(page.dpi) > 0 ? Number(page.dpi) : DEFAULT_DPI;

  let factor;
  switch (page.unit) {
    case 'mm':
      factor = 1;
      break;
    case 'cm':
      factor = 10;
      break;
    case 'in':
      factor = 25.4;
      break;
    case 'px':
      factor = 25.4 / dpi;
      break;
    case 'pt':
    default:
      factor = MM_PER_POINT;
      break;
  }

  return { widthMm: width * factor, heightMm: height * factor };
}

/* ------------------------------------------------------------------ *
 * Grid geometry
 * ------------------------------------------------------------------ */

/**
 * Lay out one axis: where the first cell starts, how wide each cell is, and how
 * much space sits between them — all in millimetres.
 *
 * If the margins and gutters would eat the whole page (a seller typing 40 mm
 * margins onto a 4 x 6 label), they are scaled back together rather than
 * producing negative cells. Boxes that look too small are obvious on the
 * preview; boxes that silently vanish are not.
 *
 * @param {number} pageMm Page length along this axis.
 * @param {number} count Cells along this axis.
 * @param {number} startMargin
 * @param {number} endMargin
 * @param {number} gutter
 * @returns {{start:number, cell:number, gap:number}}
 */
function layoutAxis(pageMm, count, startMargin, endMargin, gutter) {
  let a = Math.max(0, startMargin);
  let b = Math.max(0, endMargin);
  let g = Math.max(0, gutter);

  const overhead = a + b + (count - 1) * g;
  const ceiling = pageMm * 0.8; // cells always keep at least a fifth of the page

  if (overhead > ceiling && overhead > 0) {
    const k = ceiling / overhead;
    a *= k;
    b *= k;
    g *= k;
  }

  const cell = (pageMm - a - b - (count - 1) * g) / count;
  return { start: a, cell, gap: g };
}

/**
 * Hold a normalised rect inside the page without letting it collapse.
 * @param {{x:number,y:number,w:number,h:number}} rect
 * @returns {{x:number,y:number,w:number,h:number}}
 */
function holdInPage(rect) {
  const w = Math.min(Math.max(rect.w, 0), 1);
  const h = Math.min(Math.max(rect.h, 0), 1);
  return {
    x: Math.min(Math.max(rect.x, 0), 1 - w),
    y: Math.min(Math.max(rect.y, 0), 1 - h),
    w,
    h,
  };
}

/**
 * Turn a grid template into crop boxes.
 *
 * Returns NORMALISED rects — `{x, y, w, h}` as fractions of the page, y running
 * DOWN from the top edge, in reading order: left to right, then top to bottom.
 * That is the same contract `detectLabels` returns and `crop.js` consumes, so
 * the two modes are interchangeable everywhere above this line.
 *
 * The real page size should always be passed when it is known. Without it the
 * template's own paper is assumed, and a 7 mm margin meant for A4 becomes a
 * seventh of a 4 x 6 label. The template is never rotated to fit the page —
 * if a sheet comes in landscape, the seller picks a landscape template or drags
 * the boxes, because silently transposing rows and cols is worse than obvious.
 *
 * @param {LabelTemplate|string} template A template, an id, or an edited copy.
 * @param {{
 *   page?: string|{width:number,height:number,unit?:'pt'|'mm'|'cm'|'in'|'px',dpi?:number},
 *   padding?: number,
 * }} [options]
 *   `page` is the real page size. `padding` is extra bleed in millimetres, grown
 *   outward on all four sides, for sheets whose printed rule sits a touch wider
 *   than the grid.
 * @returns {Array<{x:number,y:number,w:number,h:number}>} Empty for auto mode.
 */
export function gridRects(template, options = {}) {
  const t = clampTemplate(template);
  if (!t || t.mode !== 'grid') return [];

  const size = pageSizeToMm(options.page) || pageSizeToMm(t.page) || {
    widthMm: PAGE_SIZES.a4.widthMm,
    heightMm: PAGE_SIZES.a4.heightMm,
  };

  const margin = typeof t.margin === 'object' && t.margin
    ? t.margin
    : { top: t.margin, right: t.margin, bottom: t.margin, left: t.margin };

  const across = layoutAxis(size.widthMm, t.cols, margin.left, margin.right, t.gutter);
  const down = layoutAxis(size.heightMm, t.rows, margin.top, margin.bottom, t.gutter);

  const padMm = Number.isFinite(Number(options.padding)) ? Math.max(0, Number(options.padding)) : 0;
  const rects = [];

  for (let row = 0; row < t.rows; row += 1) {
    for (let col = 0; col < t.cols; col += 1) {
      const xMm = across.start + col * (across.cell + across.gap) - padMm;
      const yMm = down.start + row * (down.cell + down.gap) - padMm;

      rects.push(
        holdInPage({
          x: xMm / size.widthMm,
          y: yMm / size.heightMm,
          w: (across.cell + padMm * 2) / size.widthMm,
          h: (down.cell + padMm * 2) / size.heightMm,
        }),
      );
    }
  }

  return rects;
}
