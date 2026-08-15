import { reactive } from 'vue';

/**
 * Toasts — the Composition-API equivalent of ToastProvider/useToast.
 *
 * The list lives in module scope; <ToastHost> renders it once at the app root.
 * Same 4.2 s lifetime and same three tones the React build used.
 */

export const toasts = reactive([]);

function push(message, tone = 'ok') {
  const id = Math.random().toString(36).slice(2);
  toasts.push({ id, message, tone });

  setTimeout(() => {
    const i = toasts.findIndex((t) => t.id === id);
    if (i !== -1) toasts.splice(i, 1);
  }, 4200);
}

export const toast = {
  ok: (m) => push(m, 'ok'),
  err: (m) => push(m, 'err'),
  info: (m) => push(m, 'info'),
};

export function useToast() {
  return toast;
}
