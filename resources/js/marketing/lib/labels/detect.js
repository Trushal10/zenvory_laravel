/**
 * Zenvory — shipping label cropper: DETECTION.
 *
 * Finds the individual labels on a rendered page using recursive XY-cut
 * projection profiles. This is the classical document-segmentation technique and
 * it is the right tool here: a label sheet is a handful of dense rectangles
 * separated by genuinely empty paper, which is exactly the structure XY-cut was
 * built for. No model, no weights, no network call — a few passes over an array.
 *
 * THE ALGORITHM
 * -------------
 *   1. Downscale to grayscale (long edge capped) so the whole thing is cheap.
 *   2. Otsu's method picks the ink/paper threshold from the image itself, so a
 *      grey scan, a thermal print and a crisp digital PDF all work without a
 *      magic constant.
 *   3. Trim a dark scan border, or the page is one solid block and nothing cuts.
 *   4. Build row and column ink profiles over an integral image, so measuring
 *      any line or region is O(1) however deep the recursion goes.
 *   5. Find runs of near-empty lines wider than a minimum gutter, and read them
 *      as an even grid — see `fitGrid`, which is the difference between four
 *      boxes and eight on a sheet whose labels have no printed border. Recurse
 *      into each block, alternate the axis, and stop after two levels, since a
 *      third level of cutting is the inside of a label rather than a sheet.
 *   6. Throw away blocks that are too small, too thin, too empty or the wrong
 *      shape — page numbers, staple marks, fold lines, scanner dust.
 *   7. Sort into reading order and normalise.
 *
 * WHERE IT STRUGGLES, HONESTLY
 * ----------------------------
 * XY-cut reads whitespace, so it needs whitespace. A sheet whose labels touch,
 * or one whose labels have no printed border and put the address and the barcode
 * in two columns with a clear channel between them, can come back cut in the
 * wrong place. That is why the tool never treats this output as final: every box
 * is draggable, and a marketplace template is one click away. Detection is a
 * good first guess, not an answer.
 *
 * WHAT IT RETURNS
 * ---------------
 * NORMALISED rects — `{x, y, w, h}` as fractions of the page, y running DOWN
 * from the top edge — matching `crop.js` and `templates.js`. The caller can feed
 * a fast, downscaled preview canvas in and still map the result onto the
 * full-resolution original, because nothing that leaves this file is in pixels.
 *
 * Everything runs in the browser, on data the seller already has. This module
 * performs no network I/O of any kind, and it imports nothing but its sibling
 * `templates.js`.
 */

/**
 * Grid mode lives in `templates.js`, but detection and templates are two answers
 * to the same question, so both are reachable from here.
 * @see module:templates
 */
export { gridRects } from './templates.js';

/* ------------------------------------------------------------------ *
 * Tuning
 * ------------------------------------------------------------------ */

/**
 * Every knob, with the reasoning. Fractions are used almost everywhere rather
 * than pixel counts: a 96 DPI screenshot and a 300 DPI scan of the same sheet
 * must behave identically, and they only do if the thresholds scale with the
 * page.
 */
export const DEFAULT_DETECT_OPTIONS = Object.freeze({
  /** Long edge of the working copy, in pixels. Detail below this is noise. */
  maxDimension: 1200,

  /**
   * Bleed grown outward on each side of a finished box, as a fraction of that
   * box's own size. The blocks come back tight around the ink, and a barcode
   * that has had its outermost bar shaved is a barcode a scanner refuses.
   */
  padding: 0.012,

  /**
   * Smallest run of empty lines that counts as a gutter, as a fraction of the
   * page's SHORT edge. About 3.8 mm on A4 — wider than the leading between two
   * lines of an address, narrower than the band between two labels.
   */
  minGutter: 0.018,

  /**
   * Smallest a label may be along either axis, as a fraction of that axis.
   * Applied to finished blocks, which is how a printed rule, a fold line and a
   * page number get dropped without ever affecting where the cuts fall.
   */
  minLabelSide: 0.12,

  /** Smallest a label may be, as a fraction of the page area. */
  minArea: 0.012,

  /** Ink coverage a block must have to be a label rather than a stray mark. */
  minInk: 0.015,

  /**
   * Shape gate. A shipping label is portrait, landscape or square — never a
   * 20:1 sliver. Deliberately generous: a 4 x 6 in label is 0.67, an A4 half is
   * 1.41, and anything outside this range is a rule, a fold line or a caption.
   */
  minAspect: 0.28,
  maxAspect: 3.2,

  /**
   * Ink a line may carry and still count as empty, as a fraction of its length.
   * Small on purpose. It has to forgive scanner speckle in a gutter while still
   * seeing the two thin verticals where a bordered label's own frame crosses the
   * line — those borders are what stop a boxed label being cut into pieces.
   */
  noiseTolerance: 0.004,

  /**
   * How far a gap may sit from where an even grid would put it, as a fraction
   * of one cell. This is what lets the grid fit tolerate a sheet whose margins
   * are not quite symmetric without letting it match whitespace at random.
   */
  gridTolerance: 0.12,

  /**
   * FALLBACK ONLY, once the grid fit has failed: a gap must be at least this
   * fraction of the widest gap in the same block to be cut on. Splitting on the
   * dominant whitespace separates "between two labels" from "between two lines
   * of an address", but it cannot separate "between two labels" from "inside
   * one label", which is why it is second in line and not first.
   */
  gapDominance: 0.6,

  /** Most cuts to make on one axis of one block. Six slices is already unlikely. */
  maxSplitsPerAxis: 5,

  /**
   * How many levels of cutting to allow, and the single most important number
   * here.
   *
   * A label sheet is a grid: one set of cuts down the page, one set across it.
   * Two levels reach every cell of any grid, however many rows and columns it
   * has. A THIRD level is never a sheet — it is the inside of a label, where the
   * band between the address block and the barcode is genuinely wider than the
   * band between two labels, and no threshold can tell them apart. Left to run,
   * the recursion happily returns twelve boxes for a four-label sheet, which
   * reads to a seller as a broken tool.
   *
   * The cost is a sheet that needs three levels — a header band above a grid
   * that itself sits in columns. That sheet comes back under-cut rather than
   * over-cut, which the seller fixes with one drag, or with a template.
   */
  maxDepth: 2,

  /** Below this spread of grey the page is one flat tone: blank, or a photo of a wall. */
  minContrast: 6,

  /** Ink and paper must be at least this far apart on the 0-255 scale to be real. */
  minSeparation: 40,

  /** Below this ink coverage the page is empty. */
  minPageInk: 0.001,

  /** Above this the page is mostly dark, and edges cannot be read from it. */
  maxPageInk: 0.75,

  /** Fraction of each edge that may be eaten while trimming a dark scan border. */
  borderTrim: 0.12,

  /** Ink coverage that makes an edge line part of a border rather than content. */
  borderDensity: 0.6,

  /** A single block covering this much of the page in both axes IS the page. */
  fullPageCoverage: 0.8,

  /**
   * Ink allowed to sit outside that single block before the page stops counting
   * as one label, as a fraction of the page's ink. Dust and a staple mark are
   * under this; a header line the filters just discarded is not.
   */
  strayInk: 0.02,

  /**
   * Vertical overlap two boxes need to share a row when sorting, as a fraction
   * of the shorter one. Labels a few pixels out of line must not scramble.
   */
  rowTolerance: 0.5,
});

/* ------------------------------------------------------------------ *
 * Why a page produced no labels
 * ------------------------------------------------------------------ */

/**
 * Reason codes from `analysePage`. The interface needs these to say something
 * true when detection finds nothing, instead of shrugging.
 * @type {Readonly<Record<string,string>>}
 */
export const DETECT_REASONS = Object.freeze({
  OK: 'ok',
  BLANK: 'blank',
  LOW_CONTRAST: 'low-contrast',
  DARK: 'dark',
  NO_BLOCKS: 'no-blocks',
});

/** Default wording for each reason. The UI may say it better; it must not say less. */
const REASON_TEXT = Object.freeze({
  ok: 'Labels found.',
  blank: 'This page is empty — there is almost no ink on it.',
  'low-contrast':
    'This page is one flat tone, so there is nothing to tell ink and paper apart. A faint scan '
    + 'usually does this.',
  dark:
    'Most of this page is dark, so the edges between labels cannot be read. Picking a template is '
    + 'the quicker route here.',
  'no-blocks':
    'There is ink on this page, but nothing on it is shaped like a label. Pick a template, or draw '
    + 'the boxes yourself.',
});

/**
 * Plain-English version of a reason code.
 * @param {string} reason
 * @returns {string}
 */
export function describeReason(reason) {
  return REASON_TEXT[reason] || 'This page could not be read.';
}

/* ------------------------------------------------------------------ *
 * Input
 * ------------------------------------------------------------------ */

/**
 * Accept an ImageData, a canvas of either flavour, or anything else shaped like
 * ImageData (which is what a test harness hands us outside a browser).
 * @param {ImageData|HTMLCanvasElement|OffscreenCanvas|{data:Uint8ClampedArray,width:number,height:number}} source
 * @returns {{data:Uint8ClampedArray|Uint8Array,width:number,height:number}}
 */
function toImageData(source) {
  if (!source || typeof source !== 'object') {
    throw new TypeError('detectLabels: expected ImageData or a canvas, got nothing.');
  }

  if (typeof source.getContext === 'function') {
    const ctx = source.getContext('2d', { willReadFrequently: true });
    if (!ctx) throw new TypeError('detectLabels: this canvas has no 2D context to read.');
    return ctx.getImageData(0, 0, source.width, source.height);
  }

  const { data, width, height } = source;
  if (!data || !Number.isInteger(width) || !Number.isInteger(height) || width < 1 || height < 1) {
    throw new TypeError('detectLabels: expected ImageData or a canvas.');
  }
  if (data.length < width * height * 4) {
    throw new TypeError('detectLabels: this image data is shorter than its own dimensions.');
  }
  return source;
}

/**
 * Downscale to a single grayscale channel.
 *
 * Box-averaged rather than nearest-neighbour: dropping pixels drops thin strokes
 * outright, whereas averaging turns them grey and Otsu still finds them.
 * Transparency is composited onto white first — a PNG exported with a
 * transparent background is otherwise read as a page of solid ink.
 *
 * @param {{data:Uint8ClampedArray|Uint8Array,width:number,height:number}} image
 * @param {number} maxDimension
 * @returns {{gray:Uint8Array,width:number,height:number,scale:number}}
 */
function toGrayscale(image, maxDimension) {
  const { data, width: sourceW, height: sourceH } = image;

  const cap = Number.isFinite(maxDimension) && maxDimension > 0 ? maxDimension : 1200;
  const scale = Math.min(1, cap / Math.max(sourceW, sourceH));
  const w = Math.max(1, Math.round(sourceW * scale));
  const h = Math.max(1, Math.round(sourceH * scale));

  const gray = new Uint8Array(w * h);
  const stepX = sourceW / w;
  const stepY = sourceH / h;

  for (let y = 0; y < h; y += 1) {
    const y0 = Math.floor(y * stepY);
    const y1 = Math.min(sourceH, Math.max(y0 + 1, Math.floor((y + 1) * stepY)));

    for (let x = 0; x < w; x += 1) {
      const x0 = Math.floor(x * stepX);
      const x1 = Math.min(sourceW, Math.max(x0 + 1, Math.floor((x + 1) * stepX)));

      let total = 0;
      let count = 0;

      for (let sy = y0; sy < y1; sy += 1) {
        const rowStart = sy * sourceW;
        for (let sx = x0; sx < x1; sx += 1) {
          const i = (rowStart + sx) * 4;
          // Rec. 601 luma: the weights the eye actually uses.
          const luma = 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
          const alpha = data[i + 3];
          total += alpha === 255 ? luma : (luma * alpha + 255 * (255 - alpha)) / 255;
          count += 1;
        }
      }

      gray[y * w + x] = Math.round(total / count);
    }
  }

  return { gray, width: w, height: h, scale };
}

/* ------------------------------------------------------------------ *
 * Thresholding
 * ------------------------------------------------------------------ */

/**
 * Otsu's method: the threshold that best separates the histogram into two
 * classes. Chosen over a fixed constant because the same sheet arrives as a
 * clean 255/0 digital render, a grey 200/90 phone photo and a washed-out thermal
 * print, and one constant cannot serve all three.
 *
 * The class means come back too. Their distance is the honest test of whether
 * there are two classes at all: on a blank page Otsu still returns a threshold,
 * it just sits inside the noise, and the means end up almost on top of each
 * other.
 *
 * @param {Uint8Array} gray
 * @returns {{threshold:number, stdDev:number, darkMean:number, lightMean:number, separation:number}}
 */
function otsu(gray) {
  const histogram = new Float64Array(256);
  for (let i = 0; i < gray.length; i += 1) histogram[gray[i]] += 1;

  const total = gray.length;
  let weightedSum = 0;
  for (let v = 0; v < 256; v += 1) weightedSum += v * histogram[v];

  const mean = weightedSum / total;
  let variance = 0;
  for (let v = 0; v < 256; v += 1) {
    const d = v - mean;
    variance += histogram[v] * d * d;
  }
  variance /= total;

  let darkWeight = 0;
  let darkSum = 0;
  let best = -1;
  let threshold = 127;
  let darkMean = mean;
  let lightMean = mean;

  for (let v = 0; v < 256; v += 1) {
    darkWeight += histogram[v];
    if (darkWeight === 0) continue;
    const lightWeight = total - darkWeight;
    if (lightWeight === 0) break;

    darkSum += v * histogram[v];
    const mDark = darkSum / darkWeight;
    const mLight = (weightedSum - darkSum) / lightWeight;
    const between = darkWeight * lightWeight * (mDark - mLight) * (mDark - mLight);

    if (between > best) {
      best = between;
      threshold = v;
      darkMean = mDark;
      lightMean = mLight;
    }
  }

  return {
    threshold,
    stdDev: Math.sqrt(variance),
    darkMean,
    lightMean,
    separation: lightMean - darkMean,
  };
}

/* ------------------------------------------------------------------ *
 * Integral image
 * ------------------------------------------------------------------ */

/**
 * Running sum of the ink mask, so the ink inside any rectangle — and therefore
 * any row or column of any block — is four array reads regardless of size. The
 * recursion measures thousands of lines; without this it would be quadratic.
 *
 * @param {Uint8Array} gray
 * @param {number} threshold Pixels at or below this are ink.
 * @param {number} w
 * @param {number} h
 * @returns {Int32Array} (w+1) * (h+1) entries.
 */
function integrate(gray, threshold, w, h) {
  const stride = w + 1;
  const sum = new Int32Array(stride * (h + 1));

  for (let y = 0; y < h; y += 1) {
    let rowRun = 0;
    const row = y * w;
    const out = (y + 1) * stride;
    const prev = y * stride;
    for (let x = 0; x < w; x += 1) {
      rowRun += gray[row + x] <= threshold ? 1 : 0;
      sum[out + x + 1] = sum[prev + x + 1] + rowRun;
    }
  }

  return sum;
}

/**
 * Ink inside a half-open rectangle, in pixels.
 * @param {Int32Array} sum
 * @param {number} stride
 * @returns {(x0:number,y0:number,x1:number,y1:number)=>number}
 */
function inkCounter(sum, stride) {
  return (x0, y0, x1, y1) =>
    sum[y1 * stride + x1] - sum[y0 * stride + x1] - sum[y1 * stride + x0] + sum[y0 * stride + x0];
}

/* ------------------------------------------------------------------ *
 * Blocks
 * ------------------------------------------------------------------ */

/**
 * Ink a line may carry and still read as empty. The floor of 1 is what forgives
 * a single speck of scanner dust sitting in an otherwise perfect gutter.
 * @param {number} length
 * @param {number} tolerance
 * @returns {number}
 */
function emptyLimit(length, tolerance) {
  return Math.max(1, Math.round(tolerance * length));
}

/**
 * Strip a dark border off the page.
 *
 * A sheet scanned on a flatbed with the lid up, or photographed on a desk, comes
 * back with a black frame. That frame touches every edge of the page, so every
 * row and column carries ink, so no gutter is ever empty and the whole page
 * collapses into one block. Eating contiguous mostly-ink lines inward fixes it.
 * Capped, because a genuinely dense sheet must not be nibbled away.
 *
 * @param {(x0:number,y0:number,x1:number,y1:number)=>number} ink
 * @param {number} w
 * @param {number} h
 * @param {typeof DEFAULT_DETECT_OPTIONS} opts
 * @returns {{x0:number,y0:number,x1:number,y1:number,trimmed:boolean}}
 */
function trimBorder(ink, w, h, opts) {
  let x0 = 0;
  let y0 = 0;
  let x1 = w;
  let y1 = h;

  const limitX = Math.floor(w * opts.borderTrim);
  const limitY = Math.floor(h * opts.borderTrim);

  let eaten = 0;
  while (eaten < limitY && y1 - y0 > 2 && ink(x0, y0, x1, y0 + 1) >= opts.borderDensity * (x1 - x0)) {
    y0 += 1;
    eaten += 1;
  }
  eaten = 0;
  while (eaten < limitY && y1 - y0 > 2 && ink(x0, y1 - 1, x1, y1) >= opts.borderDensity * (x1 - x0)) {
    y1 -= 1;
    eaten += 1;
  }
  eaten = 0;
  while (eaten < limitX && x1 - x0 > 2 && ink(x0, y0, x0 + 1, y1) >= opts.borderDensity * (y1 - y0)) {
    x0 += 1;
    eaten += 1;
  }
  eaten = 0;
  while (eaten < limitX && x1 - x0 > 2 && ink(x1 - 1, y0, x1, y1) >= opts.borderDensity * (y1 - y0)) {
    x1 -= 1;
    eaten += 1;
  }

  return { x0, y0, x1, y1, trimmed: x0 > 0 || y0 > 0 || x1 < w || y1 < h };
}

/**
 * Shrink a block to the ink inside it, dropping empty margins on all four sides.
 * Done before every split, so leading and trailing whitespace never masquerades
 * as a gutter and the boxes that come out sit tight against the content.
 *
 * @param {{x0:number,y0:number,x1:number,y1:number}} block
 * @param {{ink:Function, opts:typeof DEFAULT_DETECT_OPTIONS}} ctx
 * @returns {{x0:number,y0:number,x1:number,y1:number}|null} Null if it is empty.
 */
function tighten(block, ctx) {
  const { ink, opts } = ctx;
  let { x0, y0, x1, y1 } = block;

  const limitY = emptyLimit(x1 - x0, opts.noiseTolerance);
  while (y0 < y1 && ink(x0, y0, x1, y0 + 1) <= limitY) y0 += 1;
  while (y1 > y0 && ink(x0, y1 - 1, x1, y1) <= limitY) y1 -= 1;
  if (y1 <= y0) return null;

  const limitX = emptyLimit(y1 - y0, opts.noiseTolerance);
  while (x0 < x1 && ink(x0, y0, x0 + 1, y1) <= limitX) x0 += 1;
  while (x1 > x0 && ink(x1 - 1, y0, x1, y1) <= limitX) x1 -= 1;
  if (x1 <= x0) return null;

  return { x0, y0, x1, y1 };
}

/**
 * Try to read a run of gaps as an even grid, and return the gaps that fit.
 *
 * THIS IS THE RULE THAT MAKES DETECTION WORK ON REAL SHEETS, and it is worth
 * being clear about why the obvious rule does not.
 *
 * The obvious rule is "cut at the widest whitespace". On a sheet whose labels
 * have no printed border, that rule is wrong: all four labels are the same
 * template, so the band between the address block and the barcode lines up
 * across the whole row and shows up in the page profile as a gap that is
 * genuinely WIDER than the gutter between the labels themselves. Cutting there
 * slices every label in half, and no threshold on width can tell the two bands
 * apart, because the wrong one is bigger.
 *
 * What does tell them apart is position. A label sheet is a grid of equal cells
 * — that is the entire premise of the templates in the sibling module — so the
 * real gutters sit at even fractions of the page and the label's own internal
 * whitespace does not. So: for each plausible cell count, ask where an even grid
 * would put its cuts, and see whether a gap is actually sitting at each of those
 * places. The largest count that fits wins, because a missed cut cannot be
 * recovered later while a spurious one is easy to see.
 *
 * Sheets that are not grids fall through to the dominance rule in `segmentsOn`.
 *
 * @param {Array<[number,number]>} gaps Candidate gaps, in order along the axis.
 * @param {number} start Block start along the axis.
 * @param {number} end Block end along the axis.
 * @param {number} minCell Smallest a cell may be, in pixels.
 * @param {typeof DEFAULT_DETECT_OPTIONS} opts
 * @returns {Array<[number,number]>|null} The fitting gaps, or null.
 */
function fitGrid(gaps, start, end, minCell, opts) {
  const length = end - start;
  const mostCells = Math.min(opts.maxSplitsPerAxis + 1, gaps.length + 1);

  for (let cells = mostCells; cells >= 2; cells -= 1) {
    const cell = length / cells;
    if (cell < minCell) continue;

    const tolerance = opts.gridTolerance * cell;
    const chosen = [];
    let from = 0; // gaps must be used in order, and no gap twice

    for (let i = 1; i < cells; i += 1) {
      const ideal = start + i * cell;
      let best = -1;
      let bestWidth = 0;

      for (let g = from; g < gaps.length; g += 1) {
        const [a, b] = gaps[g];
        if (Math.abs((a + b) / 2 - ideal) > tolerance) continue;
        if (b - a > bestWidth) {
          bestWidth = b - a;
          best = g;
        }
      }

      if (best < 0) {
        chosen.length = 0;
        break;
      }
      chosen.push(gaps[best]);
      from = best + 1;
    }

    if (chosen.length === cells - 1) return chosen;
  }

  return null;
}

/**
 * Find where a block should be cut along one axis.
 *
 * Returns the resulting segments rather than the gaps, because the segments are
 * what the recursion needs and because merging away undersized slices is easier
 * to reason about on segments.
 *
 * @param {{x0:number,y0:number,x1:number,y1:number}} block
 * @param {'x'|'y'} axis 'y' cuts horizontally into rows; 'x' cuts into columns.
 * @param {object} ctx
 * @returns {Array<[number,number]>} Empty when this axis does not cut.
 */
function segmentsOn(block, axis, ctx) {
  const { ink, opts, gutterPx, minSideX, minSideY } = ctx;

  const vertical = axis === 'y';
  const start = vertical ? block.y0 : block.x0;
  const end = vertical ? block.y1 : block.x1;
  const crossLength = vertical ? block.x1 - block.x0 : block.y1 - block.y0;
  const limit = emptyLimit(crossLength, opts.noiseTolerance);

  // Runs of empty lines. Anything touching an edge is margin, not a gutter —
  // `tighten` has already removed those, so only interior runs are collected.
  const gaps = [];
  let runStart = -1;

  for (let i = start; i < end; i += 1) {
    const lineInk = vertical
      ? ink(block.x0, i, block.x1, i + 1)
      : ink(i, block.y0, i + 1, block.y1);

    if (lineInk <= limit) {
      if (runStart < 0) runStart = i;
    } else if (runStart >= 0) {
      if (runStart > start) gaps.push([runStart, i]);
      runStart = -1;
    }
  }

  const qualifying = gaps.filter(([a, b]) => b - a >= gutterPx);
  if (qualifying.length === 0) return [];

  // First choice: read the gaps as an even grid, which is what a label sheet is.
  let cuts = fitGrid(qualifying, start, end, vertical ? minSideY : minSideX, opts);

  if (!cuts) {
    // Second choice, for sheets that are not grids: cut on the dominant
    // whitespace only. The widest gap in the block sets the bar for the rest.
    let widest = 0;
    for (const [a, b] of qualifying) widest = Math.max(widest, b - a);
    const bar = Math.max(gutterPx, opts.gapDominance * widest);

    cuts = qualifying.filter(([a, b]) => b - a >= bar);
    if (cuts.length === 0) return [];

    if (cuts.length > opts.maxSplitsPerAxis) {
      cuts = cuts
        .slice()
        .sort((p, q) => q[1] - q[0] - (p[1] - p[0]))
        .slice(0, opts.maxSplitsPerAxis)
        .sort((p, q) => p[0] - q[0]);
    }
  }

  const segments = [];
  let cursor = start;
  for (const [a, b] of cuts) {
    segments.push([cursor, a]);
    cursor = b;
  }
  segments.push([cursor, end]);

  // Slices too thin to be a label are deliberately NOT folded back into their
  // neighbours here. A printed rule across the sheet, or a page number at the
  // foot, is its own segment; merging it into the label above would put the
  // rule's full-width ink back inside that block and silently block every
  // column cut underneath it. They are emitted, and the size, shape and ink
  // filters at the end drop them.
  return segments;
}

/**
 * The recursion. Tighten, cut on the preferred axis, fall back to the other,
 * emit as a leaf when neither cuts. Alternating keeps a 2 x 2 sheet from being
 * sliced twice the same way; trying the other axis first covers the sheets that
 * only stack one direction.
 *
 * @param {{x0:number,y0:number,x1:number,y1:number}} block
 * @param {'x'|'y'} axis
 * @param {number} depth
 * @param {Array} leaves
 * @param {object} ctx
 */
function xyCut(block, axis, depth, leaves, ctx) {
  const tight = tighten(block, ctx);
  if (!tight) return;

  if (depth >= ctx.opts.maxDepth) {
    leaves.push(tight);
    return;
  }

  const other = axis === 'y' ? 'x' : 'y';
  let used = axis;
  let segments = segmentsOn(tight, axis, ctx);

  if (segments.length === 0) {
    used = other;
    segments = segmentsOn(tight, other, ctx);
  }

  if (segments.length === 0) {
    leaves.push(tight);
    return;
  }

  const next = used === 'y' ? 'x' : 'y';
  for (const [a, b] of segments) {
    const child =
      used === 'y'
        ? { x0: tight.x0, y0: a, x1: tight.x1, y1: b }
        : { x0: a, y0: tight.y0, x1: b, y1: tight.y1 };
    xyCut(child, next, depth + 1, leaves, ctx);
  }
}

/* ------------------------------------------------------------------ *
 * Rect helpers, shared with the editor
 * ------------------------------------------------------------------ */

/**
 * Hold a normalised rect inside the page and keep it big enough to see.
 *
 * Boxes dragged up and to the left arrive with negative width or height; they
 * are rewritten right-way-round rather than rejected, which is what lets the
 * canvas editor draw a new box in any direction. Unlike `clampRect` in
 * `crop.js` this never throws — it is called on every pointer move.
 *
 * @param {{x:number,y:number,w:number,h:number}} rect
 * @param {number} [minSize=0.01] Smallest side, as a fraction of the page.
 * @returns {{x:number,y:number,w:number,h:number}}
 */
export function clampRectToPage(rect, minSize = 0.01) {
  const values = [rect?.x, rect?.y, rect?.w, rect?.h];
  if (!values.every((n) => typeof n === 'number' && Number.isFinite(n))) {
    return { x: 0, y: 0, w: minSize, h: minSize };
  }

  let x0 = Math.min(rect.x, rect.x + rect.w);
  let y0 = Math.min(rect.y, rect.y + rect.h);
  let x1 = Math.max(rect.x, rect.x + rect.w);
  let y1 = Math.max(rect.y, rect.y + rect.h);

  x0 = Math.min(Math.max(x0, 0), 1);
  y0 = Math.min(Math.max(y0, 0), 1);
  x1 = Math.min(Math.max(x1, 0), 1);
  y1 = Math.min(Math.max(y1, 0), 1);

  const floor = Math.min(Math.max(minSize, 0), 1);
  const w = Math.max(x1 - x0, floor);
  const h = Math.max(y1 - y0, floor);

  return {
    x: Math.min(x0, 1 - w),
    y: Math.min(y0, 1 - h),
    w,
    h,
  };
}

/**
 * Sort boxes the way a person reads them: top to bottom, then left to right.
 *
 * Rows are grouped by vertical overlap rather than by a raw y sort, because two
 * labels printed a few pixels out of line would otherwise interleave and the
 * downloads would come out numbered 1, 3, 2, 4. Export it, because the editor
 * has to renumber after every move.
 *
 * @param {Array<{x:number,y:number,w:number,h:number}>} rects
 * @param {{rowTolerance?:number}} [options]
 * @returns {Array<{x:number,y:number,w:number,h:number}>} A new array.
 */
export function sortReadingOrder(rects, options = {}) {
  const tolerance = Number.isFinite(Number(options.rowTolerance))
    ? Number(options.rowTolerance)
    : DEFAULT_DETECT_OPTIONS.rowTolerance;

  const ordered = (Array.isArray(rects) ? rects.slice() : []).sort((a, b) => a.y - b.y || a.x - b.x);
  const bands = [];

  for (const rect of ordered) {
    const band = bands[bands.length - 1];
    if (band) {
      const overlap = Math.min(band.bottom, rect.y + rect.h) - Math.max(band.top, rect.y);
      const shorter = Math.min(band.bottom - band.top, rect.h);
      if (overlap >= tolerance * shorter) {
        band.items.push(rect);
        band.top = Math.min(band.top, rect.y);
        band.bottom = Math.max(band.bottom, rect.y + rect.h);
        continue;
      }
    }
    bands.push({ top: rect.y, bottom: rect.y + rect.h, items: [rect] });
  }

  const out = [];
  for (const band of bands) {
    band.items.sort((a, b) => a.x - b.x);
    out.push(...band.items);
  }
  return out;
}

/* ------------------------------------------------------------------ *
 * Detection
 * ------------------------------------------------------------------ */

/**
 * Find the labels on a rendered page.
 *
 * @param {ImageData|HTMLCanvasElement|OffscreenCanvas} imageData
 *   A rendered page. A downscaled preview is fine — the result is normalised, so
 *   it maps back onto the full-resolution original either way.
 * @param {Partial<typeof DEFAULT_DETECT_OPTIONS>} [options]
 * @returns {Array<{x:number,y:number,w:number,h:number}>}
 *   Normalised, y down from the top, in reading order. Empty when the page holds
 *   no labels — call `analysePage` instead if you need to say why.
 */
export function detectLabels(imageData, options = {}) {
  return analysePage(imageData, options).rects;
}

/**
 * Detection, with the workings shown. Same result as `detectLabels` plus the
 * measurements behind it, so the interface can explain an empty result and a
 * developer can see what the page actually looked like.
 *
 * @param {ImageData|HTMLCanvasElement|OffscreenCanvas} imageData
 * @param {Partial<typeof DEFAULT_DETECT_OPTIONS>} [options]
 * @returns {{
 *   rects: Array<{x:number,y:number,w:number,h:number}>,
 *   reason: string,
 *   message: string,
 *   threshold: number,
 *   contrast: number,
 *   separation: number,
 *   inkRatio: number,
 *   blocks: number,
 *   borderTrimmed: boolean,
 *   width: number,
 *   height: number,
 *   sampleWidth: number,
 *   sampleHeight: number,
 * }}
 */
export function analysePage(imageData, options = {}) {
  const opts = { ...DEFAULT_DETECT_OPTIONS, ...(options || {}) };
  const image = toImageData(imageData);

  const { gray, width: w, height: h } = toGrayscale(image, opts.maxDimension);
  const { threshold, stdDev, separation } = otsu(gray);

  /** @param {string} reason @param {object} [extra] */
  const report = (reason, extra = {}) => ({
    rects: [],
    reason,
    message: describeReason(reason),
    threshold,
    contrast: stdDev,
    separation,
    inkRatio: 0,
    blocks: 0,
    borderTrimmed: false,
    width: image.width,
    height: image.height,
    sampleWidth: w,
    sampleHeight: h,
    ...extra,
  });

  // One flat tone. Otsu still returns a threshold on a blank page; it just sits
  // inside the noise, and the two classes land on top of each other.
  if (stdDev < opts.minContrast || separation < opts.minSeparation) {
    return report(DETECT_REASONS.LOW_CONTRAST);
  }

  const stride = w + 1;
  const sum = integrate(gray, threshold, w, h);
  const ink = inkCounter(sum, stride);

  const pageArea = w * h;
  if (ink(0, 0, w, h) / pageArea < opts.minPageInk) {
    return report(DETECT_REASONS.BLANK);
  }

  const region = trimBorder(ink, w, h, opts);
  const regionArea = Math.max(1, (region.x1 - region.x0) * (region.y1 - region.y0));
  const regionInk = ink(region.x0, region.y0, region.x1, region.y1) / regionArea;

  if (regionInk < opts.minPageInk) {
    return report(DETECT_REASONS.BLANK, { borderTrimmed: region.trimmed });
  }
  if (regionInk > opts.maxPageInk) {
    return report(DETECT_REASONS.DARK, { inkRatio: regionInk, borderTrimmed: region.trimmed });
  }

  // Every size threshold in the recursion is derived here, once, from the page —
  // never from a pixel count, so DPI cannot change the outcome.
  const ctx = {
    ink,
    opts,
    gutterPx: Math.max(3, Math.round(opts.minGutter * Math.min(w, h))),
    minSideX: Math.max(2, Math.round(opts.minLabelSide * w)),
    minSideY: Math.max(2, Math.round(opts.minLabelSide * h)),
  };

  const leaves = [];
  // Start on 'y': sheets stack labels down the page more often than across, so
  // the first cut is usually the row band and the reading order falls out.
  xyCut({ x0: region.x0, y0: region.y0, x1: region.x1, y1: region.y1 }, 'y', 0, leaves, ctx);

  const kept = [];
  const keptBlocks = [];
  for (const block of leaves) {
    const bw = block.x1 - block.x0;
    const bh = block.y1 - block.y0;

    if (bw < ctx.minSideX || bh < ctx.minSideY) continue;
    if ((bw * bh) / pageArea < opts.minArea) continue;

    const aspect = bw / bh;
    if (aspect < opts.minAspect || aspect > opts.maxAspect) continue;

    if (ink(block.x0, block.y0, block.x1, block.y1) / (bw * bh) < opts.minInk) continue;

    // Normalise first, then grow the bleed, so padding is a fraction of the box
    // rather than of whatever resolution happened to come in.
    const pad = Math.max(0, opts.padding);
    kept.push(
      clampRectToPage(
        {
          x: block.x0 / w - (bw / w) * pad,
          y: block.y0 / h - (bh / h) * pad,
          w: (bw / w) * (1 + pad * 2),
          h: (bh / h) * (1 + pad * 2),
        },
        0,
      ),
    );
    keptBlocks.push(block);
  }

  if (kept.length === 0) {
    return report(DETECT_REASONS.NO_BLOCKS, {
      inkRatio: regionInk,
      blocks: leaves.length,
      borderTrimmed: region.trimmed,
    });
  }

  // One block covering the whole sheet IS the sheet: a single label printed to
  // the page, or a thermal export. Snap it out to the full page so the crop
  // keeps the label's own quiet margin instead of shaving it to the ink.
  //
  // Only when the rest of the page is genuinely bare, though. Growing the box
  // must never pull back in something the filters just threw out — a header
  // line above a single label would otherwise end up inside the crop precisely
  // because it was rejected.
  if (
    kept.length === 1
    && kept[0].w >= opts.fullPageCoverage
    && kept[0].h >= opts.fullPageCoverage
  ) {
    const block = keptBlocks[0];
    const total = ink(0, 0, w, h);
    const outside = total - ink(block.x0, block.y0, block.x1, block.y1);
    if (outside <= opts.strayInk * total) {
      kept[0] = { x: 0, y: 0, w: 1, h: 1 };
    }
  }

  return {
    rects: sortReadingOrder(kept, opts),
    reason: DETECT_REASONS.OK,
    message: describeReason(DETECT_REASONS.OK),
    threshold,
    contrast: stdDev,
    separation,
    inkRatio: regionInk,
    blocks: leaves.length,
    borderTrimmed: region.trimmed,
    width: image.width,
    height: image.height,
    sampleWidth: w,
    sampleHeight: h,
  };
}
