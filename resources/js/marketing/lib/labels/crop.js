/**
 * Zenvory — shipping label cropper: OUTPUT generation.
 *
 * Everything here runs in the browser. Nothing in this file performs network
 * I/O of any kind — no fetch, no XHR, no beacon. The seller's labels carry
 * customer names, phone numbers and addresses, and they never leave the tab.
 *
 * Two output paths, chosen by what came in:
 *
 *   PDF in  -> PDF out.   The source page is COPIED into a fresh one-page
 *                         document and its boxes are narrowed to the crop.
 *                         Text, fonts and barcodes stay vector, so a thermal
 *                         printer gets the same crisp bars the marketplace
 *                         generated. We never rasterise a PDF.
 *
 *   Image in -> PNG out.  Cropped from the full-resolution decoded bitmap,
 *                         never from the downscaled preview canvas. PNG is
 *                         lossless and the default; JPEG is opt-in.
 *
 * This module deliberately does NOT import `render.js`, so it never pulls
 * pdf.js into a bundle (or a Node test run) that only needs to cut pages.
 * Its only dependency is pdf-lib.
 *
 * COORDINATES
 * -----------
 * Every rect crossing this module's boundary is NORMALISED and in SCREEN
 * orientation: `{ x, y, w, h }` as fractions of the page as the user sees it,
 * with x running right from the left edge and **y running DOWN from the top
 * edge**. The UI never deals in pixels or points. `rectToPdfBox` below is the
 * single place that converts to PDF user space, and it is the only place that
 * is allowed to know about the y-flip.
 */

import { PDFDocument } from 'pdf-lib';

/**
 * Error codes surfaced to the UI. Every throw from this module carries one on
 * `err.code`, so the interface can say something specific and actionable
 * instead of "something went wrong".
 * @type {Readonly<Record<string, string>>}
 */
export const CROP_ERRORS = Object.freeze({
  PDF_CORRUPT: 'PDF_CORRUPT',
  PDF_ENCRYPTED: 'PDF_ENCRYPTED',
  PAGE_OUT_OF_RANGE: 'PAGE_OUT_OF_RANGE',
  RECT_INVALID: 'RECT_INVALID',
  CROP_FAILED: 'CROP_FAILED',
  IMAGE_SOURCE_INVALID: 'IMAGE_SOURCE_INVALID',
  ENCODE_FAILED: 'ENCODE_FAILED',
  OUT_OF_MEMORY: 'OUT_OF_MEMORY',
});

/**
 * Build an Error carrying a machine-readable `code` plus a message already
 * written for a human. Kept local (rather than imported) so this module stays
 * dependency-free apart from pdf-lib.
 * @param {string} code
 * @param {string} message
 * @param {unknown} [cause]
 * @returns {Error & { code: string }}
 */
function cropError(code, message, cause) {
  const err = new Error(message);
  err.code = code;
  if (cause !== undefined) err.cause = cause;
  return err;
}

/** Smallest crop we will emit, in PDF points (~1.8mm). Below this it is a slip. */
const MIN_BOX_POINTS = 5;

/** Smallest crop we will emit from a bitmap, in device pixels. */
const MIN_BOX_PIXELS = 2;

/* ------------------------------------------------------------------ *
 * Rect hygiene
 * ------------------------------------------------------------------ */

/**
 * Clamp a normalised rect into the unit square and guarantee positive extents.
 * Accepts rects expressed with negative width/height (a box dragged up-left in
 * the editor) and rewrites them right-way-round.
 *
 * @param {{x:number,y:number,w:number,h:number}} rect
 * @returns {{x:number,y:number,w:number,h:number}}
 */
export function clampRect(rect) {
  if (!rect || typeof rect !== 'object') {
    throw cropError(CROP_ERRORS.RECT_INVALID, 'That crop box is missing its position.');
  }

  const nums = [rect.x, rect.y, rect.w, rect.h];
  if (!nums.every((n) => typeof n === 'number' && Number.isFinite(n))) {
    throw cropError(CROP_ERRORS.RECT_INVALID, 'That crop box has an invalid position.');
  }

  // Normalise a backwards-dragged box, then clip to the page.
  let x0 = Math.min(rect.x, rect.x + rect.w);
  let x1 = Math.max(rect.x, rect.x + rect.w);
  let y0 = Math.min(rect.y, rect.y + rect.h);
  let y1 = Math.max(rect.y, rect.y + rect.h);

  x0 = Math.min(Math.max(x0, 0), 1);
  x1 = Math.min(Math.max(x1, 0), 1);
  y0 = Math.min(Math.max(y0, 0), 1);
  y1 = Math.min(Math.max(y1, 0), 1);

  const w = x1 - x0;
  const h = y1 - y0;

  if (w <= 0 || h <= 0) {
    throw cropError(
      CROP_ERRORS.RECT_INVALID,
      'That crop box has no area. Drag it wider before exporting.',
    );
  }

  return { x: x0, y: y0, w, h };
}

/* ------------------------------------------------------------------ *
 * THE Y-FLIP — the one conversion everything else reuses
 * ------------------------------------------------------------------ */

/**
 * Snap a page rotation to one of 0 / 90 / 180 / 270.
 * @param {number} angle
 * @returns {0|90|180|270}
 */
function normaliseRotation(angle) {
  const a = Number.isFinite(angle) ? angle : 0;
  const snapped = Math.round(a / 90) * 90;
  return /** @type {0|90|180|270} */ ((((snapped % 360) + 360) % 360));
}

/**
 * Convert a normalised SCREEN-space rect into a PDF user-space box, in points.
 *
 * This is the single easiest thing to get wrong in the whole feature, so it
 * lives in one function that everything reuses.
 *
 * Two independent transforms are happening:
 *
 * 1. THE Y-FLIP. A canvas puts its origin at the TOP-left with y growing
 *    DOWNWARD. PDF user space puts its origin at the BOTTOM-left with y
 *    growing UPWARD. So `{x:0, y:0, w:0.5, h:0.5}` — the top-left quadrant on
 *    screen — is the region y ∈ [height/2, height] in points, not [0, height/2].
 *    Miss this and every crop comes out vertically mirrored, which looks
 *    entirely plausible on a symmetric 4-up sheet and is completely wrong.
 *
 * 2. THE PAGE ROTATION. pdf.js renders through a viewport that has ALREADY
 *    applied the page's /Rotate entry, so the rect we are handed is relative to
 *    the page as displayed. A /Rotate 90 page whose MediaBox is 595x842 is
 *    drawn 842x595. We therefore have to rotate back into unrotated user space,
 *    which is the space MediaBox and CropBox are written in.
 *
 * Working in normalised coordinates throughout:
 *   (s, t) = position across / down the page AS DISPLAYED, both 0..1
 *   (u, v) = position right / UP the page UNROTATED, both 0..1
 *
 *   rot   0:  u = s          v = 1 - t
 *   rot  90:  u = t          v = s
 *   rot 180:  u = 1 - s      v = t
 *   rot 270:  u = 1 - t      v = 1 - s
 *
 * The rot-0 row is the pure y-flip; the others fold the rotation in. Each was
 * derived by tracking where the unrotated corners land on screen, and all four
 * are exercised by the quadrant test described in this module's history.
 *
 * @param {{x:number,y:number,w:number,h:number}} rect
 *   Normalised, screen-oriented, y measured downward from the top.
 * @param {{x:number,y:number,width:number,height:number}} box
 *   The page's effective visible box in UNROTATED user space (points). `x`/`y`
 *   are its lower-left corner and are frequently non-zero on real-world PDFs.
 * @param {number} [rotation=0] The page's /Rotate value in degrees.
 * @returns {{x:number,y:number,width:number,height:number}} Box in points,
 *   `x`/`y` being the lower-left corner, ready for `setMediaBox`.
 */
export function rectToPdfBox(rect, box, rotation = 0) {
  const r = clampRect(rect);
  const rot = normaliseRotation(rotation);

  // Screen-space intervals: s across, t down.
  const s0 = r.x;
  const s1 = r.x + r.w;
  const t0 = r.y;
  const t1 = r.y + r.h;

  // Map into unrotated normalised space. Because each mapping is monotonic per
  // axis, transforming both interval ends and re-sorting gives the right box.
  let u0;
  let u1;
  let v0;
  let v1;

  switch (rot) {
    case 90:
      u0 = t0;
      u1 = t1;
      v0 = s0;
      v1 = s1;
      break;
    case 180:
      u0 = 1 - s1;
      u1 = 1 - s0;
      v0 = t0;
      v1 = t1;
      break;
    case 270:
      u0 = 1 - t1;
      u1 = 1 - t0;
      v0 = 1 - s1;
      v1 = 1 - s0;
      break;
    default: // 0 — the plain y-flip
      u0 = s0;
      u1 = s1;
      v0 = 1 - t1;
      v1 = 1 - t0;
      break;
  }

  // Normalised -> points, offset by the box's own lower-left origin.
  const x0 = box.x + u0 * box.width;
  const x1 = box.x + u1 * box.width;
  const y0 = box.y + v0 * box.height;
  const y1 = box.y + v1 * box.height;

  return {
    x: Math.min(x0, x1),
    y: Math.min(y0, y1),
    width: Math.abs(x1 - x0),
    height: Math.abs(y1 - y0),
  };
}

/* ------------------------------------------------------------------ *
 * PDF -> PDF
 * ------------------------------------------------------------------ */

/**
 * The page area a viewer actually shows: CropBox clipped to MediaBox. pdf.js
 * renders this same region, so it is the frame our normalised rects are
 * measured against. A malformed CropBox that misses the MediaBox entirely is
 * ignored in favour of the MediaBox.
 *
 * @param {import('pdf-lib').PDFPage} page
 * @returns {{x:number,y:number,width:number,height:number}}
 */
function effectiveBox(page) {
  const media = page.getMediaBox();
  let crop;
  try {
    crop = page.getCropBox();
  } catch {
    crop = media;
  }

  const x0 = Math.max(media.x, crop.x);
  const y0 = Math.max(media.y, crop.y);
  const x1 = Math.min(media.x + media.width, crop.x + crop.width);
  const y1 = Math.min(media.y + media.height, crop.y + crop.height);

  if (x1 - x0 <= 0 || y1 - y0 <= 0) return media;
  return { x: x0, y: y0, width: x1 - x0, height: y1 - y0 };
}

/**
 * Turn a pdf-lib load/parse failure into something the UI can act on.
 * @param {unknown} err
 * @returns {Error & { code: string }}
 */
function translateLoadError(err) {
  const name = err && typeof err === 'object' ? String(err.name || '') : '';
  const message = err && typeof err === 'object' ? String(err.message || '') : String(err);

  if (name === 'EncryptedPDFError' || /encrypt/i.test(message)) {
    return cropError(
      CROP_ERRORS.PDF_ENCRYPTED,
      'This PDF is password-protected, so its pages cannot be cut. Open it in your PDF reader, ' +
        'print or export it to a new unprotected PDF, then bring that file back here.',
      err,
    );
  }

  return cropError(
    CROP_ERRORS.PDF_CORRUPT,
    'This PDF could not be read. It may be damaged or only partly downloaded — try downloading ' +
      'the label sheet from the marketplace again.',
    err,
  );
}

/**
 * Load a source PDF once and cut many crops from it.
 *
 * Reach for this whenever more than one label is coming out of a file. Parsing
 * a 50-page sheet is the expensive part; `cropPdf` is a convenience wrapper
 * that pays that cost per call, which turns a 200-label batch quadratic.
 *
 * The source bytes are never mutated — pdf-lib parses a private copy.
 *
 * @param {Uint8Array|ArrayBuffer} sourceBytes The original PDF file bytes.
 * @returns {Promise<{
 *   pageCount: number,
 *   pageInfo(pageIndex: number): { width: number, height: number, rotation: number,
 *                                 viewWidth: number, viewHeight: number },
 *   crop(pageIndex: number, rect: {x:number,y:number,w:number,h:number}): Promise<Uint8Array>,
 *   dispose(): void,
 * }>}
 */
export async function createPdfCropper(sourceBytes) {
  const bytes = toUint8(sourceBytes);

  let source;
  try {
    // `updateMetadata: false` keeps pdf-lib from stamping a ModDate onto the
    // document we are only ever reading from.
    source = await PDFDocument.load(bytes, { updateMetadata: false });
  } catch (err) {
    throw translateLoadError(err);
  }

  const pageCount = source.getPageCount();
  if (pageCount === 0) {
    throw cropError(CROP_ERRORS.PDF_CORRUPT, 'This PDF has no pages in it.');
  }

  let disposed = false;

  /**
   * @param {number} pageIndex zero-based
   * @returns {import('pdf-lib').PDFPage}
   */
  function pageAt(pageIndex) {
    if (disposed) {
      throw cropError(CROP_ERRORS.CROP_FAILED, 'This file was already closed.');
    }
    if (!Number.isInteger(pageIndex) || pageIndex < 0 || pageIndex >= pageCount) {
      throw cropError(
        CROP_ERRORS.PAGE_OUT_OF_RANGE,
        `This PDF has ${pageCount} page${pageCount === 1 ? '' : 's'}, so page ${
          Number(pageIndex) + 1
        } does not exist.`,
      );
    }
    return source.getPage(pageIndex);
  }

  return {
    pageCount,

    pageInfo(pageIndex) {
      const page = pageAt(pageIndex);
      const box = effectiveBox(page);
      const rotation = normaliseRotation(page.getRotation().angle);
      const turned = rotation === 90 || rotation === 270;
      return {
        width: box.width,
        height: box.height,
        rotation,
        // How the page is actually displayed, which is what the preview canvas
        // and therefore every normalised rect is measured against.
        viewWidth: turned ? box.height : box.width,
        viewHeight: turned ? box.width : box.height,
      };
    },

    async crop(pageIndex, rect) {
      const page = pageAt(pageIndex);
      const box = effectiveBox(page);
      const rotation = normaliseRotation(page.getRotation().angle);
      const target = rectToPdfBox(rect, box, rotation);

      if (target.width < MIN_BOX_POINTS || target.height < MIN_BOX_POINTS) {
        throw cropError(
          CROP_ERRORS.RECT_INVALID,
          'That crop box is too small to be a label. Make it larger and try again.',
        );
      }

      try {
        const out = await PDFDocument.create();

        // copyPages performs a deep object copy: content streams, fonts,
        // vector barcode artwork, annotations and the page's own /Rotate all
        // come across untouched. This is what keeps the output printable at
        // full fidelity — nothing here goes anywhere near a canvas.
        const [copied] = await out.copyPages(source, [pageIndex]);
        out.addPage(copied);

        // Narrow every box that could widen the visible area back to the crop.
        // MediaBox is the one that must be right; CropBox matters because most
        // viewers prefer it, and the remaining three are only set when the
        // source page carried them, since a stale box larger than the MediaBox
        // is malformed.
        copied.setMediaBox(target.x, target.y, target.width, target.height);
        copied.setCropBox(target.x, target.y, target.width, target.height);
        if (copied.node.BleedBox()) {
          copied.setBleedBox(target.x, target.y, target.width, target.height);
        }
        if (copied.node.TrimBox()) {
          copied.setTrimBox(target.x, target.y, target.width, target.height);
        }
        if (copied.node.ArtBox()) {
          copied.setArtBox(target.x, target.y, target.width, target.height);
        }

        // Do not inherit the source document's metadata: marketplace exports
        // routinely carry the seller's account name in Author/Title.
        out.setProducer('Zenvory shipping label cropper');
        out.setCreator('Zenvory shipping label cropper');

        return await out.save({ useObjectStreams: true });
      } catch (err) {
        if (err && err.code) throw err;
        throw cropError(
          CROP_ERRORS.CROP_FAILED,
          'This label could not be written out. The page may use a feature this tool cannot copy.',
          err,
        );
      }
    },

    dispose() {
      disposed = true;
      source = null;
    },
  };
}

/**
 * Cut a single rectangle out of one page of a PDF, vector intact.
 *
 * Convenience wrapper around `createPdfCropper`. For more than one crop out of
 * the same file, build the cropper once instead — see `cropPdfMany`.
 *
 * @param {Uint8Array|ArrayBuffer} sourceBytes The original PDF file bytes.
 * @param {number} pageIndex Zero-based page number.
 * @param {{x:number,y:number,w:number,h:number}} rect Normalised, y down from the top.
 * @returns {Promise<Uint8Array>} A complete one-page PDF.
 */
export async function cropPdf(sourceBytes, pageIndex, rect) {
  const cropper = await createPdfCropper(sourceBytes);
  try {
    return await cropper.crop(pageIndex, rect);
  } finally {
    cropper.dispose();
  }
}

/**
 * Hand the browser back to the event loop so a long batch cannot freeze the
 * tab. `setTimeout(0)` rather than a microtask: microtasks run before paint and
 * would starve the progress bar we are trying to keep moving.
 * @returns {Promise<void>}
 */
function yieldToEventLoop() {
  return new Promise((resolve) => {
    setTimeout(resolve, 0);
  });
}

/**
 * Cut many rectangles out of one PDF, parsing the source exactly once and
 * yielding between labels so the tab stays responsive on a 50-page sheet.
 *
 * A failure on one label does not abandon the rest — it is reported in that
 * item's `error` and the batch carries on, because losing 49 good labels to
 * one bad box is the wrong trade.
 *
 * @param {Uint8Array|ArrayBuffer} sourceBytes
 * @param {Array<{pageIndex:number, rect:{x:number,y:number,w:number,h:number}}>} items
 * @param {{ onProgress?: (done:number, total:number) => void, signal?: AbortSignal }} [options]
 * @returns {Promise<Array<{ pageIndex:number, rect:object, data?:Uint8Array, error?:Error }>>}
 */
export async function cropPdfMany(sourceBytes, items, options = {}) {
  const { onProgress, signal } = options;
  const list = Array.isArray(items) ? items : [];
  const cropper = await createPdfCropper(sourceBytes);
  const results = [];

  try {
    for (let i = 0; i < list.length; i += 1) {
      if (signal?.aborted) break;

      const { pageIndex, rect } = list[i];
      try {
        const data = await cropper.crop(pageIndex, rect);
        results.push({ pageIndex, rect, data });
      } catch (err) {
        results.push({ pageIndex, rect, error: err });
      }

      onProgress?.(i + 1, list.length);
      await yieldToEventLoop();
    }
  } finally {
    cropper.dispose();
  }

  return results;
}

/* ------------------------------------------------------------------ *
 * Image -> PNG / JPEG
 * ------------------------------------------------------------------ */

/**
 * Natural pixel dimensions of anything drawable. Deliberately reads the
 * FULL-resolution source: cropping from a downscaled preview canvas is the
 * quiet way to ship blurry, unscannable barcodes.
 *
 * @param {ImageBitmap|HTMLImageElement|HTMLCanvasElement|OffscreenCanvas} source
 * @returns {{ width: number, height: number }}
 */
function sourceSize(source) {
  if (!source) {
    throw cropError(CROP_ERRORS.IMAGE_SOURCE_INVALID, 'This image could not be read.');
  }

  const width = source.naturalWidth ?? source.width;
  const height = source.naturalHeight ?? source.height;

  if (!Number.isFinite(width) || !Number.isFinite(height) || width < 1 || height < 1) {
    throw cropError(
      CROP_ERRORS.IMAGE_SOURCE_INVALID,
      'This image has no readable size. It may be damaged — try re-saving it as a PNG or JPG.',
    );
  }

  return { width, height };
}

/**
 * Read a canvas out as a Blob, across both canvas flavours.
 * @param {HTMLCanvasElement|OffscreenCanvas} canvas
 * @param {string} mime
 * @param {number|undefined} quality
 * @returns {Promise<Blob>}
 */
async function canvasToBlob(canvas, mime, quality) {
  if (typeof canvas.convertToBlob === 'function') {
    return canvas.convertToBlob({ type: mime, quality });
  }

  return new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (blob) resolve(blob);
        else reject(cropError(CROP_ERRORS.ENCODE_FAILED, 'This label image could not be saved.'));
      },
      mime,
      quality,
    );
  });
}

/**
 * Crop a rectangle out of a decoded image at full resolution.
 *
 * PNG by default because it is lossless and a barcode that has been through
 * JPEG ringing is a barcode a scanner argues with. JPEG stays available for
 * sellers who need a smaller file and is flattened onto white first, since a
 * transparent PNG source would otherwise composite to black.
 *
 * @param {ImageBitmap|HTMLImageElement|HTMLCanvasElement|OffscreenCanvas} bitmap
 *   The FULL-resolution decoded image — never the preview canvas.
 * @param {{x:number,y:number,w:number,h:number}} rect Normalised, y down from the top.
 * @param {{ format?: 'png'|'jpeg', quality?: number, background?: string }} [options]
 * @returns {Promise<Blob>}
 */
export async function cropImage(bitmap, rect, options = {}) {
  const { format = 'png', quality = 0.92, background = '#ffffff' } = options;

  const { width: srcW, height: srcH } = sourceSize(bitmap);
  const r = clampRect(rect);

  // Normalised -> device pixels. No y-flip: canvas and our rects share the
  // same top-left origin, which is precisely why PDF output needs its own path.
  const sx = Math.round(r.x * srcW);
  const sy = Math.round(r.y * srcH);
  const sw = Math.max(MIN_BOX_PIXELS, Math.min(Math.round(r.w * srcW), srcW - sx));
  const sh = Math.max(MIN_BOX_PIXELS, Math.min(Math.round(r.h * srcH), srcH - sy));

  if (sw < MIN_BOX_PIXELS || sh < MIN_BOX_PIXELS) {
    throw cropError(
      CROP_ERRORS.RECT_INVALID,
      'That crop box is too small to be a label. Make it larger and try again.',
    );
  }

  const isJpeg = format === 'jpeg' || format === 'jpg';
  const mime = isJpeg ? 'image/jpeg' : 'image/png';

  let canvas = null;
  let ctx = null;

  try {
    canvas =
      typeof OffscreenCanvas === 'function'
        ? new OffscreenCanvas(sw, sh)
        : Object.assign(document.createElement('canvas'), { width: sw, height: sh });

    ctx = canvas.getContext('2d', { alpha: !isJpeg });
    if (!ctx) {
      throw cropError(CROP_ERRORS.ENCODE_FAILED, 'This browser could not open a drawing surface.');
    }

    if (isJpeg) {
      ctx.fillStyle = background;
      ctx.fillRect(0, 0, sw, sh);
    }

    // 1:1 — source pixels land on destination pixels, no resampling.
    ctx.drawImage(bitmap, sx, sy, sw, sh, 0, 0, sw, sh);

    return await canvasToBlob(canvas, mime, isJpeg ? quality : undefined);
  } catch (err) {
    if (err && err.code) throw err;
    const message = String(err?.message || '');
    if (/memory|allocat/i.test(message)) {
      throw cropError(
        CROP_ERRORS.OUT_OF_MEMORY,
        'This browser ran out of memory cropping that image. Try a smaller file, or split the ' +
          'sheet into fewer labels at a time.',
        err,
      );
    }
    throw cropError(CROP_ERRORS.ENCODE_FAILED, 'This label image could not be saved.', err);
  } finally {
    // Free the backing store immediately rather than waiting for GC. A batch of
    // full-resolution label crops adds up to hundreds of megabytes otherwise.
    if (canvas) {
      canvas.width = 0;
      canvas.height = 0;
    }
    ctx = null;
    canvas = null;
  }
}

/**
 * Crop many rectangles out of one decoded image, yielding between each so a
 * large batch cannot freeze the tab. Same forgiving contract as `cropPdfMany`:
 * one bad box does not lose the rest.
 *
 * @param {ImageBitmap|HTMLImageElement|HTMLCanvasElement|OffscreenCanvas} bitmap
 * @param {Array<{x:number,y:number,w:number,h:number}>} rects
 * @param {{ format?: 'png'|'jpeg', quality?: number,
 *           onProgress?: (done:number, total:number) => void, signal?: AbortSignal }} [options]
 * @returns {Promise<Array<{ rect:object, blob?:Blob, error?:Error }>>}
 */
export async function cropImageMany(bitmap, rects, options = {}) {
  const { onProgress, signal, ...cropOptions } = options;
  const list = Array.isArray(rects) ? rects : [];
  const results = [];

  for (let i = 0; i < list.length; i += 1) {
    if (signal?.aborted) break;

    try {
      const blob = await cropImage(bitmap, list[i], cropOptions);
      results.push({ rect: list[i], blob });
    } catch (err) {
      results.push({ rect: list[i], error: err });
    }

    onProgress?.(i + 1, list.length);
    await yieldToEventLoop();
  }

  return results;
}

/* ------------------------------------------------------------------ *
 * Shared helpers
 * ------------------------------------------------------------------ */

/**
 * Coerce anything byte-shaped into a Uint8Array without copying when possible.
 * @param {Uint8Array|ArrayBuffer} input
 * @returns {Uint8Array}
 */
function toUint8(input) {
  if (input instanceof Uint8Array) return input;
  if (input instanceof ArrayBuffer) return new Uint8Array(input);
  if (ArrayBuffer.isView(input)) {
    return new Uint8Array(input.buffer, input.byteOffset, input.byteLength);
  }
  throw cropError(
    CROP_ERRORS.PDF_CORRUPT,
    'This file could not be read as a PDF. Try downloading it from the marketplace again.',
  );
}
