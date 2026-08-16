import { computed, ref } from 'vue';

/**
 * The state machine every form on the marketing site runs on.
 *
 *   idle → sending → sent
 *                  ↘ failed
 *
 * Written once because there are two forms — the /contact enquiry and the
 * guides list — and both had exactly the same three bugs before this existed:
 * no pending state (so a slow line invited a second submit), no error state (so
 * a failed POST looked identical to no click at all), and no field errors from
 * the server (so validation the client could not do had nowhere to land).
 *
 * ── WHAT IT GUARANTEES ──────────────────────────────────────────────────────
 *   * A second submit while one is in flight is dropped, not queued. `pending`
 *     is checked inside run(), so a disabled attribute is a courtesy rather
 *     than the actual guard — a double Enter on a keyboard cannot get past it.
 *   * Server field errors land as a flat { field: message } map, the shape
 *     ApiFormRequest's $withFieldErrors sends and the shape the forms already
 *     render. Client-side errors use the same map, so there is one renderer.
 *   * `message` is always a sentence a seller can act on. A thrown ApiFail
 *     carries the server's own wording; anything else (a dropped connection, a
 *     proxy returning HTML) falls back to the caller's `failure` copy rather
 *     than surfacing an exception string.
 *
 * The caller owns validation and the request. This owns nothing but the state.
 */
export function useSubmit({ failure = 'That did not send. Try once more.' } = {}) {
  /** 'idle' | 'sending' | 'sent' | 'failed' */
  const status = ref('idle');
  const message = ref('');
  const errors = ref({});

  const pending = computed(() => status.value === 'sending');
  const sent = computed(() => status.value === 'sent');
  const failed = computed(() => status.value === 'failed');

  /** Clear one field's error as the seller fixes it — the correction is the feedback. */
  function clearField(id) {
    if (errors.value[id]) {
      const next = { ...errors.value };
      delete next[id];
      errors.value = next;
    }
    // A field edit after a rejection means the summary is stale.
    if (status.value === 'failed') status.value = 'idle';
  }

  function reset() {
    status.value = 'idle';
    message.value = '';
    errors.value = {};
  }

  /**
   * Run one submission.
   *
   * @param {() => object} validate  returns a { field: message } map; empty passes
   * @param {() => Promise} send     performs the request; may throw ApiFail
   * @returns {Promise<boolean>}     whether it landed
   */
  async function run(validate, send) {
    if (pending.value) return false;

    const found = typeof validate === 'function' ? validate() || {} : {};

    if (Object.keys(found).length > 0) {
      errors.value = found;
      status.value = 'failed';
      message.value = '';

      return false;
    }

    errors.value = {};
    message.value = '';
    status.value = 'sending';

    try {
      await send();
      status.value = 'sent';

      return true;
    } catch (error) {
      status.value = 'failed';
      // ApiFail carries { message, errors } — see lib/api.js. Anything else is
      // a transport failure, and the caller's own sentence is the honest one.
      message.value = error?.message || failure;
      errors.value = error?.errors && typeof error.errors === 'object' ? error.errors : {};

      return false;
    }
  }

  return { status, message, errors, pending, sent, failed, run, reset, clearField };
}

export default useSubmit;
