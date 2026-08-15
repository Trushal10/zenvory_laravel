/**
 * Zenvory — shipping label cropper: INPUT handling.
 *
 * Turns a file the seller picked into something the detector and the preview
 * can work with. Nothing here uploads anything: files are read with the local
 * File API and decoded in this tab. There is no fetch, no XHR, no worker URL
 * pointing anywhere but our own origin.
 *
 * The division of labour that keeps output quality high:
 *
 *   pdf.js renders pages to a canvas ONLY so we can find labels and show a
 *   preview. That canvas is downscaled for speed and is never the source of an
 *   exported file — `crop.js` cuts the original PDF instead, so barcodes stay
 *   vector. A font substituted during preview therefore cannot affect output.
 *
 *   Images are decoded once at FULL resolution. `bitmap` is that decode and is
 *   what exports crop from; `canvas` is a downscaled copy for the screen.
 *
 * All rects that leave this module are normalised (0..1) against the page as
 * displayed, so nothing downstream has to care what scale we previewed at.
 */

import * as pdfjsLib from 'pdfjs-dist';
// Vite resolves this to a real, hashed, same-origin asset URL at build time.
// pdfjs-dist 5.6.205 ships the worker at build/pdf.worker.min.mjs — the name
// changed across major versions, so it is pinned here rather than guessed, and
// the `?url` form is what keeps this working in the production build and not
// only in dev (the classic "works locally, blank page in prod" pdf.js bug).
import workerSrc from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = workerSrc;

/* ------------------------------------------------------------------ *
 * What we accept
 * ------------------------------------------------------------------ */

/** MIME types we can open. */
export const ACCEPTED_MIME = Object.freeze(['application/pdf', 'image/png', 'image/jpeg']);

/** Value for an <input type="file" accept="..."> attribute. */
export const ACCEPT_ATTR = '.pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg';

/** Human phrasing of the above, for error copy. Keep the two in step. */
export const ACCEPTED_LABEL = 'PDF, JPG and PNG';

/**
 * Largest file we will take on. Label sheets are small; a file past this is
 * either a scan at absurd DPI or the wrong document, and trying to decode it
 * risks taking the tab down with it.
 */
export const MAX_FILE_BYTES = 64 * 1024 * 1024;

/** Ceiling on preview canvas pixels — mobile Safari gives up well before this. */
const MAX_CANVAS_PIXELS = 16 * 1024 * 1024;

/** Ceiling on either canvas dimension. */
const MAX_CANVAS_SIDE = 8192;

/** Default longest side of a preview render. Ample for projection profiling. */
const DEFAULT_MAX_SIDE = 1600;

/**
 * Error codes surfaced to the UI. Every throw from this module carries one on
 * `err.code` so the interface can name the actual problem.
 * @type {Readonly<Record<string, string>>}
 */
export const RENDER_ERRORS = Object.freeze({
  UNSUPPORTED_TYPE: 'UNSUPPORTED_TYPE',
  FILE_TOO_LARGE: 'FILE_TOO_LARGE',
  FILE_EMPTY: 'FILE_EMPTY',
  FILE_UNREADABLE: 'FILE_UNREADABLE',
  PDF_CORRUPT: 'PDF_CORRUPT',
  PDF_PASSWORD: 'PDF_PASSWORD',
  PDF_EMPTY: 'PDF_EMPTY',
  IMAGE_DECODE: 'IMAGE_DECODE',
  RENDER_FAILED: 'RENDER_FAILED',
  OUT_OF_MEMORY: 'OUT_OF_MEMORY',
});

/**
 * @param {string} code
 * @param {string} message Already written for a person to read.
 * @param {unknown} [cause]
 * @returns {Error & { code: string }}
 */
function renderError(code, message, cause) {
  const err = new Error(message);
  err.code = code;
  if (cause !== undefined) err.cause = cause;
  return err;
}

/* ------------------------------------------------------------------ *
 * File sniffing
 * ------------------------------------------------------------------ */

/**
 * Identify a file by its leading bytes rather than trusting its name.
 * Sellers rename files, and WhatsApp cheerfully hands back a PDF called
 * `IMG-20250814.jpg`. Reading the magic number means those still work.
 *
 * @param {Uint8Array} bytes
 * @returns {'pdf'|'png'|'jpeg'|null}
 */
export function sniffKind(bytes) {
  if (!bytes || bytes.length < 4) return null;

  // %PDF — allowed to sit a little way in, some files carry a BOM or junk.
  const head = bytes.subarray(0, 1024);
  for (let i = 0; i < head.length - 4; i += 1) {
    if (head[i] === 0x25 && head[i + 1] === 0x50 && head[i + 2] === 0x44 && head[i + 3] === 0x46) {
      return 'pdf';
    }
  }

  if (bytes[0] === 0x89 && bytes[1] === 0x50 && bytes[2] === 0x4e && bytes[3] === 0x47) return 'png';
  if (bytes[0] === 0xff && bytes[1] === 0xd8 && bytes[2] === 0xff) return 'jpeg';

  return null;
}

/**
 * Cheap pre-flight on a File before any bytes are read. Lets a dropzone reject
 * obvious misfits instantly without decoding anything.
 *
 * @param {File} file
 * @returns {{ ok: true } | { ok: false, code: string, message: string }}
 */
export function checkFile(file) {
  if (!file) {
    return {
      ok: false,
      code: RENDER_ERRORS.FILE_UNREADABLE,
      message: 'No file came through. Pick it again.',
    };
  }

  if (file.size === 0) {
    return {
      ok: false,
      code: RENDER_ERRORS.FILE_EMPTY,
      message: `“${file.name}” is empty. Download the label sheet again and retry.`,
    };
  }

  if (file.size > MAX_FILE_BYTES) {
    const mb = Math.round(file.size / (1024 * 1024));
    return {
      ok: false,
      code: RENDER_ERRORS.FILE_TOO_LARGE,
      message: `“${file.name}” is ${mb} MB, past the ${Math.round(
        MAX_FILE_BYTES / (1024 * 1024),
      )} MB this tool handles in the browser. Split the sheet or lower the scan resolution.`,
    };
  }

  const name = String(file.name || '').toLowerCase();
  const extOk = /\.(pdf|png|jpe?g)$/.test(name);
  const mimeOk = ACCEPTED_MIME.includes(file.type);

  // Either signal is enough; the magic-number check in `readFileBytes` is the
  // one that actually decides. This only catches the clearly wrong.
  if (!extOk && !mimeOk && file.type) {
    return {
      ok: false,
      code: RENDER_ERRORS.UNSUPPORTED_TYPE,
      message: `This tool reads ${ACCEPTED_LABEL} files. “${file.name}” is not one of those — ` +
        'download the label sheet from the marketplace and drop that file in.',
    };
  }

  return { ok: true };
}

/**
 * Read a File into memory and confirm it really is something we can open.
 *
 * @param {File} file
 * @returns {Promise<{ bytes: Uint8Array, kind: 'pdf'|'png'|'jpeg' }>}
 */
export async function readFileBytes(file) {
  const pre = checkFile(file);
  if (!pre.ok) throw renderError(pre.code, pre.message);

  let buffer;
  try {
    buffer = await file.arrayBuffer();
  } catch (err) {
    throw renderError(
      RENDER_ERRORS.FILE_UNREADABLE,
      `“${file.name}” could not be read off the disk. If it is on a cloud drive, download it ` +
        'locally first and try again.',
      err,
    );
  }

  const bytes = new Uint8Array(buffer);
  const kind = sniffKind(bytes);

  if (!kind) {
    throw renderError(
      RENDER_ERRORS.UNSUPPORTED_TYPE,
      `“${file.name}” is not a ${ACCEPTED_LABEL} file, whatever its name says. Download the ` +
        'label sheet from the marketplace and drop that file in.',
    );
  }

  return { bytes, kind };
}

/* ------------------------------------------------------------------ *
 * Canvas plumbing
 * ------------------------------------------------------------------ */

/**
 * Work out the render scale that fits a page inside our pixel budget.
 * @param {number} baseWidth  Page width at scale 1 (CSS px / points).
 * @param {number} baseHeight
 * @param {{ scale?: number, maxSide?: number, maxPixels?: number }} opts
 * @returns {number}
 */
function fitScale(baseWidth, baseHeight, opts) {
  const { scale, maxSide = DEFAULT_MAX_SIDE, maxPixels = MAX_CANVAS_PIXELS } = opts;

  let s = Number.isFinite(scale) && scale > 0 ? scale : maxSide / Math.max(baseWidth, baseHeight);

  // Never enlarge past the caller's ask, and never past what a canvas can hold.
  const longest = Math.max(baseWidth, baseHeight) * s;
  if (longest > MAX_CANVAS_SIDE) s *= MAX_CANVAS_SIDE / longest;

  const pixels = baseWidth * s * baseHeight * s;
  if (pixels > maxPixels) s *= Math.sqrt(maxPixels / pixels);

  return Math.max(s, 0.01);
}

/**
 * A canvas with white already painted on it.
 *
 * The white matters more than it looks. PDF pages render onto transparency,
 * and a transparent pixel read back as RGB is (0,0,0) — pure black. Handing
 * that to a threshold means the detector sees a page that is entirely ink and
 * finds no labels at all. Paint the paper first.
 *
 * @param {number} width
 * @param {number} height
 * @param {boolean} readable Hint that pixels will be read back for detection.
 * @returns {{ canvas: HTMLCanvasElement, ctx: CanvasRenderingContext2D }}
 */
function makeCanvas(width, height, readable) {
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(width));
  canvas.height = Math.max(1, Math.round(height));

  const ctx = canvas.getContext('2d', { alpha: false, willReadFrequently: readable });
  if (!ctx) {
    throw renderError(
      RENDER_ERRORS.RENDER_FAILED,
      'This browser could not open a drawing surface. Try a different browser, or close some ' +
        'other tabs and reload.',
    );
  }

  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  return { canvas, ctx };
}

/**
 * Drop a canvas's backing store now instead of waiting for the collector. A
 * batch of A4 previews is tens of megabytes each; leaving them to GC is how
 * this tool would end up eating a few hundred MB.
 * @param {HTMLCanvasElement|null} canvas
 */
export function releaseCanvas(canvas) {
  if (!canvas) return;
  canvas.width = 0;
  canvas.height = 0;
}

/**
 * Pull pixels out of a canvas for the detector.
 * @param {HTMLCanvasElement} canvas
 * @returns {ImageData}
 */
export function toImageData(canvas) {
  const ctx = canvas.getContext('2d', { willReadFrequently: true });
  if (!ctx) {
    throw renderError(RENDER_ERRORS.RENDER_FAILED, 'This page could not be read back for detection.');
  }
  return ctx.getImageData(0, 0, canvas.width, canvas.height);
}

/**
 * Hand the browser back to the event loop between pages so a 50-page sheet
 * cannot freeze the tab. `setTimeout` and not a microtask, because microtasks
 * run before paint and would starve the progress bar.
 * @returns {Promise<void>}
 */
export function yieldToEventLoop() {
  return new Promise((resolve) => {
    setTimeout(resolve, 0);
  });
}

/* ------------------------------------------------------------------ *
 * PDF
 * ------------------------------------------------------------------ */

/**
 * Translate a pdf.js failure into something the seller can act on.
 *
 * Note pdf.js 5 does not export `PasswordException`, so it is matched by name.
 * That is stable across versions and avoids importing internals.
 *
 * @param {unknown} err
 * @param {string} fileName
 * @returns {Error & { code: string }}
 */
function translatePdfError(err, fileName) {
  const name = err && typeof err === 'object' ? String(err.name || '') : '';
  const message = err && typeof err === 'object' ? String(err.message || '') : String(err);

  if (name === 'PasswordException' || /password/i.test(message)) {
    return renderError(
      RENDER_ERRORS.PDF_PASSWORD,
      `“${fileName}” is password-protected, so it cannot be opened here. Open it in your PDF ` +
        'reader, save an unprotected copy, and drop that in instead.',
      err,
    );
  }

  if (name === 'InvalidPDFException' || /invalid|structure|xref/i.test(message)) {
    return renderError(
      RENDER_ERRORS.PDF_CORRUPT,
      `“${fileName}” is damaged or only partly downloaded. Download the label sheet from the ` +
        'marketplace again and retry.',
      err,
    );
  }

  if (/memory|allocat/i.test(message)) {
    return renderError(
      RENDER_ERRORS.OUT_OF_MEMORY,
      `This browser ran out of memory opening “${fileName}”. Close other tabs, or split the ` +
        'sheet into smaller files.',
      err,
    );
  }

  return renderError(
    RENDER_ERRORS.PDF_CORRUPT,
    `“${fileName}” could not be opened as a PDF. Download it from the marketplace again and retry.`,
    err,
  );
}

/**
 * Open a PDF for detection and preview.
 *
 * The file's bytes are read once and kept on the returned object as `bytes`.
 * That copy is deliberate: pdf.js transfers whatever typed array you give it
 * to its worker thread, which DETACHES the buffer on this side. Without a
 * private copy, `crop.js` would later be handed an empty array and every export
 * would fail. The copy is what makes vector output possible at all.
 *
 * @param {File} file
 * @param {{ maxSide?: number }} [options]
 * @returns {Promise<{
 *   kind: 'pdf',
 *   name: string,
 *   size: number,
 *   numPages: number,
 *   bytes: Uint8Array,
 *   doc: import('pdfjs-dist').PDFDocumentProxy,
 *   getPageInfo(pageIndex: number): Promise<{ width:number, height:number, rotation:number }>,
 *   renderPage(pageIndex: number, scaleOrOptions?: number|object):
 *     Promise<{ canvas: HTMLCanvasElement, width:number, height:number, scale:number,
 *               pageWidth:number, pageHeight:number, rotation:number, pageIndex:number }>,
 *   renderPageImageData(pageIndex: number, scaleOrOptions?: number|object): Promise<ImageData>,
 *   destroy(): Promise<void>,
 * }>}
 */
export async function loadPdf(file, options = {}) {
  const { bytes, kind } = await readFileBytes(file);

  if (kind !== 'pdf') {
    throw renderError(
      RENDER_ERRORS.UNSUPPORTED_TYPE,
      `“${file.name}” is an image, not a PDF. Use the image path for it.`,
    );
  }

  // One buffer for us, one for the worker to consume and detach.
  const ours = bytes.slice();
  const forWorker = bytes;

  let doc;
  try {
    doc = await pdfjsLib.getDocument({
      data: forWorker,
      // No script execution, and no chance of a font or CMap request leaving
      // the machine — everything this tool needs is already in the file.
      isEvalSupported: false,
      useSystemFonts: true,
      disableAutoFetch: true,
      disableStream: true,
    }).promise;
  } catch (err) {
    throw translatePdfError(err, file.name);
  }

  if (doc.numPages === 0) {
    await doc.destroy();
    throw renderError(
      RENDER_ERRORS.PDF_EMPTY,
      `“${file.name}” has no pages in it. Download the label sheet again.`,
    );
  }

  const defaultMaxSide = options.maxSide ?? DEFAULT_MAX_SIDE;
  /** @type {Set<{cancel():void}>} */
  const activeTasks = new Set();
  let destroyed = false;

  /**
   * @param {number} pageIndex zero-based
   * @returns {Promise<import('pdfjs-dist').PDFPageProxy>}
   */
  async function pageAt(pageIndex) {
    if (destroyed) {
      throw renderError(RENDER_ERRORS.RENDER_FAILED, 'This file was already closed.');
    }
    if (!Number.isInteger(pageIndex) || pageIndex < 0 || pageIndex >= doc.numPages) {
      throw renderError(
        RENDER_ERRORS.RENDER_FAILED,
        `This PDF has ${doc.numPages} page${doc.numPages === 1 ? '' : 's'}, so page ${
          Number(pageIndex) + 1
        } does not exist.`,
      );
    }
    // pdf.js counts pages from 1; everything in this feature counts from 0.
    return doc.getPage(pageIndex + 1);
  }

  /** Normalise the second argument, which may be a bare scale or an options bag. */
  function readRenderOptions(scaleOrOptions) {
    if (typeof scaleOrOptions === 'number') return { scale: scaleOrOptions };
    return scaleOrOptions || {};
  }

  /**
   * Page size and rotation as displayed, without rendering anything.
   * @param {number} pageIndex zero-based
   */
  async function getPageInfo(pageIndex) {
    const page = await pageAt(pageIndex);
    try {
      // Rotation is already folded in, so these are the dimensions as displayed.
      const viewport = page.getViewport({ scale: 1 });
      return {
        width: viewport.width,
        height: viewport.height,
        rotation: ((page.rotate % 360) + 360) % 360,
      };
    } finally {
      page.cleanup();
    }
  }

  /**
   * Render one page to a fresh canvas, downscaled to fit the pixel budget.
   * @param {number} pageIndex zero-based
   * @param {number|object} [scaleOrOptions] A bare scale, or `{ scale, maxSide,
   *   maxPixels, readable, background }`.
   */
  async function renderPage(pageIndex, scaleOrOptions) {
    const opts = readRenderOptions(scaleOrOptions);
    const { readable = true, background = '#ffffff' } = opts;
    const page = await pageAt(pageIndex);

    let canvas = null;
    let task = null;

    try {
      const base = page.getViewport({ scale: 1 });
      const scale = fitScale(base.width, base.height, {
        scale: opts.scale,
        maxSide: opts.maxSide ?? defaultMaxSide,
        maxPixels: opts.maxPixels,
      });

      const viewport = page.getViewport({ scale });
      const surface = makeCanvas(viewport.width, viewport.height, readable);
      canvas = surface.canvas;

      task = page.render({ canvasContext: surface.ctx, viewport, background });
      activeTasks.add(task);
      await task.promise;

      return {
        canvas,
        width: canvas.width,
        height: canvas.height,
        scale,
        // Page size as displayed, in points — rotation already applied.
        pageWidth: base.width,
        pageHeight: base.height,
        rotation: ((page.rotate % 360) + 360) % 360,
        pageIndex,
      };
    } catch (err) {
      releaseCanvas(canvas);
      if (err && err.code) throw err;
      if (err && err.name === 'RenderingCancelledException') throw err;
      throw translatePdfError(err, file.name);
    } finally {
      if (task) activeTasks.delete(task);
      // Releases the page's own operator list and image cache.
      page.cleanup();
    }
  }

  /**
   * Render a page straight to pixels for the detector, dropping the canvas as
   * soon as the data is out of it.
   * @param {number} pageIndex zero-based
   * @param {number|object} [scaleOrOptions]
   * @returns {Promise<ImageData>}
   */
  async function renderPageImageData(pageIndex, scaleOrOptions) {
    const opts = readRenderOptions(scaleOrOptions);
    const rendered = await renderPage(pageIndex, { ...opts, readable: true });
    try {
      return toImageData(rendered.canvas);
    } finally {
      // The detector works from the pixels, not the canvas, so let it go.
      releaseCanvas(rendered.canvas);
    }
  }

  /** Cancel anything in flight and tear down the pdf.js worker. */
  async function destroy() {
    if (destroyed) return;
    destroyed = true;

    for (const task of activeTasks) {
      try {
        task.cancel();
      } catch {
        // A task that already settled throws on cancel; nothing to do.
      }
    }
    activeTasks.clear();

    try {
      await doc.destroy();
    } catch {
      // Tearing down an already-dead worker is not worth reporting.
    }
  }

  // Plain function references, not `this`-bound methods: the UI destructures
  // this object (`const { renderPage } = source`) and a method would lose its
  // receiver the moment it did.
  return {
    kind: 'pdf',
    name: file.name,
    size: file.size,
    numPages: doc.numPages,
    bytes: ours,
    doc,
    getPageInfo,
    renderPage,
    renderPageImageData,
    destroy,
  };
}

/* ------------------------------------------------------------------ *
 * Images
 * ------------------------------------------------------------------ */

/**
 * Decode an image at full resolution, plus a downscaled canvas for the screen.
 *
 * `bitmap` is the full-resolution decode and is what exports must crop from.
 * `canvas` is a preview; cropping from it would ship a soft, half-resolution
 * barcode that hand scanners refuse.
 *
 * EXIF orientation is applied at decode (`imageOrientation: 'from-image'`) so
 * a photo taken sideways previews the same way it exports. Without it, the
 * preview and the output can disagree by 90 degrees.
 *
 * @param {File} file
 * @param {{ maxSide?: number }} [options]
 * @returns {Promise<{
 *   kind: 'image',
 *   name: string,
 *   size: number,
 *   numPages: 1,
 *   bitmap: ImageBitmap|HTMLImageElement,
 *   width: number,
 *   height: number,
 *   canvas: HTMLCanvasElement,
 *   previewScale: number,
 *   toImageData(): ImageData,
 *   destroy(): void,
 * }>}
 */
export async function loadImage(file, options = {}) {
  const { bytes, kind } = await readFileBytes(file);

  if (kind === 'pdf') {
    throw renderError(
      RENDER_ERRORS.UNSUPPORTED_TYPE,
      `“${file.name}” is a PDF, not an image. Use the PDF path for it.`,
    );
  }

  const maxSide = options.maxSide ?? DEFAULT_MAX_SIDE;
  const blob = new Blob([bytes], { type: kind === 'png' ? 'image/png' : 'image/jpeg' });

  let bitmap = null;
  let canvas = null;

  try {
    bitmap = await decodeBitmap(blob, file.name);

    const width = bitmap.naturalWidth ?? bitmap.width;
    const height = bitmap.naturalHeight ?? bitmap.height;

    if (!width || !height) {
      throw renderError(
        RENDER_ERRORS.IMAGE_DECODE,
        `“${file.name}” decoded to nothing. Re-save it as a PNG or JPG and try again.`,
      );
    }

    const previewScale = fitScale(width, height, { maxSide });
    const surface = makeCanvas(width * previewScale, height * previewScale, true);
    canvas = surface.canvas;
    surface.ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

    const held = bitmap;
    const heldCanvas = canvas;

    return {
      kind: 'image',
      name: file.name,
      size: file.size,
      numPages: 1,
      bitmap: held,
      width,
      height,
      canvas: heldCanvas,
      previewScale,
      toImageData() {
        return toImageData(heldCanvas);
      },
      destroy() {
        if (typeof held.close === 'function') held.close();
        releaseCanvas(heldCanvas);
      },
    };
  } catch (err) {
    if (bitmap && typeof bitmap.close === 'function') bitmap.close();
    releaseCanvas(canvas);
    if (err && err.code) throw err;
    throw renderError(
      RENDER_ERRORS.IMAGE_DECODE,
      `“${file.name}” could not be decoded. Re-save it as a PNG or JPG and try again.`,
      err,
    );
  }
}

/**
 * Decode a blob to an ImageBitmap, falling back to an <img> where
 * createImageBitmap is missing or refuses the orientation option (older
 * Safari). The fallback's object URL is revoked either way.
 *
 * @param {Blob} blob
 * @param {string} fileName
 * @returns {Promise<ImageBitmap|HTMLImageElement>}
 */
async function decodeBitmap(blob, fileName) {
  if (typeof createImageBitmap === 'function') {
    try {
      return await createImageBitmap(blob, { imageOrientation: 'from-image' });
    } catch {
      try {
        return await createImageBitmap(blob);
      } catch {
        // Fall through to the <img> path below.
      }
    }
  }

  const url = URL.createObjectURL(blob);
  try {
    return await new Promise((resolve, reject) => {
      const img = new Image();
      img.decoding = 'sync';
      img.onload = () => resolve(img);
      img.onerror = () =>
        reject(
          renderError(
            RENDER_ERRORS.IMAGE_DECODE,
            `“${fileName}” could not be decoded. Re-save it as a PNG or JPG and try again.`,
          ),
        );
      img.src = url;
    });
  } finally {
    // Safe the moment the image has loaded — the decoded pixels are retained.
    URL.revokeObjectURL(url);
  }
}

/* ------------------------------------------------------------------ *
 * One door for both
 * ------------------------------------------------------------------ */

/**
 * Open whatever the seller dropped, PDF or image, and return a source with a
 * common shape: `kind`, `name`, `size`, `numPages`, and `destroy()`.
 *
 * @param {File} file
 * @param {{ maxSide?: number }} [options]
 * @returns {Promise<object>} The result of `loadPdf` or `loadImage`.
 */
export async function loadFile(file, options = {}) {
  const pre = checkFile(file);
  if (!pre.ok) throw renderError(pre.code, pre.message);

  const head = new Uint8Array(await file.slice(0, 1024).arrayBuffer());
  const kind = sniffKind(head);

  if (kind === 'pdf') return loadPdf(file, options);
  if (kind === 'png' || kind === 'jpeg') return loadImage(file, options);

  throw renderError(
    RENDER_ERRORS.UNSUPPORTED_TYPE,
    `“${file.name}” is not a ${ACCEPTED_LABEL} file. Download the label sheet from the ` +
      'marketplace and drop that file in.',
  );
}
