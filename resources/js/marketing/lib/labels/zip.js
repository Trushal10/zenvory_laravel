/**
 * Zenvory — shipping label cropper: DELIVERY.
 *
 * Bundling and saving the finished labels. Like the rest of the engine this is
 * entirely local: the ZIP is built in memory and handed to the browser's own
 * download machinery. Nothing is posted anywhere.
 *
 * Kept free of pdf.js and pdf-lib on purpose — this module only ever sees
 * bytes, so it stays cheap and can be reasoned about on its own.
 */

import JSZip from 'jszip';

/**
 * Error codes surfaced to the UI, matching the convention in the sibling
 * modules: every throw carries one on `err.code`.
 * @type {Readonly<Record<string, string>>}
 */
export const ZIP_ERRORS = Object.freeze({
  NOTHING_TO_ZIP: 'NOTHING_TO_ZIP',
  ZIP_FAILED: 'ZIP_FAILED',
  OUT_OF_MEMORY: 'OUT_OF_MEMORY',
});

/**
 * @param {string} code
 * @param {string} message
 * @param {unknown} [cause]
 * @returns {Error & { code: string }}
 */
function zipError(code, message, cause) {
  const err = new Error(message);
  err.code = code;
  if (cause !== undefined) err.cause = cause;
  return err;
}

/* ------------------------------------------------------------------ *
 * Naming
 * ------------------------------------------------------------------ */

/**
 * Characters that cannot appear in a ZIP entry name or a Windows/macOS
 * filename. Kept as an explicit set rather than a regex character class so no
 * control character ever has to be escaped into this source file.
 */
const RESERVED_CHARS = new Set(['<', '>', ':', '"', '/', '\\', '|', '?', '*']);

/** Longest base name we will keep, so a silly source name cannot break a save. */
const MAX_BASE = 60;

/**
 * Make an arbitrary string safe to use as a filename.
 *
 * Marketplace downloads arrive with names like
 * `Meesho_Labels 12/08 (final).pdf`, and a seller's own renames are worse.
 * Path separators and C0 control characters become spaces rather than being
 * rewritten, so nothing here can ever be coaxed into naming a path outside the
 * archive.
 *
 * @param {string} value
 * @returns {string} Safe base name, or `'labels'` if nothing usable survives.
 */
export function safeName(value) {
  let stripped = '';
  for (const ch of String(value ?? '')) {
    const cp = ch.codePointAt(0);
    const unsafe = cp < 0x20 || cp === 0x7f || RESERVED_CHARS.has(ch);
    stripped += unsafe ? ' ' : ch;
  }

  const cleaned = stripped
    .replace(/\.{2,}/g, '.')
    .replace(/\s+/g, ' ')
    .trim()
    // Windows refuses names ending in a dot or a space.
    .replace(/[. ]+$/, '')
    .slice(0, MAX_BASE)
    .replace(/[. ]+$/, '');

  return cleaned || 'labels';
}

/**
 * The source filename with its extension taken off, cleaned for reuse.
 *   baseNameFrom('Meesho_Labels 12/08.pdf') -> 'Meesho_Labels 12 08'
 * @param {string} fileName
 * @returns {string}
 */
export function baseNameFrom(fileName) {
  const withoutExt = String(fileName ?? '').replace(/\.[^.]+$/, '');
  return safeName(withoutExt);
}

/**
 * Predictable, sortable output names.
 *
 *   labelFileName({ index: 0, total: 12, ext: 'pdf' })
 *     -> 'label-01.pdf'
 *   labelFileName({ base: 'meesho-14aug', index: 0, total: 12, ext: 'pdf' })
 *     -> 'meesho-14aug-label-01.pdf'
 *
 * The number is padded to the width of the largest index, so a file manager
 * sorting by name puts label-09 before label-10 rather than after it.
 *
 * @param {{ base?: string, index: number, total?: number, ext?: string, page?: number }} spec
 *   `index` is zero-based. `page` is an optional one-based source page number,
 *   included when a multi-page sheet makes it useful for tracing a label back.
 * @returns {string}
 */
export function labelFileName({ base, index, total = 0, ext = 'pdf', page } = {}) {
  const count = Math.max(Number(total) || 0, Number(index) + 1, 1);
  const width = Math.max(2, String(count).length);
  const n = String(Number(index) + 1).padStart(width, '0');

  const parts = [];
  if (base) parts.push(safeName(base));
  if (Number.isInteger(page) && page > 0) parts.push(`p${page}`);
  parts.push(`label-${n}`);

  const extension = String(ext).replace(/^\./, '').toLowerCase() || 'pdf';
  return `${parts.join('-')}.${extension}`;
}

/**
 * Name for the archive itself: `meesho-14aug-labels.zip`.
 * @param {string} [sourceName] The original file's name.
 * @returns {string}
 */
export function zipFileName(sourceName) {
  const base = sourceName ? baseNameFrom(sourceName) : '';
  return base ? `${base}-labels.zip` : 'labels.zip';
}

/**
 * Give every entry a distinct name, since two source files can easily produce
 * the same one and a duplicate silently overwrites inside a ZIP.
 * @param {string} name
 * @param {Set<string>} taken
 * @returns {string}
 */
function uniqueName(name, taken) {
  if (!taken.has(name)) {
    taken.add(name);
    return name;
  }

  const dot = name.lastIndexOf('.');
  const stem = dot > 0 ? name.slice(0, dot) : name;
  const ext = dot > 0 ? name.slice(dot) : '';

  let n = 2;
  let candidate = `${stem}-${n}${ext}`;
  while (taken.has(candidate)) {
    n += 1;
    candidate = `${stem}-${n}${ext}`;
  }

  taken.add(candidate);
  return candidate;
}

/* ------------------------------------------------------------------ *
 * Zipping
 * ------------------------------------------------------------------ */

/**
 * Bundle finished labels into a single ZIP.
 *
 * Stored, not deflated, by default. Every payload this tool produces — PDF
 * streams and PNG — is already compressed, so DEFLATE would spend real
 * main-thread seconds on a batch of two hundred labels to shave off a percent
 * or two. Pass `compression: 'DEFLATE'` if a particular source turns out to be
 * full of uncompressed content streams and the size actually matters.
 *
 * @param {Array<{ name: string, data: Uint8Array|ArrayBuffer|Blob }>} files
 * @param {{
 *   compression?: 'STORE'|'DEFLATE',
 *   level?: number,
 *   onProgress?: (percent: number) => void,
 * }} [options]
 * @returns {Promise<Blob>} An `application/zip` blob ready to save.
 */
export async function zipFiles(files, options = {}) {
  const { compression = 'STORE', level = 6, onProgress } = options;
  const list = Array.isArray(files) ? files.filter((f) => f && f.data) : [];

  if (list.length === 0) {
    throw zipError(
      ZIP_ERRORS.NOTHING_TO_ZIP,
      'There are no labels to bundle yet. Crop the sheet first, then download the ZIP.',
    );
  }

  try {
    const zip = new JSZip();
    const taken = new Set();

    for (let i = 0; i < list.length; i += 1) {
      const entry = list[i];
      const name = uniqueName(
        safeNameWithExtension(entry.name, i, list.length),
        taken,
      );
      zip.file(name, entry.data, { binary: true });
    }

    return await zip.generateAsync(
      {
        type: 'blob',
        mimeType: 'application/zip',
        compression,
        compressionOptions: { level },
      },
      onProgress
        ? (meta) => {
            onProgress(Math.max(0, Math.min(100, meta.percent)));
          }
        : undefined,
    );
  } catch (err) {
    const message = String(err?.message || '');
    if (/memory|allocat/i.test(message)) {
      throw zipError(
        ZIP_ERRORS.OUT_OF_MEMORY,
        'This browser ran out of memory building the ZIP. Download the labels individually, or ' +
          'process the sheet in smaller batches.',
        err,
      );
    }
    throw zipError(
      ZIP_ERRORS.ZIP_FAILED,
      'The ZIP could not be built. Try downloading the labels individually instead.',
      err,
    );
  }
}

/**
 * Keep an entry's extension while sanitising its stem, falling back to a
 * generated name if the caller passed nothing usable.
 * @param {string} name
 * @param {number} index
 * @param {number} total
 * @returns {string}
 */
function safeNameWithExtension(name, index, total) {
  const raw = String(name ?? '').trim();
  if (!raw) return labelFileName({ index, total });

  const dot = raw.lastIndexOf('.');
  const stem = dot > 0 ? raw.slice(0, dot) : raw;

  // Only treat the tail as an extension if it is actually extension-shaped.
  // `safeName` would turn an empty tail into the word "labels", which would
  // quietly rename `sheet.` to `sheet.labels`.
  const tail = dot > 0 ? raw.slice(dot + 1) : '';
  const ext = /^[A-Za-z0-9]{1,8}$/.test(tail) ? tail.toLowerCase() : '';

  const safeStem = safeName(stem);
  return ext ? `${safeStem}.${ext}` : safeStem;
}

/* ------------------------------------------------------------------ *
 * Saving
 * ------------------------------------------------------------------ */

/**
 * Hand a blob to the browser as a download.
 *
 * The object URL is revoked on a later tick rather than immediately: revoking
 * in the same frame as the click cancels the download outright in some
 * browsers, and never revoking pins the whole blob in memory for the life of
 * the tab. A batch of full-resolution label crops is hundreds of megabytes, so
 * this is not a theoretical leak.
 *
 * @param {Blob} blob
 * @param {string} fileName
 * @returns {void}
 */
export function saveBlob(blob, fileName) {
  if (!blob) return;

  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = safeNameWithExtension(fileName, 0, 1);
  anchor.rel = 'noopener';
  anchor.style.display = 'none';

  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();

  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

/**
 * Total byte count of a set of results, for the "12 labels · 4.1 MB" line.
 * @param {Array<{ data?: Uint8Array|ArrayBuffer|Blob, blob?: Blob, size?: number }>} files
 * @returns {number}
 */
export function totalBytes(files) {
  const list = Array.isArray(files) ? files : [];
  return list.reduce((sum, f) => {
    if (!f) return sum;
    if (Number.isFinite(f.size)) return sum + f.size;
    const payload = f.data ?? f.blob;
    if (!payload) return sum;
    if (payload instanceof Blob) return sum + payload.size;
    if (payload instanceof ArrayBuffer) return sum + payload.byteLength;
    if (ArrayBuffer.isView(payload)) return sum + payload.byteLength;
    return sum;
  }, 0);
}

/**
 * Byte count as a short string. Render it in `font-mono` with tabular-nums
 * like every other numeral on the site.
 *   formatBytes(4312345) -> '4.1 MB'
 *   formatBytes(52400)   -> '51 KB'
 * @param {number} bytes
 * @returns {string}
 */
export function formatBytes(bytes) {
  const n = Number(bytes);
  if (!Number.isFinite(n) || n <= 0) return '0 KB';
  if (n < 1024) return `${Math.round(n)} B`;

  const kb = n / 1024;
  if (kb < 1024) return `${Math.round(kb)} KB`;

  const mb = kb / 1024;
  if (mb < 10) return `${mb.toFixed(1)} MB`;
  if (mb < 1024) return `${Math.round(mb)} MB`;

  return `${(mb / 1024).toFixed(1)} GB`;
}
